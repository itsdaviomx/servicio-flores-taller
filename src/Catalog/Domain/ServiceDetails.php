<?php

declare(strict_types=1);

namespace Workshop\Catalog\Domain;

use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Text;

/**
 * Lo que describe un servicio del catálogo, ya validado. El precio es una
 * sugerencia con IVA incluido: cada partida de una cotización lo copia y
 * lo puede cambiar.
 */
final readonly class ServiceDetails
{
    public const MAX_SORT_ORDER = 9999;

    /** Tope de la columna DECIMAL(10,2): 99,999,999.99. */
    private const MAX_PRICE_CENTS = 9_999_999_999;

    public string $name;

    public string $category;

    public ?Money $referencePrice;

    public int $sortOrder;

    public function __construct(
        string $name,
        string $category,
        ?Money $referencePrice = null,
        int $sortOrder = 0,
    ) {
        $this->name = self::name($name);
        $this->category = self::category($category);
        $this->referencePrice = self::checkedPrice($referencePrice);
        $this->sortOrder = self::sortOrder($sortOrder);
    }

    public static function name(?string $value): string
    {
        return Text::required($value, 120, 'el nombre');
    }

    /** Primera letra en mayúscula: "pintura" y "Pintura" quedan en el mismo grupo. */
    public static function category(?string $value): string
    {
        $category = Text::required($value, 50, 'la categoría');

        return mb_strtoupper(mb_substr($category, 0, 1)).mb_substr($category, 1);
    }

    /** Importe como texto decimal ("1250.00"); vacío = sin precio sugerido. */
    public static function referencePrice(?string $value): ?Money
    {
        $amount = $value === null ? '' : trim($value);

        return $amount === '' ? null : self::checkedPrice(Money::fromDecimal($amount));
    }

    /** Posición dentro de su categoría al cotizar; sin valor, 0. */
    public static function sortOrder(?int $value): int
    {
        $order = $value ?? 0;

        if ($order < 0 || $order > self::MAX_SORT_ORDER) {
            throw InvalidValue::because(sprintf('El orden va de 0 a %d.', self::MAX_SORT_ORDER));
        }

        return $order;
    }

    private static function checkedPrice(?Money $price): ?Money
    {
        if ($price === null) {
            return null;
        }

        if ($price->isNegative()) {
            throw InvalidValue::because('El precio de referencia no puede ser negativo.');
        }

        if ($price->greaterThan(Money::fromCents(self::MAX_PRICE_CENTS))) {
            throw InvalidValue::because('El precio de referencia admite hasta 99999999.99.');
        }

        return $price;
    }
}
