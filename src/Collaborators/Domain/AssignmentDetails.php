<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Domain;

use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Text;

/**
 * Lo que se acordó con el maestro y se puede corregir mientras trabaja:
 * a quién, qué, cuánto se le pagará (costo interno, el cliente no lo ve),
 * dónde y cuándo.
 */
final readonly class AssignmentDetails
{
    public const SCOPE_MAX = 255;

    public const NOTES_MAX = 2000;

    /** Lo que cabe en DECIMAL(10,2). */
    public const MAX_COST_CENTS = 9_999_999_999;

    public string $scope;

    public ?string $notes;

    public function __construct(
        public CollaboratorId $collaboratorId,
        string $scope,
        public VehicleLocation $vehicleLocation,
        public CalendarDate $sentOn,
        public ?CalendarDate $expectedBackOn = null,
        public ?Money $agreedCost = null,
        ?string $notes = null,
    ) {
        $this->scope = self::scope($scope);
        $this->notes = self::notes($notes);
        self::checkAgreedCost($agreedCost);
        self::checkExpectedBack($sentOn, $expectedBackOn);
    }

    public static function scope(?string $value): string
    {
        return Text::optional($value, self::SCOPE_MAX, 'el trabajo')
            ?? throw InvalidValue::because('Escribe qué se le mandó a hacer.');
    }

    public static function notes(?string $value): ?string
    {
        return Text::optional($value, self::NOTES_MAX, 'las notas');
    }

    /** Texto decimal ("2500.00"); vacío = todavía no se acuerda. */
    public static function agreedCost(?string $value): ?Money
    {
        $amount = $value === null ? '' : trim($value);

        if ($amount === '') {
            return null;
        }

        $cost = Money::fromDecimal($amount);
        self::checkAgreedCost($cost);

        return $cost;
    }

    public static function checkAgreedCost(?Money $cost): void
    {
        if ($cost === null) {
            return;
        }

        if ($cost->isNegative()) {
            throw InvalidValue::because('Lo acordado no puede ser negativo.');
        }

        if ($cost->cents() > self::MAX_COST_CENTS) {
            throw InvalidValue::because('Lo acordado admite hasta 99999999.99.');
        }
    }

    /** Se registra el día que se mandó o después, nunca antes. */
    public static function checkSentOn(CalendarDate $sentOn, CalendarDate $today): void
    {
        if ($today->isBefore($sentOn)) {
            throw InvalidValue::because('La fecha en que se mandó no puede ser futura.');
        }
    }

    public static function checkExpectedBack(CalendarDate $sentOn, ?CalendarDate $expectedBackOn): void
    {
        if ($expectedBackOn !== null && $expectedBackOn->isBefore($sentOn)) {
            throw InvalidValue::because('No puede ser antes de la fecha en que se mandó.');
        }
    }
}
