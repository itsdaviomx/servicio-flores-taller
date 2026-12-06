<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application;

use Workshop\Collaborators\Domain\Collaborator;
use Workshop\Collaborators\Domain\CollaboratorDetails;
use Workshop\Collaborators\Domain\Specialty;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\InvalidInput;
use Workshop\Shared\Domain\PhoneNumber;

/**
 * Datos de un colaborador tal como llegan, sin validar. Los nombres de los
 * campos son los de la API, así los errores apuntan al campo correcto.
 */
final readonly class CollaboratorInput
{
    public const FIELDS = ['contactName', 'workshopName', 'specialty', 'phone', 'whatsapp', 'address', 'mapsUrl', 'notes', 'active'];

    public function __construct(
        public ?string $contactName = null,
        public ?string $workshopName = null,
        public ?string $specialty = null,
        public ?string $phone = null,
        public ?string $whatsapp = null,
        public ?string $address = null,
        public ?string $mapsUrl = null,
        public ?string $notes = null,
        public bool $active = true,
    ) {}

    public static function fromCollaborator(Collaborator $collaborator): self
    {
        $details = $collaborator->details();

        return new self(
            contactName: $details->contactName,
            workshopName: $details->workshopName,
            specialty: $details->specialty->value,
            phone: $details->phone?->toString(),
            whatsapp: $details->whatsapp?->toString(),
            address: $details->address,
            mapsUrl: $details->mapsUrl,
            notes: $details->notes,
            active: $collaborator->isActive(),
        );
    }

    /**
     * Aplica un JSON Merge Patch (RFC 7396): campo ausente = sin cambio,
     * null = borrar el valor. `active` no admite null.
     *
     * @param  array<string, mixed>  $changes
     */
    public function withChanges(array $changes): self
    {
        foreach ($changes as $field => $value) {
            if (! in_array($field, self::FIELDS, true)) {
                throw InvalidInput::forField($field, 'Este campo no existe en el colaborador.');
            }

            if ($field === 'active' ? ! is_bool($value) : $value !== null && ! is_string($value)) {
                throw InvalidInput::forField($field, $field === 'active' ? 'Debe ser true o false.' : 'Debe ser texto o null.');
            }
        }

        $text = fn (string $field, ?string $current): ?string => array_key_exists($field, $changes)
            ? (is_string($changes[$field]) ? $changes[$field] : null)
            : $current;

        return new self(
            contactName: $text('contactName', $this->contactName),
            workshopName: $text('workshopName', $this->workshopName),
            specialty: $text('specialty', $this->specialty),
            phone: $text('phone', $this->phone),
            whatsapp: $text('whatsapp', $this->whatsapp),
            address: $text('address', $this->address),
            mapsUrl: $text('mapsUrl', $this->mapsUrl),
            notes: $text('notes', $this->notes),
            active: array_key_exists('active', $changes) ? $changes['active'] === true : $this->active,
        );
    }

    /** Valida todos los campos y reporta todos los errores juntos. */
    public function toDetails(): CollaboratorDetails
    {
        $fields = new FieldParser;

        $contactName = $fields->parse('contactName', fn (): string => CollaboratorDetails::contactName($this->contactName));
        $workshopName = $fields->parse('workshopName', fn (): ?string => CollaboratorDetails::workshopName($this->workshopName));
        $specialty = $fields->parse('specialty', fn (): Specialty => Specialty::fromInput($this->specialty));
        $phone = $fields->parse('phone', fn (): ?PhoneNumber => PhoneNumber::fromNullable($this->phone));
        $whatsapp = $fields->parse('whatsapp', fn (): ?PhoneNumber => PhoneNumber::fromNullable($this->whatsapp));
        $address = $fields->parse('address', fn (): ?string => CollaboratorDetails::address($this->address));
        $mapsUrl = $fields->parse('mapsUrl', fn (): ?string => CollaboratorDetails::mapsUrl($this->mapsUrl));
        $notes = $fields->parse('notes', fn (): ?string => CollaboratorDetails::notes($this->notes));

        $fields->throwIfInvalid();
        assert($contactName !== null && $specialty !== null);

        return new CollaboratorDetails($contactName, $specialty, $workshopName, $phone, $whatsapp, $address, $mapsUrl, $notes);
    }
}
