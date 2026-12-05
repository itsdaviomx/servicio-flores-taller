<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

use Workshop\Catalog\Domain\ServiceId;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\WorkOrders\Domain\WorkOrder;
use Workshop\WorkOrders\Domain\WorkOrderItem;
use Workshop\WorkOrders\Domain\WorkOrderTotals;

/**
 * Valida las partidas y reporta los errores por campo, con su posición:
 * `items.2.unitPrice`.
 */
final readonly class WorkOrderItemsParser
{
    public function __construct(private CatalogServices $services) {}

    /**
     * @param  list<WorkOrderItemInput>  $inputs
     * @param  list<ServiceId>  $known  servicios que la orden ya referencia (aunque hoy estén dados de baja)
     * @return list<WorkOrderItem>|null null si alguna partida no es válida
     */
    public function parse(array $inputs, FieldParser $fields, array $known = []): ?array
    {
        if ($fields->parse('items', fn (): int => WorkOrder::checkItemCount(count($inputs))) === null) {
            return null;
        }

        $items = [];
        $valid = true;

        foreach ($inputs as $position => $input) {
            $field = fn (string $name): string => "items.{$position}.{$name}";

            $serviceId = $fields->parse($field('serviceId'), fn (): ?ServiceId => $this->serviceId($input->serviceId, $known));
            $description = $fields->parse($field('description'), fn (): string => WorkOrderItem::description($input->description));
            $quantity = $fields->parse($field('quantity'), fn () => WorkOrderItem::quantity($input->quantity));
            $unitPrice = $fields->parse($field('unitPrice'), fn () => WorkOrderItem::unitPrice($input->unitPrice));

            $item = $description === null || $quantity === null || $unitPrice === null
                ? null
                : $fields->parse($field('unitPrice'), fn (): WorkOrderItem => new WorkOrderItem($serviceId, $description, $quantity, $unitPrice));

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
     * @param  list<WorkOrderItem>  $items
     */
    public static function checkTotals(FieldParser $fields, array $items, Money $discount, string $discountField): void
    {
        $subtotal = $fields->parse('items', fn (): Money => WorkOrderTotals::subtotalOf($items));

        if ($subtotal !== null) {
            $fields->parse($discountField, fn (): WorkOrderTotals => new WorkOrderTotals($subtotal, $discount));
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
