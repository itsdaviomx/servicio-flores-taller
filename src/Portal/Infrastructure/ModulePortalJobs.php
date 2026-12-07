<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure;

use DateTimeImmutable;
use Workshop\Portal\Application\PortalJobs;
use Workshop\Portal\Domain\PortalJob;
use Workshop\Portal\Infrastructure\Persistence\PortalJobRows;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Quotes\Domain\QuoteRepository;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;
use Workshop\WorkOrders\Domain\WorkOrderRepository;

/**
 * Adaptador de PortalJobs: escribe por el dominio de Cotizaciones (enviar
 * un borrador) y lee el resto en plano.
 */
final readonly class ModulePortalJobs implements PortalJobs
{
    public function __construct(
        private QuoteRepository $quotes,
        private WorkOrderRepository $orders,
        private PortalJobRows $rows,
    ) {}

    public function share(PortalJob $job, DateTimeImmutable $at): void
    {
        if ($job->quoteId !== null) {
            $quote = $this->quotes->find($job->quoteId) ?? throw QuoteNotFound::withId($job->quoteId);

            if ($quote->send($at)) {
                $this->quotes->save($quote);
            }

            return;
        }

        if ($job->workOrderId !== null && $this->orders->find($job->workOrderId) === null) {
            throw WorkOrderNotFound::withId($job->workOrderId);
        }
    }

    public function closedAt(PortalJob $job): ?DateTimeImmutable
    {
        return $this->rows->closedAt(...$this->rows->rows($job));
    }

    public function quoteOf(PortalJob $job): ?QuoteId
    {
        [$quote] = $this->rows->rows($job);

        return $quote === null ? null : QuoteId::fromString($quote->string('id'));
    }
}
