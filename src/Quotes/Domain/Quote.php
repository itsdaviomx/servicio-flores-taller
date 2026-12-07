<?php

declare(strict_types=1);

namespace Workshop\Quotes\Domain;

use DateTimeImmutable;
use Workshop\Catalog\Domain\ServiceId;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\VersionConflict;

/**
 * Cotización de un vehículo: partidas, condiciones y totales calculados.
 *
 * El cliente se copia del dueño del vehículo al cotizar: si el vehículo
 * cambia de dueño después, la cotización conserva a quien se le hizo.
 * `version` sube con cada cambio guardado (concurrencia optimista).
 */
final class Quote
{
    public const MAX_ITEMS = 100;

    /** Decisión tomada desde que se leyó: el repositorio la guarda como evidencia. */
    private ?QuoteDecision $newDecision = null;

    /** Cuándo se envió, si fue desde que se leyó: el repositorio guarda la fecha. */
    private ?DateTimeImmutable $sentNow = null;

    /** @param  list<QuoteItem>  $items */
    private function __construct(
        private readonly QuoteId $id,
        private readonly QuoteNumber $number,
        private readonly CustomerId $customerId,
        private readonly VehicleId $vehicleId,
        private QuoteStatus $status,
        private QuoteTerms $terms,
        private array $items,
        private QuoteTotals $totals,
        private readonly int $version,
    ) {}

    /** @param  list<QuoteItem>  $items */
    public static function draft(
        QuoteId $id,
        QuoteNumber $number,
        CustomerId $customerId,
        VehicleId $vehicleId,
        QuoteTerms $terms,
        array $items,
    ): self {
        $items = self::checkedItems($items);

        return new self($id, $number, $customerId, $vehicleId, QuoteStatus::Draft, $terms, $items, self::totalsFor($items, $terms), 1);
    }

    /**
     * Reconstrucción desde la persistencia.
     *
     * @param  list<QuoteItem>  $items
     */
    public static function restore(
        QuoteId $id,
        QuoteNumber $number,
        CustomerId $customerId,
        VehicleId $vehicleId,
        QuoteStatus $status,
        QuoteTerms $terms,
        array $items,
        int $version,
    ): self {
        return new self($id, $number, $customerId, $vehicleId, $status, $terms, $items, self::totalsFor($items, $terms), $version);
    }

    /**
     * @param  list<QuoteItem>  $items
     * @return list<QuoteItem>
     */
    public static function checkedItems(array $items): array
    {
        self::checkItemCount(count($items));

        return $items;
    }

    public static function checkItemCount(int $count): int
    {
        if ($count > self::MAX_ITEMS) {
            throw InvalidValue::because(sprintf('Una cotización admite hasta %d partidas.', self::MAX_ITEMS));
        }

        return $count;
    }

    public function changeTerms(QuoteTerms $terms): void
    {
        $this->revise($terms, $this->items);
    }

    /** @param  list<QuoteItem>  $items */
    public function replaceItems(array $items): void
    {
        $this->revise($this->terms, $items);
    }

    /**
     * Condiciones y partidas juntas: los totales se validan una sola vez con
     * el resultado (bajar el descuento y quitar partidas a la vez es válido
     * aunque cada cambio por separado no lo fuera).
     *
     * @param  list<QuoteItem>  $items
     */
    public function revise(QuoteTerms $terms, array $items): void
    {
        $this->ensureChangesAllowed();
        $items = self::checkedItems($items);
        $this->totals = self::totalsFor($items, $terms);
        $this->terms = $terms;
        $this->items = $items;
    }

    /**
     * El cliente acepta o rechaza la versión leída (la que vio). Es
     * definitivo: después la cotización ya no cambia. `$today` es la fecha
     * del taller, para la vigencia.
     */
    public function decide(
        DecisionOutcome $outcome,
        DecisionChannel $channel,
        ?string $reason,
        DateTimeImmutable $at,
        CalendarDate $today,
        ?DecisionEvidence $evidence = null,
    ): void {
        $this->ensureDecidable($today);

        if ($outcome === DecisionOutcome::Accepted && $this->items === []) {
            throw QuoteConflict::withoutItems();
        }

        $this->newDecision = new QuoteDecision($outcome, $channel, $reason, $this->version, $at, $evidence);
        $this->status = $outcome->status();
    }

