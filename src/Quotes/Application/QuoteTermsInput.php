<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

use Workshop\Quotes\Domain\QuoteTerms;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\InvalidInput;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;

/** Condiciones de la cotización tal como llegan, con los nombres de la API. */
final readonly class QuoteTermsInput
{
    public const FIELDS = ['issuedOn', 'validUntil', 'discount', 'notes', 'internalNotes'];

    public function __construct(
        public ?string $issuedOn = null,
        public ?string $validUntil = null,
        public ?string $discount = null,
        public ?string $notes = null,
        public ?string $internalNotes = null,
    ) {}

    public static function fromTerms(QuoteTerms $terms): self
    {
        return new self(
            issuedOn: $terms->issuedOn->toString(),
            validUntil: $terms->validUntil?->toString(),
            discount: $terms->discount->toDecimal(),
            notes: $terms->notes,
            internalNotes: $terms->internalNotes,
        );
    }

    /**
     * JSON Merge Patch (RFC 7396): campo ausente = sin cambio, null = borrar.
     *
     * @param  array<string, mixed>  $changes
     */
    public function withChanges(array $changes): self
    {
        foreach ($changes as $field => $value) {
            if (! in_array($field, self::FIELDS, true)) {
                throw InvalidInput::forField($field, 'Este campo no se puede cambiar con PATCH.');
            }

            if ($value !== null && ! is_string($value)) {
                throw InvalidInput::forField($field, 'Debe ser texto o null.');
            }
        }

        /** @var array<string, string|null> $changes */
        return new self(
            issuedOn: array_key_exists('issuedOn', $changes) ? $changes['issuedOn'] : $this->issuedOn,
            validUntil: array_key_exists('validUntil', $changes) ? $changes['validUntil'] : $this->validUntil,
            discount: array_key_exists('discount', $changes) ? $changes['discount'] : $this->discount,
            notes: array_key_exists('notes', $changes) ? $changes['notes'] : $this->notes,
            internalNotes: array_key_exists('internalNotes', $changes) ? $changes['internalNotes'] : $this->internalNotes,
        );
    }

    /**
     * Valida cada campo (los errores quedan en $fields) y arma las
     * condiciones si se puede.
     *
     * @param  CalendarDate|null  $defaultIssuedOn  fecha si no se envía (en el alta, hoy)
     */
    public function parse(FieldParser $fields, ?CalendarDate $defaultIssuedOn = null): ?QuoteTerms
    {
        $issuedOn = $fields->parse('issuedOn', function () use ($defaultIssuedOn): CalendarDate {
            $sent = $this->issuedOn === null ? '' : trim($this->issuedOn);

            return $sent === '' && $defaultIssuedOn !== null ? $defaultIssuedOn : QuoteTerms::issuedOn($sent);
        });
        $validUntil = $fields->parse('validUntil', fn (): ?CalendarDate => QuoteTerms::validUntil($this->validUntil));
        $discount = $fields->parse('discount', fn () => QuoteTerms::discount($this->discount));
        $notes = $fields->parse('notes', fn (): ?string => QuoteTerms::notes($this->notes));
        $internalNotes = $fields->parse('internalNotes', fn (): ?string => QuoteTerms::internalNotes($this->internalNotes));

        if ($issuedOn === null || $discount === null) {
            return null;
        }

        // Regla entre campos (vigencia ≥ fecha): el error va en la vigencia.
        return $fields->parse('validUntil', fn (): QuoteTerms => new QuoteTerms($issuedOn, $validUntil, $discount, $notes, $internalNotes));
    }

    /**
     * El descuento, si es válido aunque otro campo no lo sea: así la regla
     * "descuento ≤ subtotal" se reporta junto con los demás errores.
     */
    public function validDiscount(): ?Money
    {
        try {
            return QuoteTerms::discount($this->discount);
        } catch (InvalidValue) {
            return null;
        }
    }
}
