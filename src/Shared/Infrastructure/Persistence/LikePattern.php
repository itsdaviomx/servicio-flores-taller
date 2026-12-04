<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Persistence;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * Búsqueda "contiene" segura: escapa % y _ del texto del usuario para que
 * "50%" busque literalmente "50%". Usa "!" como carácter de escape porque
 * funciona igual en MySQL y en SQLite.
 */
final class LikePattern
{
    public static function contains(string $text): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text).'%';
    }

    /**
     * @param  literal-string  $column  nombre fijo de columna; nunca entrada del usuario
     */
    public static function orWhereContains(Builder $query, string $column, string $text): void
    {
        $query->orWhereRaw("{$column} LIKE ? ESCAPE '!'", [self::contains($text)]);
    }
}
