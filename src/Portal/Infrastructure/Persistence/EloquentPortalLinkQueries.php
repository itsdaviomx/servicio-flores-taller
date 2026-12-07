<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Persistence;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Workshop\Portal\Application\Queries\PortalLinkQueries;
use Workshop\Portal\Application\Queries\PortalLinkView;
use Workshop\Portal\Domain\PortalJob;
use Workshop\Portal\Domain\PortalLink;
use Workshop\Portal\Domain\PortalLinkId;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Application\PageRequest;
use Workshop\WorkOrders\Domain\WorkOrderId;

final readonly class EloquentPortalLinkQueries implements PortalLinkQueries
{
    public function __construct(
        private PortalJobRows $rows,
        private Clock $clock,
    ) {}

    public function find(PortalLinkId $id): ?PortalLinkView
    {
        $record = PortalLinkRecord::query()->find($id->toString());

        if ($record === null) {
            return null;
        }

        $job = $record->quote_id !== null
            ? PortalJob::quote(QuoteId::fromString($record->quote_id))
            : PortalJob::order(WorkOrderId::fromString((string) $record->work_order_id));

        return $this->toView($record, $this->rows->closedAt(...$this->rows->rows($job)));
    }

    public function forQuote(QuoteId $id, PageRequest $page, bool $newestFirst = true): ?Page
    {
        [$quote, $order] = $this->rows->rows(PortalJob::quote($id));

        return $quote === null ? null : $this->page($quote, $order, $page, $newestFirst);
    }

    public function forOrder(WorkOrderId $id, PageRequest $page, bool $newestFirst = true): ?Page
    {
        [$quote, $order] = $this->rows->rows(PortalJob::order($id));

        return $order === null ? null : $this->page($quote, $order, $page, $newestFirst);
    }

    /** @return Page<PortalLinkView> los links de la cotización y los de la orden */
    private function page(?Row $quote, ?Row $order, PageRequest $page, bool $newestFirst): Page
    {
        $closedAt = $this->rows->closedAt($quote, $order);
        $direction = $newestFirst ? 'desc' : 'asc';
        $paginator = PortalLinkRecord::query()
            ->where(function (Builder $query) use ($quote, $order): void {
                $query->whereRaw('1 = 0');

                if ($quote !== null) {
                    $query->orWhere('quote_id', $quote->string('id'));
                }

                if ($order !== null) {
                    $query->orWhere('work_order_id', $order->string('id'));
                }
            })
            ->orderBy('created_at', $direction)
            // UUIDv7: desempata en el orden en que se generaron.
            ->orderBy('id', $direction)
            ->paginate($page->perPage, ['*'], 'page', $page->page);

        return new Page(
            array_values(array_map(fn (PortalLinkRecord $record): PortalLinkView => $this->toView($record, $closedAt), $paginator->items())),
            $paginator->total(),
            $page,
        );
    }

    private function toView(PortalLinkRecord $record, ?DateTimeImmutable $closedAt): PortalLinkView
    {
        $revokedAt = $record->revoked_at?->toDateTimeImmutable();
        $expiresAt = PortalLink::expiresAt($closedAt);

        return new PortalLinkView(
            id: $record->id,
            quoteId: $record->quote_id,
            workOrderId: $record->work_order_id,
            createdAt: $record->created_at->toDateTimeImmutable(),
            lastUsedAt: $record->last_used_at?->toDateTimeImmutable(),
            revokedAt: $revokedAt,
            expiresAt: $expiresAt,
            active: PortalLink::activeAt($revokedAt, $expiresAt, $this->clock->now()),
        );
    }
}
