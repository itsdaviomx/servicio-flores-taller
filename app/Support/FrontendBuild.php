<?php

declare(strict_types=1);

namespace App\Support;

/**
 * El frontend que se entrega: el build publicado o el servidor de Vite.
 *
 * - `version()`: huella del build (`public/build/manifest.json`). La app
 *   interna la recibe en su HTML y la API la repite en cada respuesta
 *   (`X-App-Version`): si difieren, se subió una versión nueva y la app
 *   ofrece recargar. En desarrollo (servidor de Vite) o sin build no hay.
 * - `devServerOrigin()`: el origen del servidor de Vite mientras corre
 *   (`public/hot`), para que la CSP lo permita.
 */
final readonly class FrontendBuild
{
    public function __construct(
        private string $manifestPath,
        private string $hotFilePath,
    ) {}

    public function version(): ?string
    {
        if (is_file($this->hotFilePath) || ! is_file($this->manifestPath)) {
            return null;
        }

        $hash = hash_file('xxh3', $this->manifestPath);

        return $hash === false ? null : $hash;
    }

    /** `http://localhost:5173`, sin ruta; null sin servidor de Vite. */
    public function devServerOrigin(): ?string
    {
        if (! is_file($this->hotFilePath)) {
            return null;
        }

        $url = parse_url(trim((string) file_get_contents($this->hotFilePath)));

        if (! is_array($url) || ! isset($url['scheme'], $url['host'])) {
            return null;
        }

        return $url['scheme'].'://'.$url['host'].(isset($url['port']) ? ':'.$url['port'] : '');
    }
}
