<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

use Workshop\Shared\Domain\PhoneNumber;
use Workshop\Shared\Domain\Text;

/** Todo lo que se sabe de un cliente, ya validado. */
final readonly class CustomerDetails
{
    public string $name;

    public ?string $notes;

    public function __construct(
        string $name,
        public ?PhoneNumber $phone = null,
        public ?PhoneNumber $whatsapp = null,
        public ?EmailAddress $email = null,
        ?string $notes = null,
        public TaxProfile $taxProfile = new TaxProfile,
    ) {
        $this->name = self::name($name);
        $this->notes = self::notes($notes);
    }

    public static function name(?string $value): string
    {
        return Text::required($value, 150, 'el nombre');
    }

    public static function notes(?string $value): ?string
    {
        return Text::optional($value, 2000, 'las notas');
    }

    /** Teléfono al que se manda WhatsApp: el de WhatsApp, o el principal. */
    public function whatsappContact(): ?PhoneNumber
    {
        return $this->whatsapp ?? $this->phone;
    }
}
