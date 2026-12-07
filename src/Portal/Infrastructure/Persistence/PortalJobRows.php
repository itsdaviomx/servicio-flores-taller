<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use stdClass;
use Workshop\Portal\Domain\PortalJob;

/**
 * Lecturas planas del trabajo de un link: la cotización y la orden, cada
 * una encontrada a partir de la otra. También cuándo terminó el trabajo,
 * que decide hasta cuándo sirve el link.
 */
final readonly class PortalJobRows
{
    public function __construct(private ConnectionInterface $connection) {}

    /** @return array{0: ?Row, 1: ?Row} la cotización y la orden */
    public function rows(PortalJob $job): array
    {
        if ($job->quoteId !== null) {
            $quote = $this->quote($job->quoteId->toString());
            $order = $quote === null ? null : $this->orderWhere('quote_id', $quote->string('id'));

            return [$quote, $order];
        }

        $order = $job->workOrderId === null ? null : $this->orderWhere('id', $job->workOrderId->toString());
        $quoteId = $order?->nullableString('quote_id');

        return [$quoteId === null ? null : $this->quote($quoteId), $order];
    }

    public function closedAt(?Row $quote, ?Row $order): ?DateTimeImmutable
    {
        if ($order !== null) {
            return match ($order->string('status')) {
                'delivered' => $order->nullableMoment('delivered_at') ?? $order->moment('updated_at'),
                'cancelled' => $this->cancelledAt($order),
                default => null,
            };
        }

        return match ($quote?->string('status')) {
            'rejected' => $quote->nullableMoment('decided_at') ?? $quote->moment('updated_at'),
            'expired' => $quote->moment('updated_at'),
            default => null,
        };
    }

    private function cancelledAt(Row $order): DateTimeImmutable
    {
        $change = $this->connection->table('work_order_status_changes')
            ->where('work_order_id', $order->string('id'))
            ->where('to_status', 'cancelled')
            ->orderByDesc('id')
            ->first(['created_at']);

        return $change instanceof stdClass ? (new Row($change))->moment('created_at') : $order->moment('updated_at');
    }

    private function quote(string $id): ?Row
    {
        $row = $this->connection->table('quotes')->where('id', $id)->whereNull('deleted_at')->first();

        return $row instanceof stdClass ? new Row($row) : null;
    }

    private function orderWhere(string $column, string $value): ?Row
    {
        $row = $this->connection->table('work_orders')->where($column, $value)->first();

        return $row instanceof stdClass ? new Row($row) : null;
    }
}
