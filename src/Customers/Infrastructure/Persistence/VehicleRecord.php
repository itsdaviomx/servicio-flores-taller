<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure\Persistence;

use Database\Factories\VehicleRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Fila de `vehicles`.
 *
 * @property string $id
 * @property string $customer_id
 * @property string $make
 * @property string $model
 * @property int|null $year
 * @property string|null $color
 * @property string|null $paint_code
 * @property string|null $plate
 * @property string|null $vin
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property-read CustomerRecord|null $customer
 */
#[Table('vehicles', keyType: 'string', incrementing: false)]
final class VehicleRecord extends Model
{
    /** @use HasFactory<VehicleRecordFactory> */
    use HasFactory;

    use SoftDeletes;

    /** @return BelongsTo<CustomerRecord, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(CustomerRecord::class, 'customer_id')->withTrashed();
    }

    protected function casts(): array
    {
        return ['year' => 'integer'];
    }

    protected static function newFactory(): VehicleRecordFactory
    {
        return VehicleRecordFactory::new();
    }
}
