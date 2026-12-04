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

/** @return list<string> la capa indicada de todos los módulos */
$layerOfEvery = fn (string $layer): array => array_map(
    fn (string $module): string => "Workshop\\{$module}\\{$layer}",
    $modules,
);

foreach ($modules as $module) {
    arch("{$module}: el dominio no depende del framework ni de otras capas")
        ->expect("Workshop\\{$module}\\Domain")
        ->not->toUse([
            'Illuminate',
            'Laravel',
            'App',
            ...$layerOfEvery('Application'),
            ...$layerOfEvery('Infrastructure'),
        ]);

    arch("{$module}: la aplicación no depende del framework ni de la infraestructura")
        ->expect("Workshop\\{$module}\\Application")
        ->not->toUse([
            'Illuminate',
            'Laravel',
            'App',
            ...$layerOfEvery('Infrastructure'),
        ]);

    arch("{$module}: los value objects y entidades del dominio son finales")
        ->expect("Workshop\\{$module}\\Domain")
        ->classes()
        ->toBeFinal()
        // Bases abstractas compartidas: las clases concretas sí son finales.
        ->ignoring([
            'Workshop\\Shared\\Domain\\DomainError',
            'Workshop\\Shared\\Domain\\NotFound',
            'Workshop\\Shared\\Domain\\InvalidState',
            'Workshop\\Shared\\Domain\\Identifier',
        ]);
}

// Shared es el núcleo compartido: su infraestructura (Problem Details,
// listados, middleware) existe para que la usen las demás infraestructuras.
foreach ($modules as $module) {
    foreach (array_diff($modules, [$module, 'Shared']) as $other) {
        arch("{$module} no usa la infraestructura de {$other}")
            ->expect("Workshop\\{$module}")
            ->not->toUse("Workshop\\{$other}\\Infrastructure");
    }
}
