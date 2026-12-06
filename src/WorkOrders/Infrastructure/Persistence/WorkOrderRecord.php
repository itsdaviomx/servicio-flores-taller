<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Fila de `work_orders`. Solo persistencia: las reglas viven en el dominio.
 *
 * @property string $id
 * @property string $number
 * @property string|null $quote_id
 * @property string $customer_id
 * @property string $vehicle_id
 * @property string $status
 * @property string|null $hold_reason
 * @property Carbon $received_at
 * @property string|null $promised_on
 * @property Carbon|null $delivered_at
 * @property int|null $mileage
 * @property int|null $fuel_eighths
 * @property string|null $existing_damage
 * @property string|null $belongings
 * @property string $subtotal
 * @property string $discount
 * @property string $total
 * @property string|null $notes
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Collection<int, WorkOrderItemRecord> $items
 *
 * Columnas de los JOIN de EloquentWorkOrderQueries:
 * @property-read string|null $quote_number
 * @property-read string|null $customer_name
 * @property-read string|null $vehicle_make
 * @property-read string|null $vehicle_model
 * @property-read int|null $vehicle_year
 * @property-read string|null $vehicle_plate
 * @property-read string|null $paid
 * @property-read string|null $offsite_assignment_id
 * @property-read string|null $offsite_collaborator_id
 * @property-read string|null $offsite_contact_name
 * @property-read string|null $offsite_workshop_name
 * @property-read string|null $offsite_sent_on
 * @property-read string|null $offsite_expected_back_on
 */
#[Table('work_orders', keyType: 'string', incrementing: false)]
final class WorkOrderRecord extends Model
{
    /** @return HasMany<WorkOrderItemRecord, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(WorkOrderItemRecord::class, 'work_order_id')->orderBy('position');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'delivered_at' => 'datetime',
            'mileage' => 'integer',
            'fuel_eighths' => 'integer',
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'total' => 'decimal:2',
            'version' => 'integer',
            'vehicle_year' => 'integer',
            // SQLite suma decimales como flotantes: el cast los deja en "1500.00".
            'paid' => 'decimal:2',
        ];
    }
}
