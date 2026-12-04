<?php

declare(strict_types=1);

/*
 * Los errores de la API van por campo ({"errors": {"email": [...]}}), así
 * que los mensajes no repiten el nombre del campo.
 */
return [
    'array' => 'Debe ser una lista.',
    'boolean' => 'Debe ser verdadero o falso.',
    'email' => 'Debe ser un correo electrónico válido.',
    'integer' => 'Debe ser un número entero.',
    'list' => 'Debe ser una lista.',
    'max' => [
        'array' => 'Admite hasta :max elementos.',
        'numeric' => 'Debe ser como máximo :max.',
        'string' => 'Admite hasta :max caracteres.',
    ],
    'min' => [
        'array' => 'Necesita al menos :min elementos.',
        'numeric' => 'Debe ser al menos :min.',
        'string' => 'Necesita al menos :min caracteres.',
    ],
    'present' => 'Este campo debe enviarse.',
    'required' => 'Este campo es obligatorio.',
    'string' => 'Debe ser texto.',
    'uuid' => 'Debe ser un identificador UUID válido.',
];
