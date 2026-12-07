<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Http\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Workshop\Portal\Application\CreatedPortalLink;
use Workshop\Portal\Application\CreatePortalLink;
use Workshop\Portal\Application\Queries\PortalLinkQueries;
use Workshop\Portal\Application\Queries\PortalLinkView;
use Workshop\Portal\Application\RevokePortalLink;
use Workshop\Portal\Domain\PortalJob;
use Workshop\Portal\Domain\PortalLinkId;
use Workshop\Portal\Domain\PortalLinkNotFound;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Application\Sort;
use Workshop\Shared\Infrastructure\Http\ApiJson;
use Workshop\Shared\Infrastructure\Http\ListQuery;
use Workshop\Shared\Infrastructure\Http\PaginatedResponse;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;

/**
 * Los links del portal, del lado del taller: generarlos, verlos y
 * revocarlos. El token viene solo en la respuesta del alta; después nadie
 * lo puede volver a ver, ni el taller.
 */
final readonly class PortalLinkController
{
    public function __construct(private PortalLinkQueries $queries) {}

    public function quoteIndex(Request $request, string $quote): JsonResponse
    {
        $id = QuoteId::fromString($quote);

        [$page, $newestFirst] = self::listing($request);

        return self::list($this->queries->forQuote($id, $page, $newestFirst) ?? throw QuoteNotFound::withId($id), $request);
    }

    public function orderIndex(Request $request, string $workOrder): JsonResponse
    {
        $id = WorkOrderId::fromString($workOrder);

        [$page, $newestFirst] = self::listing($request);

        return self::list($this->queries->forOrder($id, $page, $newestFirst) ?? throw WorkOrderNotFound::withId($id), $request);
    }

    public function storeForQuote(PortalLinkRequest $request, string $quote, CreatePortalLink $create): JsonResponse
    {
        return $this->created($create->handle(PortalJob::quote(QuoteId::fromString($quote))));
    }

    public function storeForOrder(PortalLinkRequest $request, string $workOrder, CreatePortalLink $create): JsonResponse
    {
        return $this->created($create->handle(PortalJob::order(WorkOrderId::fromString($workOrder))));
    }

    public function show(Request $request, string $link): JsonResponse
    {
        ApiJson::includes($request, []);

        return ApiJson::data(PortalJson::link($this->view(PortalLinkId::fromString($link))));
    }

    public function destroy(string $link, RevokePortalLink $revoke): Response
    {
        $revoke->handle(PortalLinkId::fromString($link));

        return response()->noContent();
    }

    private function created(CreatedPortalLink $created): JsonResponse
    {
        return ApiJson::data([
            ...PortalJson::link($this->view($created->id)),
            // La única vez que sale el token: el taller lo manda al cliente. Va
            // después de `#`, que el navegador no le manda al servidor.
            'url' => route('portal').'#'.$created->token->value,
        ], 201, [
            'Location' => route('api.v1.portal-links.show', ['link' => $created->id->toString()]),
        ]);
    }

    private function view(PortalLinkId $id): PortalLinkView
    {
        return $this->queries->find($id) ?? throw PortalLinkNotFound::withId($id);
    }

    /** @return array{PageRequest, bool} la página pedida y si van del más nuevo al más viejo */
    private static function listing(Request $request): array
    {
        $list = ListQuery::fromRequest(
            $request,
            PortalLinkSortField::class,
            defaultSort: [new Sort(PortalLinkSortField::CreatedAt, descending: true)],
            searchable: false,
        );

        return [$list->page, $list->sorts[0]->descending ?? true];
    }

    /** @param  Page<PortalLinkView>  $page */
    private static function list(Page $page, Request $request): JsonResponse
    {
        return PaginatedResponse::make($page, $request, PortalJson::link(...));
    }
}
