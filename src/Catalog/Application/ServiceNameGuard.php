<?php

declare(strict_types=1);

namespace Workshop\Catalog\Application;

use Workshop\Catalog\Domain\ServiceId;
use Workshop\Catalog\Domain\ServiceRepository;
use Workshop\Shared\Application\InvalidInput;

/** Dos servicios con el mismo nombre se confundirían al cotizar. */
final class ServiceNameGuard
{
    public static function ensureAvailable(ServiceRepository $services, string $name, ?ServiceId $except = null): void
    {
        if ($services->nameTaken($name, $except)) {
            throw InvalidInput::forField('name', 'Ya existe un servicio con ese nombre.');
        }
    }
}
