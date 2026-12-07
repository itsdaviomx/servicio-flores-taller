<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

use Workshop\Quotes\Domain\DecisionChannel;
use Workshop\Quotes\Domain\DecisionEvidence;
use Workshop\Quotes\Domain\DecisionOutcome;
use Workshop\Quotes\Domain\QuoteDecision;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Quotes\Domain\QuoteRepository;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\AuditValue;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\TransactionRunner;
use Workshop\Shared\Domain\InvalidValue;

/**
 * El cliente acepta o rechaza la versión que vio (If-Match), dentro de la
 * vigencia (con la fecha del taller). Queda la evidencia (versión, canal,
 * motivo, fecha) y la cotización ya no cambia.
 */
final readonly class DecideQuote
{
    public function __construct(
        private QuoteRepository $quotes,
        private Clock $clock,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    public function handle(
        QuoteId $id,
        int $expectedVersion,
        DecisionInput $input,
        DecisionChannel $channel,
        ?DecisionEvidence $evidence = null,
    ): void {
        $quote = $this->quotes->find($id) ?? throw QuoteNotFound::withId($id);
        $quote->ensureVersion($expectedVersion);
        $today = $this->clock->today();
        $quote->ensureDecidable($today);

        $fields = new FieldParser;
        $outcome = $fields->parse('decision', fn (): DecisionOutcome => DecisionOutcome::fromInput($input->decision));
        $reason = $fields->parse('reason', function () use ($input, $outcome): ?string {
            $reason = QuoteDecision::reason($input->reason);

            if ($reason !== null && $outcome === DecisionOutcome::Accepted) {
                throw InvalidValue::because('El motivo solo se indica al rechazar.');
            }

            return $reason;
        });
        $fields->throwIfInvalid();
        assert($outcome !== null);

        $quote->decide($outcome, $channel, $reason, $this->clock->now(), $today, $evidence);

        $this->transaction->run(function () use ($quote, $outcome, $channel, $reason): void {
            $this->quotes->save($quote);
            $this->audit->record(QuoteAudit::entry(
                $quote,
                $outcome === DecisionOutcome::Accepted ? AuditAction::Accepted : AuditAction::Rejected,
                AuditChange::initial([
                    'channel' => $channel->value,
                    'total' => AuditValue::money($quote->totals()->total),
                    'reason' => $reason,
                ]),
            ));
        });
    }
}
