<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

use Workshop\Quotes\Domain\Quote;
use Workshop\Quotes\Domain\QuoteItem;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\AuditEntry;
use Workshop\Shared\Application\AuditValue;

/** Qué anota la bitácora de una cotización: lo que cambia el precio. */
final class QuoteAudit
{
    /** @return array<string, string|null> partidas, descuento y total */
    public static function snapshot(Quote $quote): array
    {
        return [
            'items' => AuditValue::lines(array_map(
                static fn (QuoteItem $item): string => AuditValue::line($item->quantity, $item->description, $item->amount),
                $quote->items(),
            )),
            'discount' => AuditValue::money($quote->totals()->discount),
            'total' => AuditValue::money($quote->totals()->total),
        ];
    }

    /** @param  list<AuditChange>  $changes */
    public static function entry(Quote $quote, AuditAction $action, array $changes): AuditEntry
    {
        return new AuditEntry(
            AuditEntity::Quote,
            $quote->id()->toString(),
            $action,
            $changes,
            subject: $quote->number()->toString(),
            quoteId: $quote->id()->toString(),
        );
    }
}
