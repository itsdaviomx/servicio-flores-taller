<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Huella del build de Vite que está publicado (`public/build/manifest.json`).
 *
 * La app interna la recibe en su HTML y la API la repite en cada respuesta
 * (`X-App-Version`): si difieren, se subió una versión nueva y la app ofrece
 * recargar. En desarrollo (servidor de Vite) o sin build no hay versión.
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
}
