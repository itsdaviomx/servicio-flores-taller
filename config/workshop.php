<?php

declare(strict_types=1);

/*
 * Configuración propia del taller.
 */
return [
    // Zona horaria del taller: define "hoy" (fecha de una cotización, folio
    // del año). La aplicación y la base trabajan en UTC.
    'timezone' => env('WORKSHOP_TIMEZONE', 'America/Mexico_City'),

    // Tasa de IVA para desglosar base e IVA de los pagos (los precios ya la
    // incluyen). Decimal entre 0 y 1: la general es 0.16.
    'tax_rate' => env('TAX_RATE', '0.16'),
];
