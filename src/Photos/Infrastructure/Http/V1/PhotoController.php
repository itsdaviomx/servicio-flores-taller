<?php

declare(strict_types=1);

namespace Workshop\Photos\Infrastructure\Http\V1;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Workshop\Photos\Application\AddPhoto;
use Workshop\Photos\Application\DeletePhoto;
use Workshop\Photos\Application\PatchPhoto;
use Workshop\Photos\Application\Queries\PhotoQueries;
use Workshop\Photos\Application\Queries\PhotoSortField;
use Workshop\Photos\Application\Queries\PhotoView;
use Workshop\Photos\Domain\PhotoId;
use Workshop\Photos\Domain\PhotoNotFound;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Application\Sort;
use Workshop\Shared\Infrastructure\Http\ApiJson;
use Workshop\Shared\Infrastructure\Http\InvalidQueryParameter;
use Workshop\Shared\Infrastructure\Http\ListQuery;
use Workshop\Shared\Infrastructure\Http\PaginatedResponse;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;

/**
 * Adaptador de entrada HTTP de fotos. Se suben a una orden o a una
 * cotización (`multipart/form-data` con Idempotency-Key) y el archivo se
 * pide aparte, solo con sesión.
 */
final readonly class PhotoController
{
    public function __construct(
        private PhotoQueries $queries,
        private Filesystem $disk,
    ) {}

    public function orderIndex(Request $request, string $workOrder): JsonResponse
    {
        $id = WorkOrderId::fromString($workOrder);
        [$page, $newestFirst] = self::listing($request);

        return self::list($this->queries->forOrder($id, $page, $newestFirst) ?? throw WorkOrderNotFound::withId($id), $request);
    }

    public function quoteIndex(Request $request, string $quote): JsonResponse
    {
        $id = QuoteId::fromString($quote);
        [$page, $newestFirst] = self::listing($request);

        return self::list($this->queries->forQuote($id, $page, $newestFirst) ?? throw QuoteNotFound::withId($id), $request);
    }

    public function storeForOrder(PhotoUploadRequest $request, string $workOrder, AddPhoto $add): JsonResponse
    {
        return $this->created($add->toOrder(WorkOrderId::fromString($workOrder), $request->toInput()));
    }

    public function storeForQuote(PhotoUploadRequest $request, string $quote, AddPhoto $add): JsonResponse
    {
        return $this->created($add->toQuote(QuoteId::fromString($quote), $request->toInput()));
    }

    public function show(Request $request, string $photo): JsonResponse
    {
        ApiJson::includes($request, []);

        return ApiJson::data(PhotosJson::photo($this->view(PhotoId::fromString($photo))));
    }

    /** El JPEG (`size=thumbnail` para la miniatura). */
    public function file(Request $request, string $photo): StreamedResponse
    {
        foreach (array_keys($request->query()) as $name) {
            if ($name !== 'size') {
                throw new InvalidQueryParameter((string) $name, sprintf('El parámetro "%s" no existe en este endpoint.', $name));
            }
        }

        $size = $request->query('size', 'full');
        $view = $this->view(PhotoId::fromString($photo));

        $path = match ($size) {
            'full' => $view->path,
            'thumbnail' => $view->thumbnailPath,
            default => throw new InvalidQueryParameter('size', 'Usa size=full o size=thumbnail.'),
        };

        if (! $this->disk->exists($path)) {
            throw PhotoNotFound::withId(PhotoId::fromString($photo));
        }

        $stream = $this->disk->readStream($path) ?? throw PhotoNotFound::withId(PhotoId::fromString($photo));

        return new StreamedResponse(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => (string) $this->disk->size($path),
            'Content-Disposition' => sprintf('inline; filename="%s%s.jpg"', $view->id, $size === 'thumbnail' ? '-thumb' : ''),
        ]);
    }

    public function patch(PhotoPatchRequest $request, string $photo, PatchPhoto $patch): JsonResponse
    {
        $id = PhotoId::fromString($photo);
        $patch->handle($id, $request->changes());

        return ApiJson::data(PhotosJson::photo($this->view($id)));
    }

    public function destroy(string $photo, DeletePhoto $delete): Response
    {
        $delete->handle(PhotoId::fromString($photo));

        return response()->noContent();
    }

    private function created(PhotoId $id): JsonResponse
    {
        return ApiJson::data(PhotosJson::photo($this->view($id)), 201, [
            'Location' => route('api.v1.photos.show', ['photo' => $id->toString()]),
        ]);
    }

    private function view(PhotoId $id): PhotoView
    {
        return $this->queries->find($id) ?? throw PhotoNotFound::withId($id);
    }

    /** @return array{PageRequest, bool} la página pedida y si van de la más nueva a la más vieja */
    private static function listing(Request $request): array
    {
        $list = ListQuery::fromRequest(
            $request,
            PhotoSortField::class,
            defaultSort: [new Sort(PhotoSortField::TakenAt)],
            searchable: false,
        );

        return [$list->page, $list->sorts[0]->descending ?? false];
    }

    /** @param  Page<PhotoView>  $page */
    private static function list(Page $page, Request $request): JsonResponse
    {
        return PaginatedResponse::make($page, $request, PhotosJson::photo(...));
    }
}
