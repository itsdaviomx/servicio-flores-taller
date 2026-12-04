<?php

declare(strict_types=1);

namespace Workshop\Catalog\Application;

use Workshop\Catalog\Domain\Service;
use Workshop\Catalog\Domain\ServiceDetails;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\InvalidInput;
use Workshop\Shared\Domain\Money;

/**
 * Datos de un servicio tal como llegan, sin validar. Los nombres de los
 * campos son los de la API, así los errores apuntan al campo correcto.
 */
final readonly class ServiceInput
{
    public const FIELDS = ['name', 'category', 'referencePrice', 'sortOrder', 'active'];

    public function __construct(
        public ?string $name = null,
        public ?string $category = null,
        public ?string $referencePrice = null,
        public ?int $sortOrder = null,
        public bool $active = true,
    ) {}

    public static function fromService(Service $service): self
    {
        $details = $service->details();

        return new self(
            name: $details->name,
            category: $details->category,
            referencePrice: $details->referencePrice?->toDecimal(),
            sortOrder: $details->sortOrder,
            active: $service->isActive(),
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
        foreach (array_keys($changes) as $field) {
            if (! in_array($field, self::FIELDS, true)) {
                throw InvalidInput::forField($field, 'Este campo no existe en el servicio.');
            }
        }

        return new self(
            name: self::text($changes, 'name', $this->name),
            category: self::text($changes, 'category', $this->category),
            referencePrice: self::text($changes, 'referencePrice', $this->referencePrice),
            sortOrder: self::integer($changes, 'sortOrder', $this->sortOrder),
            active: self::flag($changes, 'active', $this->active),
        );
    }

    /** Valida todos los campos y reporta todos los errores juntos. */
    public function toDetails(): ServiceDetails
    {
        $fields = new FieldParser;

        $name = $fields->parse('name', fn (): string => ServiceDetails::name($this->name));
        $category = $fields->parse('category', fn (): string => ServiceDetails::category($this->category));
        $price = $fields->parse('referencePrice', fn (): ?Money => ServiceDetails::referencePrice($this->referencePrice));
        $sortOrder = $fields->parse('sortOrder', fn (): int => ServiceDetails::sortOrder($this->sortOrder));

        $fields->throwIfInvalid();

        return new ServiceDetails((string) $name, (string) $category, $price, (int) $sortOrder);
    }

    /** @param  array<string, mixed>  $changes */
    private static function text(array $changes, string $field, ?string $current): ?string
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

    /** @param  array<string, mixed>  $changes */
    private static function integer(array $changes, string $field, ?int $current): ?int
    {
        if (! array_key_exists($field, $changes)) {
            return $current;
        }

        $value = $changes[$field];

        if ($value !== null && ! is_int($value)) {
            throw InvalidInput::forField($field, 'Debe ser un número entero o null.');
        }

        return $value;
    }

    /** @param  array<string, mixed>  $changes */
    private static function flag(array $changes, string $field, bool $current): bool
    {
        if (! array_key_exists($field, $changes)) {
            return $current;
        }

        $value = $changes[$field];

        if (! is_bool($value)) {
            throw InvalidInput::forField($field, 'Debe ser true o false.');
        }

        return $value;
    }
}
