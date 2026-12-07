<?php

declare(strict_types=1);

namespace Workshop\Audit\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Renglón de `audit_logs`. Solo se crean: nunca se editan ni se borran.
 *
 * @property int $id
 * @property string $actor
 * @property int|null $user_id
 * @property string $entity
 * @property string $entity_id
 * @property string $action
 * @property string|null $subject
 * @property string|null $work_order_id
 * @property string|null $quote_id
 * @property list<array{field: string, from: string|null, to: string|null}>|null $changes
 * @property string|null $correlation_id
 * @property Carbon $created_at
 */
#[Table('audit_logs', timestamps: false)]
final class AuditLogRecord extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
