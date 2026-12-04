<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Fila de `quote_items`. Se reescriben todas al guardar la cotización.
 *
 * @property string $id
 * @property string $quote_id
 * @property string|null $service_id
 * @property string $description
 * @property string $quantity
 * @property string $unit_price
 * @property string $amount
 * @property int $position
 */
#[Table('quote_items', keyType: 'string', incrementing: false)]
final class QuoteItemRecord extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'amount' => 'decimal:2',
            'position' => 'integer',
        ];
    }
}
