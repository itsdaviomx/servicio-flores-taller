<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Persistence;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use stdClass;
use Workshop\Portal\Application\Queries\PortalItemView;
use Workshop\Portal\Application\Queries\PortalJobQueries;
use Workshop\Portal\Application\Queries\PortalJobView;
use Workshop\Portal\Application\Queries\PortalOrderView;
use Workshop\Portal\Application\Queries\PortalPhotoFile;
use Workshop\Portal\Application\Queries\PortalPhotoView;
use Workshop\Portal\Application\Queries\PortalQuoteView;
use Workshop\Portal\Application\Queries\PortalStageView;
use Workshop\Portal\Domain\PortalJob;
use Workshop\Portal\Domain\PortalLink;
use Workshop\Shared\Domain\Money;

/**
 * Lecturas planas para el cliente. Cada consulta elige columnas: lo interno
 * (notas del taller, colaboradores, datos de recepción) ni siquiera se lee.
 */
final readonly class EloquentPortalJobQueries implements PortalJobQueries
{
    /** Tope de fotos en el portal: de sobra para un trabajo, y la respuesta no crece sin límite. */
    private const MAX_PHOTOS = 200;

    public function __construct(
        private ConnectionInterface $connection,
        private PortalJobRows $rows,
    ) {}

    public function job(PortalJob $job): ?PortalJobView
    {
        [$quote, $order] = $this->rows->rows($job);
        $main = $order ?? $quote;

        if ($main === null) {
            return null;
        }

        $vehicle = $this->first($this->connection->table('vehicles')->where('id', $main->string('vehicle_id')), ['make', 'model', 'year', 'color', 'plate']);
        $customer = $this->first($this->connection->table('customers')->where('id', $main->string('customer_id')), ['name']);

        return new PortalJobView(
            customerName: $customer?->string('name') ?? '',
            vehicleMake: $vehicle?->string('make') ?? '',
            vehicleModel: $vehicle?->string('model') ?? '',
            vehicleYear: $vehicle?->nullableInt('year'),
            vehicleColor: $vehicle?->nullableString('color'),
            vehiclePlate: $vehicle?->nullableString('plate'),
            quote: $quote === null ? null : $this->quote($quote),
            workOrder: $order === null ? null : $this->order($order),
            photos: $this->photos($quote, $order),
            expiresAt: PortalLink::expiresAt($this->rows->closedAt($quote, $order)),
        );
    }

    public function visiblePhoto(PortalJob $job, string $photoId): ?PortalPhotoFile
    {
        [$quote, $order] = $this->rows->rows($job);
        $photo = $this->first($this->visiblePhotos($quote, $order)->where('id', $photoId), ['id', 'path', 'thumbnail_path']);

        return $photo === null ? null : new PortalPhotoFile($photo->string('id'), $photo->string('path'), $photo->string('thumbnail_path'));
    }

    private function quote(Row $quote): PortalQuoteView
    {
        $decision = $this->first(
            $this->connection->table('quote_decisions')->where('quote_id', $quote->string('id'))->orderByDesc('decided_at'),
            ['decision', 'decided_at'],
        );

        return new PortalQuoteView(
            number: $quote->string('number'),
            status: $quote->string('status'),
            issuedOn: $quote->string('issued_on'),
            validUntil: $quote->nullableString('valid_until'),
            items: $this->items('quote_items', 'quote_id', $quote->string('id')),
            subtotal: $quote->money('subtotal'),
            discount: $quote->money('discount'),
            total: $quote->money('total'),
            notes: $quote->nullableString('notes'),
            version: $quote->int('version'),
            decision: $decision?->string('decision'),
            decidedAt: $decision?->moment('decided_at'),
        );
    }

    private function order(Row $order): PortalOrderView
    {
        $total = Money::fromDecimal($order->money('total'));
        $paid = Money::zero();

        // Se suma con Money, no en SQL: SQLite sumaría los decimales como flotantes.
        foreach ($this->all($this->connection->table('payments')->where('work_order_id', $order->string('id'))->whereNull('cancelled_at'), ['amount']) as $payment) {
            $paid = $paid->add(Money::fromDecimal($payment->money('amount')));
        }

        return new PortalOrderView(
            number: $order->string('number'),
            status: $order->string('status'),
            holdReason: $order->nullableString('hold_reason'),
            receivedAt: $order->moment('received_at'),
            promisedOn: $order->nullableString('promised_on'),
            deliveredAt: $order->nullableMoment('delivered_at'),
            items: $this->items('work_order_items', 'work_order_id', $order->string('id')),
            subtotal: $order->money('subtotal'),
            discount: $order->money('discount'),
            total: $total->toDecimal(),
            paid: $paid->toDecimal(),
            balance: $total->subtract($paid)->toDecimal(),
            history: array_map(
                fn (Row $change): PortalStageView => new PortalStageView(
                    status: $change->string('to_status'),
                    holdReason: $change->nullableString('hold_reason'),
                    // La nota es del taller, salvo que la haya marcado para el cliente.
                    note: $change->bool('visible_to_customer') ? $change->nullableString('note') : null,
                    at: $change->moment('created_at'),
                ),
                $this->all(
                    $this->connection->table('work_order_status_changes')->where('work_order_id', $order->string('id'))->orderBy('id'),
                    ['to_status', 'hold_reason', 'note', 'visible_to_customer', 'created_at'],
                ),
            ),
        );
    }

    /** @return list<PortalItemView> */
    private function items(string $table, string $column, string $id): array
    {
        return array_map(
            fn (Row $item): PortalItemView => new PortalItemView(
                description: $item->string('description'),
                quantity: $item->quantity('quantity'),
                unitPrice: $item->money('unit_price'),
                amount: $item->money('amount'),
            ),
            $this->all(
                $this->connection->table($table)->where($column, $id)->orderBy('position'),
                ['description', 'quantity', 'unit_price', 'amount'],
            ),
        );
    }

    /** @return list<PortalPhotoView> */
    private function photos(?Row $quote, ?Row $order): array
    {
        return array_map(
            fn (Row $photo): PortalPhotoView => new PortalPhotoView(
                id: $photo->string('id'),
                kind: $photo->string('kind'),
                width: $photo->int('width'),
                height: $photo->int('height'),
                takenAt: $photo->moment('taken_at'),
            ),
            $this->all(
                $this->visiblePhotos($quote, $order)->orderBy('taken_at')->orderBy('id')->limit(self::MAX_PHOTOS),
                ['id', 'kind', 'width', 'height', 'taken_at'],
            ),
        );
    }

    /** Fotos marcadas como visibles de la cotización y de la orden. */
    private function visiblePhotos(?Row $quote, ?Row $order): Builder
    {
        return $this->connection->table('photos')
            ->where('visible_to_customer', true)
            ->where(function (Builder $query) use ($quote, $order): void {
                $query->whereRaw('1 = 0');

                if ($quote !== null) {
                    $query->orWhere('quote_id', $quote->string('id'));
                }

                if ($order !== null) {
                    $query->orWhere('work_order_id', $order->string('id'));
                }
            });
    }

    /** @param  list<string>  $columns */
    private function first(Builder $query, array $columns): ?Row
    {
        $row = $query->first($columns);

        return $row instanceof stdClass ? new Row($row) : null;
    }

    /**
     * @param  list<string>  $columns
     * @return list<Row>
     */
    private function all(Builder $query, array $columns): array
    {
        return array_values($query->get($columns)->map(fn (stdClass $row): Row => new Row($row))->all());
    }
}
