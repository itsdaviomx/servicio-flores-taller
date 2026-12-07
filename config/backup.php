<?php

declare(strict_types=1);

/*
 * Respaldos (docs/respaldos.md). El hosting no trae respaldos automáticos:
 * `backup:create` vuelca MySQL cada noche aquí y scripts/backup/pull.sh baja
 * los volcados y las fotos a otro equipo.
 */
return [
    // Fuera de public/. pull.sh los baja desde aquí.
    'path' => storage_path('app/backups'),

    // Volcados que se quedan en el hosting; los más viejos se borran.
    'keep' => (int) env('BACKUP_KEEP', 14),

    // Tablas de las que solo se guarda la estructura: se rehacen solas.
    'structure_only' => ['sessions', 'cache', 'cache_locks'],
];
