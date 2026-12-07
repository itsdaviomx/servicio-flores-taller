<?php

declare(strict_types=1);

namespace Workshop\Portal\Application;

use Workshop\Portal\Domain\PortalJob;
use Workshop\Portal\Domain\PortalJobClosed;
use Workshop\Portal\Domain\PortalLink;
use Workshop\Portal\Domain\PortalLinkId;
use Workshop\Portal\Domain\PortalLinkRepository;
use Workshop\Portal\Domain\PortalToken;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\AuditEntry;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\IdGenerator;
use Workshop\Shared\Application\TransactionRunner;

/**
 * Genera el link del portal de una cotización o una orden. Una cotización
 * en borrador queda enviada en la misma transacción: el cliente ya la ve.
 * Un trabajo cerrado hace más de 30 días ya no admite links: nacerían
 * vencidos.
 */
final readonly class CreatePortalLink
{
    public function __construct(
        private PortalLinkRepository $links,
        private PortalJobs $jobs,
        private IdGenerator $ids,
        private Clock $clock,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    public function handle(PortalJob $job): CreatedPortalLink
    {
        $now = $this->clock->now();

        if (! PortalLink::activeAt(null, PortalLink::expiresAt($this->jobs->closedAt($job)), $now)) {
            throw PortalJobClosed::create();
        }

        $token = PortalToken::generate();
        $link = PortalLink::create(PortalLinkId::fromString($this->ids->next()), $token, $job, $now);

        $this->transaction->run(function () use ($job, $now, $link): void {
            $this->jobs->share($job, $now);
            $this->links->save($link);
            $this->audit->record(new AuditEntry(
                AuditEntity::PortalLink,
                $link->id()->toString(),
                AuditAction::Created,
                workOrderId: $link->job()->workOrderId?->toString(),
                quoteId: $link->job()->quoteId?->toString(),
            ));
        });

        return new CreatedPortalLink($link->id(), $token);
    }
}
