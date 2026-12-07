<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Quotes\Domain\QuoteRepository;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\TransactionRunner;

/** Baja lógica de un borrador, en la versión que se vio (If-Match). */
final readonly class DeleteQuote
{
    public function __construct(
        private QuoteRepository $quotes,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    public function handle(QuoteId $id, int $expectedVersion): void
    {
        $quote = $this->quotes->find($id) ?? throw QuoteNotFound::withId($id);
        $quote->ensureVersion($expectedVersion);
        $quote->ensureDeletable();

        $this->transaction->run(function () use ($quote): void {
            $this->quotes->delete($quote);
            $this->audit->record(QuoteAudit::entry($quote, AuditAction::Deleted, AuditChange::final(QuoteAudit::snapshot($quote))));
        });
    }
}
