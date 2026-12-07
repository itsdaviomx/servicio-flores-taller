<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Workshop\Portal\Domain\PortalJob;
use Workshop\Portal\Domain\PortalLink;
use Workshop\Portal\Domain\PortalLinkId;
use Workshop\Portal\Domain\PortalLinkRepository;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\WorkOrders\Domain\WorkOrderId;

final class EloquentPortalLinkRepository implements PortalLinkRepository
{
    public function find(PortalLinkId $id): ?PortalLink
    {
        $record = PortalLinkRecord::query()->find($id->toString());

        return $record === null ? null : $this->toDomain($record);
    }

    public function findByTokenHash(string $tokenHash): ?PortalLink
    {
        $record = PortalLinkRecord::query()->where('token_hash', $tokenHash)->first();

        return $record === null ? null : $this->toDomain($record);
    }

    public function save(PortalLink $link): void
    {
        $record = PortalLinkRecord::query()->find($link->id()->toString()) ?? new PortalLinkRecord;

        $record->id = $link->id()->toString();
        $record->token_hash = $link->tokenHash();
        $record->quote_id = $link->job()->quoteId?->toString();
        $record->work_order_id = $link->job()->workOrderId?->toString();
        // La base guarda en UTC, como la aplicación.
        $record->created_at = self::utc($link->createdAt());
        $record->last_used_at = $link->lastUsedAt() === null ? null : self::utc($link->lastUsedAt());
        $record->revoked_at = $link->revokedAt() === null ? null : self::utc($link->revokedAt());
        $record->save();
    }

    private static function utc(DateTimeImmutable $moment): Carbon
    {
        return Carbon::instance($moment)->utc();
    }

    private function toDomain(PortalLinkRecord $record): PortalLink
    {
        return PortalLink::restore(
            PortalLinkId::fromString($record->id),
            $record->token_hash,
            $record->quote_id !== null
                ? PortalJob::quote(QuoteId::fromString($record->quote_id))
                : PortalJob::order(WorkOrderId::fromString((string) $record->work_order_id)),
            $record->created_at->toDateTimeImmutable(),
            $record->last_used_at?->toDateTimeImmutable(),
            $record->revoked_at?->toDateTimeImmutable(),
        );
    }
}
