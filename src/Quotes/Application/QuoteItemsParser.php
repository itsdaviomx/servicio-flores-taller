<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

use Workshop\Catalog\Domain\ServiceId;
use Workshop\Quotes\Domain\Quote;
use Workshop\Quotes\Domain\QuoteItem;
use Workshop\Quotes\Domain\QuoteTotals;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;

/**
 * Valida las partidas y reporta los errores por campo, con su posición:
 * `items.2.unitPrice`.
 */
final readonly class QuoteItemsParser
{
    public function __construct(private CatalogServices $services) {}

    /**
     * @param  list<QuoteItemInput>  $inputs
     * @param  list<ServiceId>  $known  servicios que la cotización ya referencia (aunque hoy estén dados de baja)
     * @return list<QuoteItem>|null null si alguna partida no es válida
     */
    public function parse(array $inputs, FieldParser $fields, array $known = []): ?array
    {
        if ($fields->parse('items', fn (): int => Quote::checkItemCount(count($inputs))) === null) {
            return null;
        }

        $items = [];
        $valid = true;

        foreach ($inputs as $position => $input) {
            $field = fn (string $name): string => "items.{$position}.{$name}";

            $serviceId = $fields->parse($field('serviceId'), fn (): ?ServiceId => $this->serviceId($input->serviceId, $known));
            $description = $fields->parse($field('description'), fn (): string => QuoteItem::description($input->description));
            $quantity = $fields->parse($field('quantity'), fn () => QuoteItem::quantity($input->quantity));
            $unitPrice = $fields->parse($field('unitPrice'), fn () => QuoteItem::unitPrice($input->unitPrice));

            $item = $description === null || $quantity === null || $unitPrice === null
                ? null
                : $fields->parse($field('unitPrice'), fn (): QuoteItem => new QuoteItem($serviceId, $description, $quantity, $unitPrice));

            if ($item === null) {
                $valid = false;
            } else {
                $items[] = $item;
            }
        }

        return $valid ? $items : null;
    }

    /**
     * Totales: el subtotal cabe en la columna y el descuento no lo rebasa.
     *
     * @param  list<QuoteItem>  $items
     */
    public static function checkTotals(FieldParser $fields, array $items, Money $discount, string $discountField): void
    {
        $subtotal = $fields->parse('items', fn (): Money => QuoteTotals::subtotalOf($items));

        if ($subtotal !== null) {
            $fields->parse($discountField, fn (): QuoteTotals => new QuoteTotals($subtotal, $discount));
        }
    }

    /** @param  list<ServiceId>  $known */
    private function serviceId(?string $value, array $known): ?ServiceId
    {
        $raw = $value === null ? '' : trim($value);

        if ($raw === '') {
            return null;
        }

        $id = ServiceId::fromString($raw);

        foreach ($known as $existing) {
            if ($existing->equals($id)) {
                return $id;
            }
        }

        return $this->services->exists($id)
            ? $id
            : throw InvalidValue::because('El servicio no existe o fue dado de baja.');
    }
}
