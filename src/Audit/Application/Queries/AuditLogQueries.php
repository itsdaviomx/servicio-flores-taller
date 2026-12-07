<?php

declare(strict_types=1);

namespace Workshop\Audit\Application\Queries;

use Workshop\Shared\Application\Page;

/** Lectura de la bitácora: solo se consulta, nunca se cambia. */
interface AuditLogQueries
{
    /** @return Page<AuditLogView> */
    public function search(AuditLogSearch $search): Page;
}
