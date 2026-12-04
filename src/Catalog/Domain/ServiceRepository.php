<?php

declare(strict_types=1);

namespace Workshop\Catalog\Domain;

/** Puerto de salida: persistencia del catálogo. */
interface ServiceRepository
{
    /** Servicio vigente, o null si no existe o fue dado de baja. */
    public function find(ServiceId $id): ?Service;

    public function exists(ServiceId $id): bool;

    /** Otro servicio vigente ya usa ese nombre, sin distinguir mayúsculas. */
    public function nameTaken(string $name, ?ServiceId $except = null): bool;

    /** Alta o actualización. */
    public function save(Service $service): void;

    /** Baja lógica: las cotizaciones que lo usaron no cambian. */
    public function delete(ServiceId $id): void;
}
