<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Domain;

use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\PhoneNumber;
use Workshop\Shared\Domain\Text;

/**
 * Lo que se sabe de un maestro o taller externo, ya validado. El nombre del
 * maestro es obligatorio; el del taller, no (muchos trabajan solos).
 */
final readonly class CollaboratorDetails
{
    public const NAME_MAX = 150;

    public const ADDRESS_MAX = 255;

    public const MAPS_URL_MAX = 500;

    public const NOTES_MAX = 2000;

    public string $contactName;

    public ?string $workshopName;

    public ?string $address;

    public ?string $mapsUrl;

    public ?string $notes;

    public function __construct(
        string $contactName,
        public Specialty $specialty,
        ?string $workshopName = null,
        public ?PhoneNumber $phone = null,
        public ?PhoneNumber $whatsapp = null,
        ?string $address = null,
        ?string $mapsUrl = null,
        ?string $notes = null,
    ) {
        $this->contactName = self::contactName($contactName);
        $this->workshopName = self::workshopName($workshopName);
        $this->address = self::address($address);
        $this->mapsUrl = self::mapsUrl($mapsUrl);
        $this->notes = self::notes($notes);
    }

    public static function contactName(?string $value): string
    {
        return Text::required($value, self::NAME_MAX, 'el nombre del maestro');
    }

    public static function workshopName(?string $value): ?string
    {
        return Text::optional($value, self::NAME_MAX, 'el nombre del taller');
    }

    public static function address(?string $value): ?string
    {
        return Text::optional($value, self::ADDRESS_MAX, 'la dirección');
    }

    /**
     * Link para llegar (Google Maps u otro). Solo http(s): la app lo abre
     * como enlace, y un `javascript:` ahí sería código en la página.
     */
    public static function mapsUrl(?string $value): ?string
    {
        $url = Text::optional($value, self::MAPS_URL_MAX, 'el link del mapa');

        if ($url === null) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = parse_url($url, PHP_URL_HOST);

        if (! in_array($scheme, ['http', 'https'], true) || ! is_string($host) || $host === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw InvalidValue::because('El link del mapa debe empezar con https://, como el que copia Google Maps.');
        }

        return $url;
    }

    public static function notes(?string $value): ?string
    {
        return Text::optional($value, self::NOTES_MAX, 'las notas');
    }

    /** A quién se le manda WhatsApp: el de WhatsApp, o el teléfono. */
    public function whatsappContact(): ?PhoneNumber
    {
        return $this->whatsapp ?? $this->phone;
    }
}
