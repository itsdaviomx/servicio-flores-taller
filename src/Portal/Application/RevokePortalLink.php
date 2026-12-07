<?php

declare(strict_types=1);

namespace Workshop\Portal\Application;

use Workshop\Portal\Domain\PortalLinkId;
use Workshop\Portal\Domain\PortalLinkNotFound;
use Workshop\Portal\Domain\PortalLinkRepository;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\AuditEntry;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\TransactionRunner;

/** El link deja de abrir el portal, también para quien ya lo tiene abierto. */
final readonly class RevokePortalLink
{
    public function __construct(
        private PortalLinkRepository $links,
        private Clock $clock,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    public function handle(PortalLinkId $id): void
    {
        $link = $this->links->find($id) ?? throw PortalLinkNotFound::withId($id);
        $link->revoke($this->clock->now());

        $this->transaction->run(function () use ($link): void {
            $this->links->save($link);
            $this->audit->record(new AuditEntry(
                AuditEntity::PortalLink,
                $link->id()->toString(),
                AuditAction::Revoked,
                workOrderId: $link->job()->workOrderId?->toString(),
                quoteId: $link->job()->quoteId?->toString(),
            ));
        });
    }
}
