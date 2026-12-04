<?php

declare(strict_types=1);

use Tests\TestCase;

/*
 * Feature: contrato HTTP y flujo completo con Laravel (base de datos incluida).
 * Unit y Arch: PHP puro, sin arrancar el framework.
 */
pest()->extend(TestCase::class)->in('Feature');
