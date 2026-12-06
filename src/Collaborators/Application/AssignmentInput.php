<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application;

use Closure;
use Workshop\Collaborators\Domain\AssignmentDetails;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\VehicleLocation;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\InvalidInput;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;

/** Lo acordado con el maestro tal como llega, con los nombres de la API. */
final readonly class AssignmentInput
{
    public const FIELDS = ['collaboratorId', 'scope', 'vehicleLocation', 'sentOn', 'expectedBackOn', 'agreedCost', 'notes'];

    public function __construct(
        public ?string $collaboratorId = null,
        public ?string $scope = null,
        public ?string $vehicleLocation = null,
        public ?string $sentOn = null,
        public ?string $expectedBackOn = null,
        public ?string $agreedCost = null,
        public ?string $notes = null,
    ) {}

    public static function fromDetails(AssignmentDetails $details): self
    {
        return new self(
            collaboratorId: $details->collaboratorId->toString(),
            scope: $details->scope,
            vehicleLocation: $details->vehicleLocation->value,
            sentOn: $details->sentOn->toString(),
            expectedBackOn: $details->expectedBackOn?->toString(),
            agreedCost: $details->agreedCost?->toDecimal(),
            notes: $details->notes,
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

        $pick = fn (string $field, ?string $current): ?string => array_key_exists($field, $changes)
            ? (is_string($changes[$field]) ? $changes[$field] : null)
            : $current;

        return new self(
            collaboratorId: $pick('collaboratorId', $this->collaboratorId),
            scope: $pick('scope', $this->scope),
            vehicleLocation: $pick('vehicleLocation', $this->vehicleLocation),
            sentOn: $pick('sentOn', $this->sentOn),
            expectedBackOn: $pick('expectedBackOn', $this->expectedBackOn),
            agreedCost: $pick('agreedCost', $this->agreedCost),
            notes: $pick('notes', $this->notes),
        );
    }

    /** Sin fecha en el alta, se mandó hoy. */
    public function orSentOn(CalendarDate $today): self
    {
        return $this->sentOn !== null && trim($this->sentOn) !== '' ? $this : new self(
            collaboratorId: $this->collaboratorId,
            scope: $this->scope,
            vehicleLocation: $this->vehicleLocation,
            sentOn: $today->toString(),
            expectedBackOn: $this->expectedBackOn,
            agreedCost: $this->agreedCost,
            notes: $this->notes,
        );
    }

    /**
     * Valida cada campo (los errores quedan en $fields) y arma los datos si
     * se puede. $checkCollaborator decide si ese colaborador puede recibir
     * el trabajo; lanza InvalidValue si no.
     *
     * @param  Closure(CollaboratorId): void  $checkCollaborator
     */
    public function parse(FieldParser $fields, CalendarDate $today, Closure $checkCollaborator): ?AssignmentDetails
    {
        $collaboratorId = $fields->parse('collaboratorId', function () use ($checkCollaborator): CollaboratorId {
            $id = self::isBlank($this->collaboratorId)
                ? throw InvalidValue::because('Elige a quién se le manda.')
                : CollaboratorId::fromString((string) $this->collaboratorId);
            $checkCollaborator($id);

            return $id;
        });
        $scope = $fields->parse('scope', fn (): string => AssignmentDetails::scope($this->scope));
        $location = $fields->parse('vehicleLocation', fn (): VehicleLocation => VehicleLocation::fromInput($this->vehicleLocation));
        $sentOn = $fields->parse('sentOn', function () use ($today): CalendarDate {
            $sentOn = self::isBlank($this->sentOn)
                ? throw InvalidValue::because('Falta la fecha en que se mandó.')
                : CalendarDate::fromString(trim((string) $this->sentOn));
            AssignmentDetails::checkSentOn($sentOn, $today);

            return $sentOn;
        });
        $expectedBackOn = $fields->parse('expectedBackOn', fn (): ?CalendarDate => self::isBlank($this->expectedBackOn)
            ? null
            : CalendarDate::fromString(trim((string) $this->expectedBackOn)));
        $expectedIsValid = $expectedBackOn !== null || self::isBlank($this->expectedBackOn);

        if ($sentOn !== null && $expectedBackOn !== null) {
            $fields->parse('expectedBackOn', fn () => AssignmentDetails::checkExpectedBack($sentOn, $expectedBackOn));
            $expectedIsValid = ! $expectedBackOn->isBefore($sentOn);
        }

        $cost = $fields->parse('agreedCost', fn (): ?Money => AssignmentDetails::agreedCost($this->agreedCost));
        $costIsValid = $cost !== null || self::isBlank($this->agreedCost);
        $notes = $fields->parse('notes', fn (): ?string => AssignmentDetails::notes($this->notes));
        $notesAreValid = $notes !== null || self::isBlank($this->notes);

        // Un campo inválido deja todo en null y su error en $fields: el caso
        // de uso no guarda nada mientras haya errores.
        return $collaboratorId === null || $scope === null || $location === null || $sentOn === null
            || ! $expectedIsValid || ! $costIsValid || ! $notesAreValid
            ? null
            : new AssignmentDetails($collaboratorId, $scope, $location, $sentOn, $expectedBackOn, $cost, $notes);
    }

    private static function isBlank(?string $value): bool
    {
        return $value === null || trim($value) === '';
    }
}
