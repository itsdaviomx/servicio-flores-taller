<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http;

use BackedEnum;
use Illuminate\Http\Request;
use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Application\Sort;
use Workshop\Shared\Domain\InvalidValue;

/**
 * Lee y valida los parámetros de un listado según docs/api.md:
 *   ?page=1&perPage=20&q=texto&filter[campo]=valor&sort=-campo,otro&include=rel
 * Todo lo que no esté en la lista blanca del endpoint responde 400.
 *
 * @template TSort of BackedEnum
 */
final readonly class ListQuery
{
    private const MAX_SEARCH_LENGTH = 100;

    /**
     * @param  array<string, string>  $filters
     * @param  list<Sort<TSort>>  $sorts
     */
    private function __construct(
        public PageRequest $page,
        public ?string $search,
        public array $filters,
        public array $sorts,
    ) {}

    /**
     * @template TEnum of BackedEnum
     *
     * @param  class-string<TEnum>  $sortFields  enum cuyos valores son los nombres aceptados en `sort`
     * @param  list<string>  $allowedFilters
     * @param  list<Sort<TEnum>>  $defaultSort
     * @return self<TEnum>
     */
    public static function fromRequest(
        Request $request,
        string $sortFields,
        array $allowedFilters = [],
        array $defaultSort = [],
        bool $searchable = true,
    ): self {
        $allowedParameters = ['page', 'perPage', 'sort', 'filter'];

        if ($searchable) {
            $allowedParameters[] = 'q';
        }

        foreach (array_keys($request->query()) as $name) {
            if (! in_array($name, $allowedParameters, true)) {
                throw new InvalidQueryParameter((string) $name, sprintf('El parámetro "%s" no existe en este endpoint.', $name));
            }
        }

        $sorts = self::sorts($request, $sortFields);

        return new self(
            self::page($request),
            $searchable ? self::search($request) : null,
            self::filters($request, $allowedFilters),
            $sorts === [] ? $defaultSort : $sorts,
        );
    }

    private static function page(Request $request): PageRequest
    {
        $page = self::positiveInt($request, 'page', 1);
        $perPage = self::positiveInt($request, 'perPage', PageRequest::DEFAULT_SIZE);

        try {
            return new PageRequest($page, $perPage);
        } catch (InvalidValue $error) {
            throw new InvalidQueryParameter($page < 1 ? 'page' : 'perPage', $error->getMessage());
        }
    }

    private static function positiveInt(Request $request, string $name, int $default): int
    {
        $value = $request->query($name);

        if ($value === null) {
            return $default;
        }

        if (! is_string($value) || preg_match('/^\d{1,6}$/', $value) !== 1) {
            throw new InvalidQueryParameter($name, sprintf('"%s" debe ser un número entero positivo.', $name));
        }

        return (int) $value;
    }

    private static function search(Request $request): ?string
    {
        $value = $request->query('q');

        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw new InvalidQueryParameter('q', 'La búsqueda debe ser texto.');
        }

        $value = trim($value);

        if (mb_strlen($value) > self::MAX_SEARCH_LENGTH) {
            throw new InvalidQueryParameter('q', sprintf('La búsqueda admite hasta %d caracteres.', self::MAX_SEARCH_LENGTH));
        }

        return $value === '' ? null : $value;
    }

    /**
     * @param  list<string>  $allowed
     * @return array<string, string>
     */
    private static function filters(Request $request, array $allowed): array
    {
        $raw = $request->query('filter');

        if ($raw === null) {
            return [];
        }

        if (! is_array($raw)) {
            throw new InvalidQueryParameter('filter', 'Usa la forma filter[campo]=valor.');
        }

        $filters = [];

        foreach ($raw as $name => $value) {
            $name = (string) $name;

            if (! in_array($name, $allowed, true)) {
                throw new InvalidQueryParameter("filter[{$name}]", sprintf('No se puede filtrar por "%s".', $name));
            }

            if (! is_string($value) || $value === '') {
                throw new InvalidQueryParameter("filter[{$name}]", 'El filtro necesita un valor.');
            }

            $filters[$name] = $value;
        }

        return $filters;
    }

    /**
     * @template TEnum of BackedEnum
     *
     * @param  class-string<TEnum>  $fields
     * @return list<Sort<TEnum>>
     */
    private static function sorts(Request $request, string $fields): array
    {
        $raw = $request->query('sort');

        if ($raw === null) {
            return [];
        }

        if (! is_string($raw) || $raw === '') {
            throw new InvalidQueryParameter('sort', 'Usa la forma sort=campo o sort=-campo.');
        }

        $sorts = [];

        foreach (explode(',', $raw) as $item) {
            $descending = str_starts_with($item, '-');
            $field = $fields::tryFrom($descending ? substr($item, 1) : $item);

            if ($field === null) {
                $accepted = implode(', ', array_map(static fn (BackedEnum $case): string => (string) $case->value, $fields::cases()));

                throw new InvalidQueryParameter('sort', sprintf('No se puede ordenar por "%s". Campos válidos: %s.', $item, $accepted));
            }

            $sorts[] = new Sort($field, $descending);
        }

        return $sorts;
    }
}
