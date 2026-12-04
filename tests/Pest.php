<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Workshop\Shared\Application\InvalidInput;

/*
 * Feature: contrato HTTP y flujo completo con Laravel (base de datos incluida).
 * Unit y Arch: PHP puro, sin arrancar el framework.
 */
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/**
 * Ejecuta la acción y devuelve sus errores de validación (campo => mensajes).
 *
 * @return array<string, list<string>>
 */
function validationErrors(Closure $action): array
{
    try {
        $action();
    } catch (InvalidInput $error) {
        return $error->errors();
    }

    throw new LogicException('Se esperaba InvalidInput.');
}

/**
 * PATCH con JSON Merge Patch (RFC 7396), el único tipo que acepta la API
 * para actualizaciones parciales.
 *
 * @param  array<string, mixed>  $changes
 */
function mergePatch(string $uri, array $changes): TestResponse
{
    return test()->json('PATCH', $uri, $changes, ['CONTENT_TYPE' => 'application/merge-patch+json']);
}
