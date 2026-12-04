<?php

declare(strict_types=1);

/*
 * Reglas de la arquitectura hexagonal, comprobadas en cada corrida de pruebas.
 *
 *   Domain          PHP puro: entidades, value objects, reglas, puertos de salida.
 *   Application     Casos de uso. Solo conoce su dominio y los puertos.
 *   Infrastructure  Adaptadores: Eloquent, HTTP, almacenamiento. Aquí sí entra Laravel.
 *
 * Cada carpeta de src/ es un módulo (bounded context) con esas tres capas.
 */

$modules = array_map('basename', glob(dirname(__DIR__, 2).'/src/*', GLOB_ONLYDIR) ?: []);

arch('todo el código de src/ declara strict_types')
    ->expect('Workshop')
    ->toUseStrictTypes();

arch('no quedan funciones de depuración')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

foreach ($modules as $module) {
    arch("{$module}: el dominio no depende del framework ni de otras capas")
        ->expect("Workshop\\{$module}\\Domain")
        ->not->toUse([
            'Illuminate',
            'Laravel',
            'App',
            "Workshop\\{$module}\\Application",
            "Workshop\\{$module}\\Infrastructure",
        ]);

    arch("{$module}: la aplicación no depende del framework ni de la infraestructura")
        ->expect("Workshop\\{$module}\\Application")
        ->not->toUse([
            'Illuminate',
            'Laravel',
            'App',
            "Workshop\\{$module}\\Infrastructure",
        ]);

    arch("{$module}: los value objects y entidades del dominio son finales")
        ->expect("Workshop\\{$module}\\Domain")
        ->classes()
        ->toBeFinal()
        ->ignoring("Workshop\\{$module}\\Domain\\DomainError");
}

foreach ($modules as $module) {
    foreach (array_diff($modules, [$module]) as $other) {
        arch("{$module} no usa la infraestructura de {$other}")
            ->expect("Workshop\\{$module}")
            ->not->toUse("Workshop\\{$other}\\Infrastructure");
    }
}
