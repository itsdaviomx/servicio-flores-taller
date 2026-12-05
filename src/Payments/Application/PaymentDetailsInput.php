<?php

declare(strict_types=1);

namespace Workshop\Payments\Application;

use Workshop\Payments\Domain\PaymentDetails;
use Workshop\Payments\Domain\PaymentMethod;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\InvalidInput;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;

/** Fecha, forma de pago, factura y notas tal como llegan, con los nombres de la API. */
final readonly class PaymentDetailsInput
{
    public const FIELDS = ['paidOn', 'method', 'isDeposit', 'invoiced', 'invoiceNumber', 'notes'];

    private const BOOLEANS = ['isDeposit', 'invoiced'];

    public function __construct(
        public ?string $paidOn = null,
        public ?string $method = null,
        public bool $isDeposit = false,
        public bool $invoiced = false,
        public ?string $invoiceNumber = null,
        public ?string $notes = null,
    ) {}

    public static function fromDetails(PaymentDetails $details): self
    {
        return new self(
            paidOn: $details->paidOn->toString(),
            method: $details->method->value,
            isDeposit: $details->isDeposit,
            invoiced: $details->invoiced,
            invoiceNumber: $details->invoiceNumber,
            notes: $details->notes,
        );
    }

    /**
     * JSON Merge Patch (RFC 7396): campo ausente = sin cambio, null = borrar.
     * El monto no está entre los campos: un pago mal capturado se cancela.
     *
     * @param  array<string, mixed>  $changes
     */
    public function withChanges(array $changes): self
    {
        foreach ($changes as $field => $value) {
            if ($field === 'amount') {
                throw InvalidInput::forField('amount', 'El monto no se cambia: cancela este pago y registra uno nuevo.');
            }

            if (! in_array($field, self::FIELDS, true)) {
                throw InvalidInput::forField($field, 'Este campo no se puede cambiar con PATCH.');
            }

            $boolean = in_array($field, self::BOOLEANS, true);

            if ($boolean ? ! is_bool($value) : $value !== null && ! is_string($value)) {
                throw InvalidInput::forField($field, $boolean ? 'Debe ser true o false.' : 'Debe ser texto o null.');
            }
        }

        $pick = fn (string $field, string|bool|null $current): mixed => array_key_exists($field, $changes)
            ? $changes[$field]
            : $current;

        return new self(
            paidOn: self::text($pick('paidOn', $this->paidOn)),
            method: self::text($pick('method', $this->method)),
            isDeposit: $pick('isDeposit', $this->isDeposit) === true,
            invoiced: $pick('invoiced', $this->invoiced) === true,
            invoiceNumber: self::text($pick('invoiceNumber', $this->invoiceNumber)),
            notes: self::text($pick('notes', $this->notes)),
        );
    }

    /** Sin fecha en el alta, el pago es de hoy. */
    public function orPaidOn(CalendarDate $today): self
    {
        return $this->paidOn !== null ? $this : new self(
            paidOn: $today->toString(),
            method: $this->method,
            isDeposit: $this->isDeposit,
            invoiced: $this->invoiced,
            invoiceNumber: $this->invoiceNumber,
            notes: $this->notes,
        );
    }

    /** Valida cada campo (los errores quedan en $fields) y arma los datos si se puede. */
    public function parse(FieldParser $fields, CalendarDate $today): ?PaymentDetails
    {
        $paidOn = $fields->parse('paidOn', function () use ($today): CalendarDate {
            $paidOn = CalendarDate::fromString($this->paidOn ?? throw InvalidValue::because('Falta la fecha del pago.'));
            PaymentDetails::checkPaidOn($paidOn, $today);

            return $paidOn;
        });
        $method = $fields->parse('method', fn (): PaymentMethod => PaymentMethod::fromInput($this->method));
        $invoiceNumber = $fields->parse('invoiceNumber', fn (): ?string => PaymentDetails::invoiceNumber($this->invoiceNumber));
        // null también es un valor válido: sin folio, sin notas.
        $invoiceNumberIsValid = $invoiceNumber !== null || self::isBlank($this->invoiceNumber);

        if ($invoiceNumberIsValid) {
            $fields->parse('invoiceNumber', fn () => PaymentDetails::checkInvoice($this->invoiced, $invoiceNumber));
            $invoiceNumberIsValid = $invoiceNumber === null || $this->invoiced;
        }

        $notes = $fields->parse('notes', fn (): ?string => PaymentDetails::notes($this->notes));
        $notesAreValid = $notes !== null || self::isBlank($this->notes);

        // Un campo inválido deja todo en null y su error en $fields: el caso
        // de uso no guarda nada mientras haya errores.
        return $paidOn === null || $method === null || ! $invoiceNumberIsValid || ! $notesAreValid
            ? null
            : new PaymentDetails($paidOn, $method, $this->isDeposit, $this->invoiced, $invoiceNumber, $notes);
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function isBlank(?string $value): bool
    {
        return $value === null || trim($value) === '';
    }
}
