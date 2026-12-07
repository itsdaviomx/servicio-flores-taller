<?php

declare(strict_types=1);

namespace Workshop\Shared\Application;

/**
 * Puerto: la bitácora. Deja constancia de un cambio que importa (dinero,
 * decisiones, bajas). El caso de uso lo llama dentro de la misma
 * transacción que el cambio: o quedan los dos, o ninguno. Quién lo hizo y
 * con qué petición lo pone el adaptador.
 */
interface AuditTrail
{
    public function record(AuditEntry $entry): void;
}
