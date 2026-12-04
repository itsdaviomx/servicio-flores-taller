<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application\Queries;

use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Application\Page;

/** Puerto de lectura de cotizaciones. */
interface QuoteQueries
{
    /**
     * Busca por folio, cliente o placas; filtra por estado, cliente o vehículo.
     *
     * @return Page<QuoteView> sin partidas
     */
    public function search(QuoteSearch $search): Page;

    /** Detalle con partidas, o null si no existe o fue dada de baja. */
    public function find(QuoteId $id): ?QuoteView;
}
