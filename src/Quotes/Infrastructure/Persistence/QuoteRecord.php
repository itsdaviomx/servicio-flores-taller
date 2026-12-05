<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Fila de `quotes`. Solo persistencia: las reglas viven en el dominio.
 *
 * @property string $id
 * @property string|null $number
 * @property string $customer_id
 * @property string $vehicle_id
 * @property string $status
 * @property string $issued_on
 * @property string|null $valid_until
 * @property string $subtotal
 * @property string $discount
 * @property string $total
 * @property string|null $notes
 * @property string|null $internal_notes
 * @property int $version
 * @property Carbon|null $sent_at
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Collection<int, QuoteItemRecord> $items
 * @property-read QuoteDecisionRecord|null $decision
 *
 * Columnas de los JOIN de EloquentQuoteQueries (cliente y vehículo):
 * @property-read string|null $customer_name
 * @property-read string|null $vehicle_make
 * @property-read string|null $vehicle_model
 * @property-read int|null $vehicle_year
 * @property-read string|null $vehicle_plate
 * @property-read string|null $work_order_id
 * @property-read string|null $work_order_number
 */
#[Table('quotes', keyType: 'string', incrementing: false)]
final class QuoteRecord extends Model
{
    use SoftDeletes;

    /** @return HasMany<QuoteItemRecord, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuoteItemRecord::class, 'quote_id')->orderBy('position');
    }

    /**
     * La decisión del cliente (aceptada o rechazada es definitiva: hay una a lo más).
     *
     * @return HasOne<QuoteDecisionRecord, $this>
     */
    public function decision(): HasOne
    {
        return $this->hasOne(QuoteDecisionRecord::class, 'quote_id')->latestOfMany('decided_at');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'total' => 'decimal:2',
            'version' => 'integer',
            'vehicle_year' => 'integer',
            'sent_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }
}
