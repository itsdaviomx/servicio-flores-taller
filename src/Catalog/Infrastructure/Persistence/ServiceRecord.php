<?php

declare(strict_types=1);

namespace Workshop\Catalog\Infrastructure\Persistence;

use Database\Factories\ServiceRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Fila de `services`. Solo persistencia: las reglas viven en el dominio.
 *
 * @property string $id
 * @property string $name
 * @property string $category
 * @property string|null $reference_price
 * @property bool $active
 * @property int $sort_order
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
#[Table('services', keyType: 'string', incrementing: false)]
final class ServiceRecord extends Model
{
    /** @use HasFactory<ServiceRecordFactory> */
    use HasFactory;

    use SoftDeletes;

    protected static function newFactory(): ServiceRecordFactory
    {
        return ServiceRecordFactory::new();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'reference_price' => 'decimal:2',
            'active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
