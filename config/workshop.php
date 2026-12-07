<?php

declare(strict_types=1);

/*
 * Configuración propia del taller.
 */
return [
    // Cómo se presenta el taller en el portal del cliente, y el teléfono
    // (10 dígitos) para llamar o escribir por WhatsApp. Sin teléfono, el
    // portal no muestra cómo contactar.
    'name' => env('WORKSHOP_NAME', env('APP_NAME', 'Taller')),

    // Nombre bajo el ícono de la app instalada (iPad, celular): caben unas
    // 12 letras. Sin él, el nombre completo.
    'short_name' => env('WORKSHOP_SHORT_NAME') ?: env('WORKSHOP_NAME', env('APP_NAME', 'Taller')),
    'phone' => env('WORKSHOP_PHONE'),

    // Zona horaria del taller: define "hoy" (fecha de una cotización, folio
    // del año). La aplicación y la base trabajan en UTC.
    'timezone' => env('WORKSHOP_TIMEZONE', 'America/Mexico_City'),

    // Tasa de IVA para desglosar base e IVA de los pagos (los precios ya la
    // incluyen). Decimal entre 0 y 1: la general es 0.16.
    'tax_rate' => env('TAX_RATE', '0.16'),
];
