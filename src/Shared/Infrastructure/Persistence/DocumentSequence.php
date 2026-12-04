<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Persistence;

use Illuminate\Database\ConnectionInterface;
use LogicException;

/**
 * Folios consecutivos por serie ("quotes-2026" → 1, 2, 3…), sin huecos.
 *
 * Debe correr dentro de la transacción del alta: el UPDATE bloquea la fila
 * de la serie hasta el commit, así dos altas simultáneas no repiten folio, y
 * si el alta falla el número se libera con el rollback.
 */
final readonly class DocumentSequence
{
    public function __construct(private ConnectionInterface $connection) {}

    public function next(string $series): int
    {
        $table = fn () => $this->connection->table('document_sequences')->where('series', $series);

        $this->connection->table('document_sequences')->insertOrIgnore(['series' => $series, 'last_value' => 0]);
        $table()->increment('last_value');

        $value = $table()->value('last_value');

        return is_numeric($value) ? (int) $value : throw new LogicException("La serie {$series} no existe.");
    }
}
