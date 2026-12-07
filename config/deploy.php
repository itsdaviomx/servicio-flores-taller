<?php

declare(strict_types=1);

/*
 * Despliegue por FTP, sin SSH (docs/despliegue.md). El script de subida deja
 * la app en mantenimiento, sube el código y al final el archivo RELEASE;
 * `deploy:finish`, que corre un cron cada minuto, ve el RELEASE nuevo, migra
 * y saca la app de mantenimiento.
 */
return [
    // Lo escribe scripts/deploy/build.sh: fecha y commit del release.
    'release_file' => base_path('RELEASE'),

    // Qué release ya se aplicó y cuál falló. Fuera de public/.
    'state_path' => storage_path('app/deploy'),
];
