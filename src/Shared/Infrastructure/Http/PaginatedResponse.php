<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Workshop\Shared\Application\Page;

/**
 * Colección paginada: { data, meta, links }. Los links conservan los
 * filtros y el orden de la petición original.
 */
final class PaginatedResponse
{
    /**
     * @template T
     *
     * @param  Page<T>  $page
     * @param  callable(T): array<string, mixed>  $toArray
     */
    public static function make(Page $page, Request $request, callable $toArray): JsonResponse
    {
        $current = $page->request->page;
        $last = $page->lastPage();

        return new JsonResponse([
            'data' => array_map($toArray, $page->items),
            'meta' => [
                'currentPage' => $current,
                'perPage' => $page->request->perPage,
                'total' => $page->total,
                'lastPage' => $last,
            ],
            'links' => [
                'first' => self::url($request, 1),
                'prev' => $current > 1 ? self::url($request, min($current - 1, $last)) : null,
                'next' => $current < $last ? self::url($request, $current + 1) : null,
                'last' => self::url($request, $last),
            ],
        ], options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function url(Request $request, int $page): string
    {
        $query = array_merge($request->query(), ['page' => $page]);

        return $request->url().'?'.http_build_query($query, encoding_type: PHP_QUERY_RFC3986);
    }
}
