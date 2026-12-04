<?php

declare(strict_types=1);

namespace Workshop\Customers\Application;

use Workshop\Customers\Domain\CustomerDetails;
use Workshop\Customers\Domain\EmailAddress;
use Workshop\Customers\Domain\PhoneNumber;
use Workshop\Customers\Domain\TaxId;
use Workshop\Customers\Domain\TaxProfile;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\InvalidInput;

/**
 * Datos de un cliente tal como llegan (texto sin validar). Los nombres de
 * los campos son los de la API, así los errores apuntan al campo correcto.
 */
final readonly class CustomerInput
{
    public const FIELDS = [
        'name', 'phone', 'whatsapp', 'email', 'notes',
        'taxId', 'legalName', 'taxRegime', 'taxZip', 'cfdiUse',
    ];

    public function __construct(
        public ?string $name = null,
        public ?string $phone = null,
        public ?string $whatsapp = null,
        public ?string $email = null,
        public ?string $notes = null,
        public ?string $taxId = null,
        public ?string $legalName = null,
        public ?string $taxRegime = null,
        public ?string $taxZip = null,
        public ?string $cfdiUse = null,
    ) {}

    public static function fromDetails(CustomerDetails $details): self
    {
        $tax = $details->taxProfile;

        return new self(
            name: $details->name,
            phone: $details->phone?->toString(),
            whatsapp: $details->whatsapp?->toString(),
            email: $details->email?->toString(),
            notes: $details->notes,
            taxId: $tax->taxId?->toString(),
            legalName: $tax->legalName,
            taxRegime: $tax->taxRegime,
            taxZip: $tax->taxZip,
            cfdiUse: $tax->cfdiUse,
        );
    }

    /**
     * Aplica un JSON Merge Patch (RFC 7396): campo ausente = sin cambio,
     * null = borrar el valor.
     *
     * @param  array<string, mixed>  $changes
     */
    public function withChanges(array $changes): self
    {
        foreach (array_keys($changes) as $field) {
            if (! in_array($field, self::FIELDS, true)) {
                throw InvalidInput::forField($field, 'Este campo no existe en el cliente.');
            }
        }

        return new self(
            name: self::pick($changes, 'name', $this->name),
            phone: self::pick($changes, 'phone', $this->phone),
            whatsapp: self::pick($changes, 'whatsapp', $this->whatsapp),
            email: self::pick($changes, 'email', $this->email),
            notes: self::pick($changes, 'notes', $this->notes),
            taxId: self::pick($changes, 'taxId', $this->taxId),
            legalName: self::pick($changes, 'legalName', $this->legalName),
            taxRegime: self::pick($changes, 'taxRegime', $this->taxRegime),
            taxZip: self::pick($changes, 'taxZip', $this->taxZip),
            cfdiUse: self::pick($changes, 'cfdiUse', $this->cfdiUse),
        );
    }

    /** Valida todos los campos y reporta todos los errores juntos. */
    public function toDetails(): CustomerDetails
    {
        $fields = new FieldParser;

        $name = $fields->parse('name', fn (): string => CustomerDetails::name($this->name));
        $phone = $fields->parse('phone', fn (): ?PhoneNumber => PhoneNumber::fromNullable($this->phone));
        $whatsapp = $fields->parse('whatsapp', fn (): ?PhoneNumber => PhoneNumber::fromNullable($this->whatsapp));
        $email = $fields->parse('email', fn (): ?EmailAddress => EmailAddress::fromNullable($this->email));
        $notes = $fields->parse('notes', fn (): ?string => CustomerDetails::notes($this->notes));
        $taxId = $fields->parse('taxId', fn (): ?TaxId => TaxId::fromNullable($this->taxId));
        $legalName = $fields->parse('legalName', fn (): ?string => TaxProfile::legalName($this->legalName));
        $taxRegime = $fields->parse('taxRegime', fn (): ?string => TaxProfile::taxRegime($this->taxRegime));
        $taxZip = $fields->parse('taxZip', fn (): ?string => TaxProfile::taxZip($this->taxZip));
        $cfdiUse = $fields->parse('cfdiUse', fn (): ?string => TaxProfile::cfdiUse($this->cfdiUse));

        $fields->throwIfInvalid();

        return new CustomerDetails(
            (string) $name,
            $phone,
            $whatsapp,
            $email,
            $notes,
            new TaxProfile($taxId, $legalName, $taxRegime, $taxZip, $cfdiUse),
        );
    }

    /** @param  array<string, mixed>  $changes */
    private static function pick(array $changes, string $field, ?string $current): ?string
    {
        if (! array_key_exists($field, $changes)) {
            return $current;
        }

        $value = $changes[$field];

        if ($value !== null && ! is_string($value)) {
            throw InvalidInput::forField($field, 'Debe ser texto o null.');
        }

        return $value;
    }
}
