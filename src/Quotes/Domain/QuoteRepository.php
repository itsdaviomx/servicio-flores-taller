<?php

declare(strict_types=1);

namespace Workshop\Quotes\Domain;

/** Puerto de salida: persistencia de cotizaciones con sus partidas. */
interface QuoteRepository
{
    /** Cotización vigente, o null si no existe o fue dada de baja. */
    public function find(QuoteId $id): ?Quote;

    /** Existió y fue dada de baja. */
    public function wasDeleted(QuoteId $id): bool;

    /**
     * Alta (versión 1) o cambio. Un cambio guarda la versión siguiente solo
     * si nadie la cambió desde que se leyó; si no, VersionConflict.
     */
    public function save(Quote $quote): void;

    /** Baja lógica, con el mismo control de versión. */
    public function delete(Quote $quote): void;
}
