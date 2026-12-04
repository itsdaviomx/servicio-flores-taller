<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure\Persistence;

use Database\Factories\CustomerRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Fila de `customers`. Solo persistencia: las reglas viven en el dominio.
 *
 * @property string $id
 * @property string $name
 * @property string|null $phone
 * @property string|null $whatsapp
 * @property string|null $email
 * @property string|null $notes
 * @property string|null $tax_id
 * @property string|null $legal_name
 * @property string|null $tax_regime
 * @property string|null $tax_zip
 * @property string|null $cfdi_use
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property int|null $vehicles_count
 */
#[Table('customers', keyType: 'string', incrementing: false)]
final class CustomerRecord extends Model
{
    /** @use HasFactory<CustomerRecordFactory> */
    use HasFactory;

    use SoftDeletes;

    /** @return HasMany<VehicleRecord, $this> */
    public function vehicles(): HasMany
    {
        return $this->hasMany(VehicleRecord::class, 'customer_id');
    }

    protected static function newFactory(): CustomerRecordFactory
    {
        return CustomerRecordFactory::new();
    }
}
