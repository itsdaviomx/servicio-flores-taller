<?php

declare(strict_types=1);

namespace Workshop\Payments\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Fila de `payments`. Solo persistencia: las reglas viven en el dominio.
 *
 * @property string $id
 * @property string $work_order_id
 * @property string $amount
 * @property string $paid_on
 * @property string $method
 * @property bool $is_deposit
 * @property bool $invoiced
 * @property string|null $invoice_number
 * @property string|null $notes
 * @property Carbon|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * Columnas de los JOIN de EloquentPaymentQueries:
 * @property-read string|null $work_order_number
 * @property-read string|null $order_total
 * @property-read string|null $order_paid
 * @property-read string|null $customer_name
 * @property-read string|null $customer_tax_id
 * @property-read string|null $vehicle_make
 * @property-read string|null $vehicle_model
 * @property-read int|null $vehicle_year
 * @property-read string|null $vehicle_plate
 */
#[Table('payments', keyType: 'string', incrementing: false)]
final class PaymentRecord extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'is_deposit' => 'boolean',
            'invoiced' => 'boolean',
            'cancelled_at' => 'datetime',
            'version' => 'integer',
            'order_total' => 'decimal:2',
            // SQLite suma decimales como flotantes: el cast los deja en "1500.00".
            'order_paid' => 'decimal:2',
            'vehicle_year' => 'integer',
        ];
    }
}
