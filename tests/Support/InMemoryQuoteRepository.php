<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Quotes\Domain\Quote;
use Workshop\Quotes\Domain\QuoteDecision;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteRepository;
use Workshop\Shared\Domain\VersionConflict;

/**
 * Doble en memoria de QuoteRepository, con el mismo control de versión que
 * la base: guardar sube la versión y rechaza una versión vieja.
 */
final class InMemoryQuoteRepository implements QuoteRepository
{
    /** @var array<string, Quote> */
    private array $active = [];

    /** @var array<string, true> */
    private array $deleted = [];

    /** @var array<string, list<QuoteDecision>> evidencia guardada por cotización */
    private array $decisions = [];

    public function find(QuoteId $id): ?Quote
    {
        $quote = $this->active[$id->toString()] ?? null;

        return $quote === null ? null : clone $quote;
    }

    public function wasDeleted(QuoteId $id): bool
    {
        return isset($this->deleted[$id->toString()]);
    }

    public function save(Quote $quote): void
    {
        $key = $quote->id()->toString();
        $stored = $this->active[$key] ?? null;

        if ($stored !== null && $stored->version() !== $quote->version()) {
            throw VersionConflict::on('La cotización', $quote->version(), $stored->version());
        }

        $decision = $quote->newDecision();

        if ($decision !== null) {
            $this->decisions[$key][] = $decision;
        }

        $this->active[$key] = Quote::restore(
            $quote->id(),
            $quote->number(),
            $quote->customerId(),
            $quote->vehicleId(),
            $quote->status(),
            $quote->terms(),
            $quote->items(),
            $stored === null ? $quote->version() : $quote->version() + 1,
        );
    }

    public function delete(Quote $quote): void
    {
        $key = $quote->id()->toString();
        unset($this->active[$key]);
        $this->deleted[$key] = true;
    }

    /** Guarda tal cual (por ejemplo, una cotización ya aceptada). */
    public function put(Quote $quote): void
    {
        $this->active[$quote->id()->toString()] = $quote;
    }

    public function stored(string $id): ?Quote
    {
        return $this->active[$id] ?? null;
    }

    /** @return list<QuoteDecision> */
    public function decisions(string $id): array
    {
        return $this->decisions[$id] ?? [];
    }

    public function count(): int
    {
        return count($this->active);
    }
}
