<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Fila de `work_order_status_changes`: un paso del historial. Solo se
 * inserta; nunca se edita.
 *
 * @property int $id
 * @property string $work_order_id
 * @property string|null $from_status
 * @property string $to_status
 * @property string|null $hold_reason
 * @property string|null $note
 * @property bool $visible_to_customer
 * @property Carbon $created_at
 */
#[Table('work_order_status_changes')]
final class WorkOrderStatusChangeRecord extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'visible_to_customer' => 'boolean',
            'created_at' => 'datetime',
        ];
    }
}
