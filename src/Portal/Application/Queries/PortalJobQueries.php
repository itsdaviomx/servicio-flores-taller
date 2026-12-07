<?php

declare(strict_types=1);

namespace Workshop\Portal\Application\Queries;

use Workshop\Portal\Domain\PortalJob;

/**
 * Lecturas del portal: planas sobre cotizaciones, órdenes, pagos y fotos,
 * con solo lo que el cliente puede ver.
 */
interface PortalJobQueries
{
    public function job(PortalJob $job): ?PortalJobView;

    /** La foto si es del trabajo y está marcada como visible; si no, null. */
    public function visiblePhoto(PortalJob $job, string $photoId): ?PortalPhotoFile;
}
