<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Fila de `quote_decisions`: evidencia de una aceptación o rechazo. Solo se
 * inserta; nunca se edita.
 *
 * @property string $id
 * @property string $quote_id
 * @property int $quote_version
 * @property string $decision
 * @property string $channel
 * @property string|null $reason
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon $decided_at
 */
#[Table('quote_decisions', keyType: 'string', incrementing: false)]
final class QuoteDecisionRecord extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quote_version' => 'integer',
            'decided_at' => 'datetime',
        ];
    }
}
