<?php

declare(strict_types=1);

namespace Workshop\Photos\Domain;

use DateInterval;
use DateTimeImmutable;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\WorkOrders\Domain\WorkOrderId;

/**
 * Una foto del carro, tomada para una cotización o para una orden. El
 * cliente solo la ve en el portal si se marca como visible; por omisión,
 * no.
 */
final class Photo
{
    /** Margen para un reloj del iPad algo adelantado. */
    private const CLOCK_SKEW = 'PT1H';

    private function __construct(
        private readonly PhotoId $id,
        private readonly VehicleId $vehicleId,
        private readonly ?WorkOrderId $workOrderId,
        private readonly ?QuoteId $quoteId,
        private PhotoKind $kind,
        private readonly PhotoFile $file,
        private bool $visibleToCustomer,
        private readonly DateTimeImmutable $takenAt,
    ) {}

    public static function ofOrder(
        PhotoId $id,
        VehicleId $vehicleId,
        WorkOrderId $workOrderId,
        PhotoKind $kind,
        PhotoFile $file,
        bool $visibleToCustomer,
        DateTimeImmutable $takenAt,
    ): self {
        self::checkOrderKind($kind);

        return new self($id, $vehicleId, $workOrderId, null, $kind, $file, $visibleToCustomer, $takenAt);
    }

    public static function ofQuote(
        PhotoId $id,
        VehicleId $vehicleId,
        QuoteId $quoteId,
        PhotoFile $file,
        bool $visibleToCustomer,
        DateTimeImmutable $takenAt,
    ): self {
        return new self($id, $vehicleId, null, $quoteId, PhotoKind::Quote, $file, $visibleToCustomer, $takenAt);
    }

    public static function restore(
        PhotoId $id,
        VehicleId $vehicleId,
        ?WorkOrderId $workOrderId,
        ?QuoteId $quoteId,
        PhotoKind $kind,
        PhotoFile $file,
        bool $visibleToCustomer,
        DateTimeImmutable $takenAt,
    ): self {
        return new self($id, $vehicleId, $workOrderId, $quoteId, $kind, $file, $visibleToCustomer, $takenAt);
    }

    /**
     * Cuándo se tomó: ISO-8601 con zona; sin valor, ahora. No puede ser
     * en el futuro (con una hora de margen por el reloj del dispositivo).
     */
    public static function parseTakenAt(?string $value, DateTimeImmutable $now): DateTimeImmutable
    {
        $value = $value === null ? '' : trim($value);

        if ($value === '') {
            return $now;
        }

        $takenAt = null;

        // Con o sin fracción de segundo: `toISOString()` del navegador manda milisegundos y `Z`.
        foreach ([DateTimeImmutable::ATOM, 'Y-m-d\\TH:i:s.vP', 'Y-m-d\\TH:i:s.uP'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!'.$format, $value);

            if ($parsed !== false && DateTimeImmutable::getLastErrors() === false) {
                $takenAt = $parsed;

                break;
            }
        }

        if ($takenAt === null) {
            throw InvalidValue::because('Usa fecha y hora ISO-8601 con zona, por ejemplo 2026-12-05T10:30:00-06:00.');
        }

        $latest = $now->add(new DateInterval(self::CLOCK_SKEW));

        if ($takenAt > $latest) {
            throw InvalidValue::because('No puede ser en el futuro.');
        }

        return $takenAt;
    }

    /** Recepción, avance o entrega; una foto de cotización no cambia de tipo. */
    public function changeKind(PhotoKind $kind): void
    {
        if ($this->workOrderId === null) {
            if ($kind !== PhotoKind::Quote) {
                throw InvalidValue::because('Las fotos de una cotización son de tipo quote.');
            }

            return;
        }

        self::checkOrderKind($kind);
        $this->kind = $kind;
    }

    public function showToCustomer(bool $visible): void
    {
        $this->visibleToCustomer = $visible;
    }

    public function id(): PhotoId
    {
        return $this->id;
    }

    public function vehicleId(): VehicleId
    {
        return $this->vehicleId;
    }

    public function workOrderId(): ?WorkOrderId
    {
        return $this->workOrderId;
    }

    public function quoteId(): ?QuoteId
    {
        return $this->quoteId;
    }

    public function kind(): PhotoKind
    {
        return $this->kind;
    }

    public function file(): PhotoFile
    {
        return $this->file;
    }

    public function isVisibleToCustomer(): bool
    {
        return $this->visibleToCustomer;
    }

    public function takenAt(): DateTimeImmutable
    {
        return $this->takenAt;
    }

    private static function checkOrderKind(PhotoKind $kind): void
    {
        if (! $kind->belongsToOrders()) {
            throw InvalidValue::because('En una orden usa intake (recepción), progress (avance) o delivery (entrega).');
        }
    }
}
