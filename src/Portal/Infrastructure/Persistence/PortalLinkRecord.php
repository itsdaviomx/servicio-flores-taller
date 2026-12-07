<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Fila de `portal_links`. Solo persistencia: las reglas viven en el dominio.
 *
 * @property string $id
 * @property string $token_hash
 * @property string|null $quote_id
 * @property string|null $work_order_id
 * @property Carbon $created_at
 * @property Carbon|null $last_used_at
 * @property Carbon|null $revoked_at
 */
#[Table('portal_links', keyType: 'string', incrementing: false, timestamps: false)]
final class PortalLinkRecord extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
