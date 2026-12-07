<?php

declare(strict_types=1);

namespace Workshop\Shared\Application;

/**
 * Un campo que cambió, de un valor a otro. Los valores van como texto
 * (ver AuditValue); null es "sin valor".
 */
final readonly class AuditChange
{
    public function __construct(
        public string $field,
        public ?string $from,
        public ?string $to,
    ) {}

    /**
     * Los campos que difieren entre dos fotos de lo mismo, en el orden de
     * los campos.
     *
     * @param  array<string, string|null>  $before
     * @param  array<string, string|null>  $after
     * @return list<self>
     */
    public static function between(array $before, array $after): array
    {
        $changes = [];

        foreach (array_keys($before + $after) as $field) {
            $from = $before[$field] ?? null;
            $to = $after[$field] ?? null;

            if ($from !== $to) {
                $changes[] = new self((string) $field, $from, $to);
            }
        }

        return $changes;
    }

    /**
     * Con qué quedó algo al darlo de alta.
     *
     * @param  array<string, string|null>  $snapshot
     * @return list<self>
     */
    public static function initial(array $snapshot): array
    {
        return self::between([], $snapshot);
    }

    /**
     * Qué tenía algo al darlo de baja.
     *
     * @param  array<string, string|null>  $snapshot
     * @return list<self>
     */
    public static function final(array $snapshot): array
    {
        return self::between($snapshot, []);
    }
}
