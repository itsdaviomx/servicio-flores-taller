<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Persistence;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use LogicException;
use Workshop\Catalog\Domain\ServiceId;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Domain\Quote;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteItem;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Quotes\Domain\QuoteNumber;
use Workshop\Quotes\Domain\QuoteRepository;
use Workshop\Quotes\Domain\QuoteStatus;
use Workshop\Quotes\Domain\QuoteTerms;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Quantity;
use Workshop\Shared\Domain\VersionConflict;

/**
 * Adaptador: implementa QuoteRepository con Eloquent. La concurrencia
 * optimista se resuelve en la base: `UPDATE … WHERE version = leída`.
 */
final readonly class EloquentQuoteRepository implements QuoteRepository
{
    public function __construct(private ConnectionInterface $connection) {}

    public function find(QuoteId $id): ?Quote
    {
        $record = QuoteRecord::query()->with('items')->find($id->toString());

        return $record === null ? null : $this->toDomain($record);
    }

    public function wasDeleted(QuoteId $id): bool
    {
        return QuoteRecord::onlyTrashed()->whereKey($id->toString())->exists();
    }

    public function save(Quote $quote): void
    {
        $this->connection->transaction(function () use ($quote): void {
            $id = $quote->id()->toString();

            $decision = $quote->newDecision();
            $sentAt = $quote->sentNow();

            if (QuoteRecord::withTrashed()->whereKey($id)->exists()) {
                $this->updateVersioned($quote, [
                    ...$this->columns($quote),
                    ...($decision === null ? [] : ['decided_at' => self::utc($decision->decidedAt)]),
                    ...($sentAt === null ? [] : ['sent_at' => self::utc($sentAt)]),
                ]);
                QuoteItemRecord::query()->where('quote_id', $id)->delete();
            } else {
                $record = new QuoteRecord;
                $record->forceFill(['id' => $id, 'version' => $quote->version(), ...$this->columns($quote)]);
                $record->save();
            }

            QuoteItemRecord::query()->insert(array_map(
                fn (QuoteItem $item, int $position): array => [
                    'id' => (string) Str::uuid7(),
                    'quote_id' => $id,
                    'service_id' => $item->serviceId?->toString(),
                    'description' => $item->description,
                    'quantity' => $item->quantity->toDecimal(),
                    'unit_price' => $item->unitPrice->toDecimal(),
                    'amount' => $item->amount->toDecimal(),
                    'position' => $position,
                ],
                $quote->items(),
                array_keys($quote->items()),
            ));

            if ($decision !== null) {
                QuoteDecisionRecord::query()->insert([
                    'id' => (string) Str::uuid7(),
                    'quote_id' => $id,
                    'quote_version' => $decision->quoteVersion,
                    'decision' => $decision->outcome->value,
                    'channel' => $decision->channel->value,
                    'reason' => $decision->reason,
                    'ip' => $decision->evidence?->ip,
                    'user_agent' => $decision->evidence?->userAgent,
                    'decided_at' => self::utc($decision->decidedAt),
                ]);
            }
        });
    }

    public function delete(Quote $quote): void
    {
        $this->updateVersioned($quote, ['deleted_at' => now()]);
    }

    /**
     * Guarda la versión siguiente solo si sigue siendo la que se leyó.
     *
     * @param  array<string, mixed>  $values
     */
    private function updateVersioned(Quote $quote, array $values): void
    {
        $id = $quote->id()->toString();

        $updated = QuoteRecord::query()
            ->whereKey($id)
            ->where('version', $quote->version())
            ->update([...$values, 'version' => $quote->version() + 1]);

        if ($updated === 0) {
            $current = QuoteRecord::query()->find($id);

            throw $current === null
                ? QuoteNotFound::withId($quote->id())
                : VersionConflict::on('La cotización', $quote->version(), $current->version);
        }
    }

    /** La base guarda en UTC, como la aplicación. */
    private static function utc(DateTimeImmutable $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->utc();
    }

    /** @return array<string, string|null> */
    private function columns(Quote $quote): array
    {
        $terms = $quote->terms();
        $totals = $quote->totals();

        return [
            'number' => $quote->number()->toString(),
            'customer_id' => $quote->customerId()->toString(),
            'vehicle_id' => $quote->vehicleId()->toString(),
            'status' => $quote->status()->value,
            'issued_on' => $terms->issuedOn->toString(),
            'valid_until' => $terms->validUntil?->toString(),
            'subtotal' => $totals->subtotal->toDecimal(),
            'discount' => $totals->discount->toDecimal(),
            'total' => $totals->total->toDecimal(),
            'notes' => $terms->notes,
            'internal_notes' => $terms->internalNotes,
        ];
    }

    private function toDomain(QuoteRecord $record): Quote
    {
        return Quote::restore(
            QuoteId::fromString($record->id),
            QuoteNumber::fromString($record->number ?? throw new LogicException("La cotización {$record->id} no tiene folio.")),
            CustomerId::fromString($record->customer_id),
            VehicleId::fromString($record->vehicle_id),
            QuoteStatus::from($record->status),
            new QuoteTerms(
                CalendarDate::fromString($record->issued_on),
                $record->valid_until === null ? null : CalendarDate::fromString($record->valid_until),
                Money::fromDecimal($record->discount),
                $record->notes,
                $record->internal_notes,
            ),
            array_values($record->items->map(fn (QuoteItemRecord $item): QuoteItem => new QuoteItem(
                $item->service_id === null ? null : ServiceId::fromString($item->service_id),
                $item->description,
                Quantity::fromDecimal($item->quantity),
                Money::fromDecimal($item->unit_price),
            ))->all()),
            $record->version,
        );
    }
}
