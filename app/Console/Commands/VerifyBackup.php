<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Backup\MysqlDump;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prueba de restauración (docs/respaldos.md): compara la base actual,
 * recién restaurada, con el manifiesto del respaldo (filas y huella de
 * cada tabla) y revisa que cada foto registrada tenga sus dos archivos.
 */
#[Signature('backup:verify {manifest : El .json del respaldo} {--photos= : Carpeta que contiene photos/ (por omisión, storage/app/private)}')]
#[Description('Compara la base y las fotos con el manifiesto de un respaldo')]
final class VerifyBackup extends Command
{
    public function handle(): int
    {
        $manifest = $this->manifest((string) $this->argument('manifest'));
        $connection = DB::connection();

        if ($manifest === null || $connection->getDriverName() !== 'mysql') {
            $this->components->error('Necesita el .json de un respaldo y una base MySQL.');

            return self::FAILURE;
        }

        $actual = (new MysqlDump($connection))->fingerprint();
        $problems = [];

        foreach ($manifest as $table => $expected) {
            if (! isset($actual[$table])) {
                $problems[] = "Falta la tabla {$table}.";
            } elseif ($expected !== null && $actual[$table]['rows'] !== $expected['rows']) {
                $problems[] = "{$table}: {$actual[$table]['rows']} filas; el respaldo tiene {$expected['rows']}.";
            } elseif ($expected !== null && $actual[$table]['sha256'] !== $expected['sha256']) {
                $problems[] = "{$table}: las mismas filas, pero con otro contenido.";
            }
        }

        foreach (array_diff_key($actual, $manifest) as $table => $ignored) {
            $problems[] = "La tabla {$table} no está en el respaldo.";
        }

        [$photos, $missing] = $this->photoFiles();

        if ($missing !== []) {
            $problems[] = sprintf('Faltan %d archivos de fotos, por ejemplo: %s.', count($missing), implode(', ', array_slice($missing, 0, 3)));
        }

        foreach ($problems as $problem) {
            $this->components->error($problem);
        }

        if ($problems !== []) {
            return self::FAILURE;
        }

        $rows = array_sum(array_map(fn (?array $table): int => $table['rows'] ?? 0, $manifest));
        $this->components->info(sprintf('El respaldo coincide: %d tablas, %d filas y %d fotos con sus archivos.', count($manifest), $rows, $photos));

        return self::SUCCESS;
    }

    /** @return array<string, array{rows: int, sha256: string}|null>|null */
    private function manifest(string $path): ?array
    {
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        if (! is_array($data) || ! is_array($data['tables'] ?? null)) {
            return null;
        }

        $tables = [];

        foreach ($data['tables'] as $table => $expected) {
            if (! is_string($table)) {
                return null;
            }

            $tables[$table] = is_array($expected) && is_int($expected['rows'] ?? null) && is_string($expected['sha256'] ?? null)
                ? ['rows' => $expected['rows'], 'sha256' => $expected['sha256']]
                : null;
        }

        return $tables;
    }

    /** @return array{int, list<string>} fotos revisadas y archivos que faltan */
    private function photoFiles(): array
    {
        if (! Schema::hasTable('photos')) {
            return [0, []];
        }

        $option = $this->option('photos');
        $root = rtrim(is_string($option) && $option !== '' ? $option : storage_path('app/private'), '/');
        $photos = 0;
        $missing = [];

        foreach (DB::table('photos')->select(['path', 'thumbnail_path'])->orderBy('id')->cursor() as $photo) {
            $photos++;

            foreach ([$photo->path, $photo->thumbnail_path] as $file) {
                if (is_string($file) && ! is_file($root.'/'.$file)) {
                    $missing[] = $file;
                }
            }
        }

        return [$photos, $missing];
    }
}
