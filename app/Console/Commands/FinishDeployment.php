<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * Termina un despliegue subido por FTP: el hosting no tiene SSH, así que
 * un cron lo corre cada minuto. Si el RELEASE subido es nuevo, revisa que
 * PHP tenga lo necesario, migra y saca la app de mantenimiento. Si algo
 * falla, la deja en mantenimiento, anota el motivo en `failed` y no lo
 * reintenta hasta que llegue otro release.
 */
#[Signature('deploy:finish')]
#[Description('Aplica el release subido por FTP: migraciones y fin del mantenimiento')]
final class FinishDeployment extends Command
{
    /** Lo que la app necesita del PHP del hosting (fotos con GD, MySQL, respaldos en gzip). */
    private const REQUIRED_EXTENSIONS = ['pdo_mysql', 'mbstring', 'fileinfo', 'gd', 'zlib'];

    public function handle(): int
    {
        $release = $this->readLine(config()->string('deploy.release_file'));

        if ($release === null) {
            return self::SUCCESS;
        }

        $state = config()->string('deploy.state_path');
        File::ensureDirectoryExists($state);

        // Si el cron de un minuto alcanza al anterior, este no hace nada.
        $lock = fopen($state.'/lock', 'c');

        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            return self::SUCCESS;
        }

        try {
            if ($this->readLine($state.'/applied') === $release) {
                return self::SUCCESS;
            }

            if ($this->readLine($state.'/failed') === $release) {
                return self::FAILURE;
            }

            return $this->apply($release, $state);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function apply(string $release, string $state): int
    {
        $missing = $this->missingRequirements();

        if ($missing !== []) {
            return $this->abort($release, $state, 'A PHP le falta: '.implode(', ', $missing).'.');
        }

        if (! function_exists('exif_read_data')) {
            Log::warning('PHP sin la extensión exif: las fotos tomadas de lado no se enderezan.');
        }

        $output = new BufferedOutput;

        try {
            $migrated = Artisan::call('migrate', ['--force' => true], $output);
        } catch (Throwable $error) {
            return $this->abort($release, $state, 'Falló una migración: '.$error->getMessage(), $output->fetch());
        }

        if ($migrated !== self::SUCCESS) {
            return $this->abort($release, $state, 'Las migraciones no terminaron.', $output->fetch());
        }

        $this->output->write($output->fetch());

        if ($this->call('up') !== self::SUCCESS) {
            return $this->abort($release, $state, 'No se pudo quitar el modo de mantenimiento.');
        }

        File::put($state.'/applied', $release."\n");
        File::delete($state.'/failed');
        Log::info('Despliegue aplicado.', ['release' => $release]);
        $this->components->info("Release {$release} aplicado.");

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function missingRequirements(): array
    {
        $missing = array_values(array_filter(
            self::REQUIRED_EXTENSIONS,
            fn (string $extension): bool => ! extension_loaded($extension),
        ));

        if (extension_loaded('gd') && ! function_exists('imagecreatefromwebp')) {
            $missing[] = 'soporte de WebP en gd';
        }

        return $missing;
    }

    /**
     * Deja la app en mantenimiento (no la toca) y anota el motivo: la
     * primera línea es el release, para no reintentarlo cada minuto.
     */
    private function abort(string $release, string $state, string $reason, string $detail = ''): int
    {
        File::put($state.'/failed', implode("\n", array_filter([$release, $reason, trim($detail)]))."\n");
        Log::error('El despliegue no se aplicó.', ['release' => $release, 'reason' => $reason]);
        $this->components->error($reason);

        return self::FAILURE;
    }

    private function readLine(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        $line = trim(strtok((string) file_get_contents($path), "\n") ?: '');

        return $line === '' ? null : $line;
    }
}