    /**
     * El cliente ya puede verla (se generó su link del portal): un borrador
     * pasa a enviada. En cualquier otro estado no cambia nada.
     *
     * @return bool si cambió (y hay que guardarla)
     */
    public function send(DateTimeImmutable $at): bool
    {
        if ($this->status !== QuoteStatus::Draft) {
            return false;
        }

        if ($this->items === []) {
            throw QuoteConflict::emptyToSend();
        }

        $this->status = QuoteStatus::Sent;
        $this->sentNow = $at;

        return true;
    }

    public function sentNow(): ?DateTimeImmutable
    {
        return $this->sentNow;
    }

    /**
     * Abierta y dentro de su vigencia. Nada marca la cotización como vencida
     * al pasar la fecha: se compara aquí, con la fecha del taller. Sigue
     * admitiendo cambios, así que el taller puede extender la vigencia.
     */
    public function ensureDecidable(CalendarDate $today): void
    {
        if ($this->status->isDecided()) {
            throw QuoteConflict::alreadyDecided($this->status);
        }

        if (! $this->status->allowsDecision()) {
            throw QuoteConflict::locked($this->status);
        }

        // Vale hasta el día de su vigencia, inclusive; sin vigencia, no vence.
        $validUntil = $this->terms->validUntil;

        if ($validUntil !== null && $validUntil->isBefore($today)) {
            throw QuoteConflict::expired($validUntil);
        }
    }

    public function newDecision(): ?QuoteDecision
    {
        return $this->newDecision;
    }

    public function ensureVersion(int $expected): void
    {
        if ($expected !== $this->version) {
            throw VersionConflict::on('La cotización', $expected, $this->version);
        }
    }

    public function ensureChangesAllowed(): void
    {
        if (! $this->status->allowsChanges()) {
            throw QuoteConflict::locked($this->status);
        }
    }

    public function ensureDeletable(): void
    {
        if (! $this->status->allowsDeletion()) {
            throw QuoteConflict::notDraft($this->status);
        }
    }

    /**
     * Mismo contenido que un alta: así un PUT repetido (red inestable) se
     * reconoce como la misma petición.
     *
     * @param  list<QuoteItem>  $items
     */
    public function matches(VehicleId $vehicleId, QuoteTerms $terms, array $items): bool
    {
        if (! $this->vehicleId->equals($vehicleId) || ! $this->terms->equals($terms) || count($items) !== count($this->items)) {
            return false;
        }

        foreach ($this->items as $position => $item) {
            if (! isset($items[$position]) || ! $item->equals($items[$position])) {
                return false;
            }
        }

        return true;
    }

    /** @return list<ServiceId> servicios que ya referencian sus partidas */
    public function serviceIds(): array
    {
        return array_values(array_filter(array_map(fn (QuoteItem $item): ?ServiceId => $item->serviceId, $this->items)));
    }

    public function id(): QuoteId
    {
        return $this->id;
    }

    public function number(): QuoteNumber
    {
        return $this->number;
    }

    public function customerId(): CustomerId
    {
        return $this->customerId;
    }

    public function vehicleId(): VehicleId
    {
        return $this->vehicleId;
    }

    public function status(): QuoteStatus
    {
        return $this->status;
    }

    public function terms(): QuoteTerms
    {
        return $this->terms;
    }

    /** @return list<QuoteItem> */
    public function items(): array
    {
        return $this->items;
    }

    public function totals(): QuoteTotals
    {
        return $this->totals;
    }

    /** Versión con la que se leyó. */
    public function version(): int
    {
        return $this->version;
    }

    /** @param  list<QuoteItem>  $items */
    private static function totalsFor(array $items, QuoteTerms $terms): QuoteTotals
    {
        return new QuoteTotals(QuoteTotals::subtotalOf($items), $terms->discount);
    }
}
