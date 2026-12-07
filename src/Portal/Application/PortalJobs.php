<?php

declare(strict_types=1);

namespace Workshop\Portal\Application;

use DateTimeImmutable;
use Workshop\Portal\Domain\PortalJob;
use Workshop\Quotes\Domain\QuoteId;

/**
 * Puerto: lo que el portal necesita de Cotizaciones y Órdenes. El adaptador
 * usa sus repositorios para escribir y lecturas planas para lo demás.
 */
interface PortalJobs
{
    /**
     * El trabajo existe y el cliente ya puede verlo: una cotización en
     * borrador pasa a enviada. Si no existe → QuoteNotFound o WorkOrderNotFound.
     */
    public function share(PortalJob $job, DateTimeImmutable $at): void;

    /** Cuándo terminó: carro entregado, orden cancelada o cotización rechazada. */
    public function closedAt(PortalJob $job): ?DateTimeImmutable;

    /** La cotización del trabajo: la del link o la de la que salió la orden. */
    public function quoteOf(PortalJob $job): ?QuoteId;
}
