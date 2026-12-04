<?php

declare(strict_types=1);

namespace Workshop\Catalog\Domain;

/**
 * Servicio del catálogo ("Pintura de cofre", "Pulido general"). Un servicio
 * inactivo sigue existiendo, pero ya no se ofrece al cotizar.
 */
final class Service
{
    private function __construct(
        private readonly ServiceId $id,
        private ServiceDetails $details,
        private bool $active,
    ) {}

    /** Alta: un servicio nuevo queda disponible para cotizar. */
    public static function register(ServiceId $id, ServiceDetails $details): self
    {
        return new self($id, $details, true);
    }

    /** Reconstruye un servicio ya guardado (lo usa el repositorio). */
    public static function restore(ServiceId $id, ServiceDetails $details, bool $active): self
    {
        return new self($id, $details, $active);
    }

    public function changeDetails(ServiceDetails $details): void
    {
        $this->details = $details;
    }

    public function activate(): void
    {
        $this->active = true;
    }

    /** Deja de ofrecerse al cotizar; las cotizaciones que ya lo usan no cambian. */
    public function deactivate(): void
    {
        $this->active = false;
    }

    public function id(): ServiceId
    {
        return $this->id;
    }

    public function details(): ServiceDetails
    {
        return $this->details;
    }

    public function isActive(): bool
    {
        return $this->active;
    }
}
