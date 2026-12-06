<?php

declare(strict_types=1);

namespace Workshop\Photos\Infrastructure\Http\V1;

use Workshop\Photos\Application\Queries\PhotoView;
use Workshop\Shared\Infrastructure\Http\ApiJson;

/** Contrato JSON de salida del módulo (camelCase). El archivo se pide aparte. */
final class PhotosJson
{
    /** @return array<string, mixed> */
    public static function photo(PhotoView $photo): array
    {
        return [
            'id' => $photo->id,
            'vehicleId' => $photo->vehicleId,
            'workOrderId' => $photo->workOrderId,
            'quoteId' => $photo->quoteId,
            'kind' => $photo->kind,
            'width' => $photo->width,
            'height' => $photo->height,
            'bytes' => $photo->bytes,
            'visibleToCustomer' => $photo->visibleToCustomer,
            'takenAt' => ApiJson::dateTime($photo->takenAt),
            'createdAt' => ApiJson::dateTime($photo->createdAt),
        ];
    }
}
