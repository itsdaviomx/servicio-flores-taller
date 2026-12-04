<?php

declare(strict_types=1);

/*
 * Configuración propia del taller.
 */
return [
    // Zona horaria del taller: define "hoy" (fecha de una cotización, folio
    // del año). La aplicación y la base trabajan en UTC.
    'timezone' => env('WORKSHOP_TIMEZONE', 'America/Mexico_City'),
];
