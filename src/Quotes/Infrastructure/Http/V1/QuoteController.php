<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Http\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Application\DecideQuote;
use Workshop\Quotes\Application\DeleteQuote;
use Workshop\Quotes\Application\PatchQuote;
use Workshop\Quotes\Application\PutQuote;
use Workshop\Quotes\Application\Queries\QuoteQueries;
use Workshop\Quotes\Application\Queries\QuoteSearch;
use Workshop\Quotes\Application\Queries\QuoteSortField;
use Workshop\Quotes\Application\RegisterQuote;
use Workshop\Quotes\Application\ReplaceQuoteItems;
use Workshop\Quotes\Domain\DecisionChannel;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Quotes\Domain\QuoteStatus;
use Workshop\Shared\Application\Sort;
use Workshop\Shared\Domain\Identifier;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Infrastructure\Http\ApiJson;
use Workshop\Shared\Infrastructure\Http\EntityTag;
use Workshop\Shared\Infrastructure\Http\InvalidQueryParameter;
use Workshop\Shared\Infrastructure\Http\ListQuery;
use Workshop\Shared\Infrastructure\Http\PaginatedResponse;

/**
 * Adaptador de entrada HTTP de cotizaciones. Toda respuesta con una
 * cotización lleva su ETag; los cambios exigen If-Match (RequireIfMatch).
 */
final readonly class QuoteController
{
    public function __construct(private QuoteQueries $queries) {}

    public function index(Request $request): JsonResponse
    {
        $list = ListQuery::fromRequest(
            $request,
            QuoteSortField::class,
            allowedFilters: ['status', 'customerId', 'vehicleId'],
            defaultSort: [new Sort(QuoteSortField::CreatedAt, descending: true)],
        );

        $filters = $list->filters;
        $status = null;

        if (isset($filters['status'])) {
            $status = QuoteStatus::tryFrom($filters['status'])
                ?? throw new InvalidQueryParameter('filter[status]', 'Usa draft, sent, accepted, rejected o expired.');
        }

        $page = $this->queries->search(new QuoteSearch(
            page: $list->page,
            text: $list->search,
            status: $status,
            customerId: isset($filters['customerId']) ? self::idFilter(CustomerId::class, 'customerId', $filters['customerId']) : null,
            vehicleId: isset($filters['vehicleId']) ? self::idFilter(VehicleId::class, 'vehicleId', $filters['vehicleId']) : null,
            sorts: $list->sorts,
        ));

        return PaginatedResponse::make($page, $request, QuotesJson::quote(...));
    }

    public function store(QuoteRequest $request, RegisterQuote $register): JsonResponse
    {
        $id = $register->handle($request->toInput());

        return $this->respondWith($id, 201, ['Location' => $this->location($id)]);
    }

    public function show(Request $request, string $quote): JsonResponse
    {
        ApiJson::includes($request, []);

        return $this->respondWith(QuoteId::fromString($quote));
    }

    public function put(QuoteRequest $request, string $quote, PutQuote $put): JsonResponse
    {
        $id = QuoteId::fromString($quote);

        return $put->handle($id, $request->toInput())
            ? $this->respondWith($id, 201, ['Location' => $this->location($id)])
            : $this->respondWith($id);
    }

    public function patch(QuotePatchRequest $request, string $quote, PatchQuote $patch): JsonResponse
    {
        $id = QuoteId::fromString($quote);
        $patch->handle($id, EntityTag::expectedVersion($request), $request->changes(), $request->items());

        return $this->respondWith($id);
    }

    public function replaceItems(QuoteItemsRequest $request, string $quote, ReplaceQuoteItems $replace): JsonResponse
    {
        $id = QuoteId::fromString($quote);
        $replace->handle($id, EntityTag::expectedVersion($request), $request->toItems());

        return $this->respondWith($id);
    }

    /** Aceptada o rechazada en persona: responde la cotización ya decidida. */
    public function decide(DecisionRequest $request, string $quote, DecideQuote $decide): JsonResponse
    {
        $id = QuoteId::fromString($quote);
        $decide->handle($id, EntityTag::expectedVersion($request), $request->toInput(), DecisionChannel::InPerson);

        return $this->respondWith($id);
    }

    public function destroy(Request $request, string $quote, DeleteQuote $delete): Response
    {
        $delete->handle(QuoteId::fromString($quote), EntityTag::expectedVersion($request));

        return response()->noContent();
    }

    /** @param  array<string, string>  $headers */
    private function respondWith(QuoteId $id, int $status = 200, array $headers = []): JsonResponse
    {
        $view = $this->queries->find($id) ?? throw QuoteNotFound::withId($id);

        return ApiJson::data(QuotesJson::quote($view), $status, ['ETag' => EntityTag::forVersion($view->version), ...$headers]);
    }

    private function location(QuoteId $id): string
    {
        return route('api.v1.quotes.show', ['quote' => $id->toString()]);
    }

    /**
     * @template T of Identifier
     *
     * @param  class-string<T>  $type
     * @return T
     */
    private static function idFilter(string $type, string $name, string $value): Identifier
    {
        try {
            return $type::fromString($value);
        } catch (InvalidValue $error) {
            throw new InvalidQueryParameter("filter[{$name}]", $error->getMessage());
        }
    }
}
