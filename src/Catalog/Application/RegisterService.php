<?php

declare(strict_types=1);

namespace Workshop\Catalog\Application;

use Workshop\Catalog\Domain\Service;
use Workshop\Catalog\Domain\ServiceId;
use Workshop\Catalog\Domain\ServiceRepository;
use Workshop\Shared\Application\IdGenerator;

/** Alta de un servicio con ID asignado por el servidor (POST). */
final readonly class RegisterService
{
    public function __construct(
        private ServiceRepository $services,
        private IdGenerator $ids,
    ) {}

    public function handle(ServiceInput $input): ServiceId
    {
        $details = $input->toDetails();
        ServiceNameGuard::ensureAvailable($this->services, $details->name);

        $service = Service::register(ServiceId::fromString($this->ids->next()), $details);

        if (! $input->active) {
            $service->deactivate();
        }

        $this->services->save($service);

        return $service->id();
    }
}
