<?php

declare(strict_types=1);

namespace Workshop\Catalog\Infrastructure\Http\V1;

use Workshop\Catalog\Application\Queries\ServiceView;
use Workshop\Shared\Infrastructure\Http\ApiJson;

/** Contrato JSON de salida del módulo (camelCase; dinero como texto). */
final class CatalogJson
{
    /** @return array<string, mixed> */
    public static function service(ServiceView $service): array
    {
        return [
            'id' => $service->id,
            'name' => $service->name,
            'category' => $service->category,
            'referencePrice' => $service->referencePrice,
            'sortOrder' => $service->sortOrder,
            'active' => $service->active,
            'createdAt' => ApiJson::dateTime($service->createdAt),
            'updatedAt' => ApiJson::dateTime($service->updatedAt),
        ];
    }
}
