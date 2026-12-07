<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Config;

/**
 * Manifest de la app interna, para instalarla en el iPad o el celular. Lo
 * genera Laravel para que el nombre salga de la configuración y no del repo.
 *
 * El navegador lo pide sin cookies: la ruta no abre sesión. Los íconos van en
 * /app-icons y no en /icons, que Apache (también en cPanel) reserva para los
 * suyos.
 */
final class WebManifestController
{
    public function __invoke(): JsonResponse
    {
        $icon = fn (string $file, int $size, string $purpose): array => [
            'src' => "/app-icons/{$file}",
            'sizes' => "{$size}x{$size}",
            'type' => 'image/png',
            'purpose' => $purpose,
        ];

        return new JsonResponse([
            'id' => '/',
            'name' => Config::string('workshop.name'),
            'short_name' => Config::string('workshop.short_name'),
            'description' => 'Cotizaciones, órdenes y pagos del taller.',
            'lang' => 'es-MX',
            'dir' => 'ltr',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#f8fafc',
            'theme_color' => '#ffffff',
            'icons' => [
                $icon('icon-192.png', 192, 'any'),
                $icon('icon-512.png', 512, 'any'),
                $icon('icon-maskable-512.png', 512, 'maskable'),
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
