<?php

declare(strict_types=1);

namespace Workshop\Photos\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Fila de `photos`. Solo persistencia: las reglas viven en el dominio.
 *
 * @property string $id
 * @property string $vehicle_id
 * @property string|null $work_order_id
 * @property string|null $quote_id
 * @property string $kind
 * @property string $path
 * @property string $thumbnail_path
 * @property int $width
 * @property int $height
 * @property int $bytes
 * @property bool $visible_to_customer
 * @property Carbon $taken_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Table('photos', keyType: 'string', incrementing: false)]
final class PhotoRecord extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'bytes' => 'integer',
            'visible_to_customer' => 'boolean',
            'taken_at' => 'datetime',
        ];
    }
}
