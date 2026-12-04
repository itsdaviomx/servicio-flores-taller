<?php

declare(strict_types=1);

namespace Workshop\Catalog\Application;

use Workshop\Catalog\Domain\ServiceId;
use Workshop\Catalog\Domain\ServiceNotFound;
use Workshop\Catalog\Domain\ServiceRepository;

/**
 * Actualización parcial (PATCH, JSON Merge Patch). El resultado se valida
 * completo, con las mismas reglas que un alta.
 */
final readonly class PatchService
{
    public function __construct(private ServiceRepository $services) {}

    /** @param  array<string, mixed>  $changes */
    public function handle(ServiceId $id, array $changes): void
    {
        $service = $this->services->find($id) ?? throw ServiceNotFound::withId($id);

        $input = ServiceInput::fromService($service)->withChanges($changes);
        $details = $input->toDetails();
        ServiceNameGuard::ensureAvailable($this->services, $details->name, except: $id);

        $service->changeDetails($details);
        if ($input->active) {
            $service->activate();
        } else {
            $service->deactivate();
        }

        $this->services->save($service);
    }
}
