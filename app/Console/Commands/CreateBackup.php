<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Backup\MysqlDump;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToRetrieveMetadata;
use Throwable;

/**
 * Respaldo nocturno de la base (docs/respaldos.md). Deja en
 * storage/app/backups `taller-AAAAMMDD-HHMMSS.sql.gz` y su manifiesto
 * `.json` (filas por tabla, fotos, sha256) y borra los más viejos. Las
 * fotos no se copian aquí: scripts/backup/pull.sh las baja directo.
 */
#[Signature('backup:create')]
#[Description('Vuelca la base a storage/app/backups y borra los respaldos viejos')]
final class CreateBackup extends Command
{
    public function handle(): int
    {
        $connection = DB::connection();

        if ($connection->getDriverName() !== 'mysql') {
            $this->components->error('El respaldo es de MySQL.');

            return self::FAILURE;
        }

        $directory = config()->string('backup.path');
        File::ensureDirectoryExists($directory);
        // Restos de un respaldo que se cortó.
        File::delete(File::glob($directory.'/*.tmp'));

        $name = 'taller-'.now('UTC')->format('Ymd-His');
        $dump = "{$directory}/{$name}.sql.gz";

        try {
            /** @var list<string> $structureOnly */
            $structureOnly = config()->array('backup.structure_only');
            $tables = (new MysqlDump($connection))->write($dump.'.tmp', $structureOnly);
            File::move($dump.'.tmp', $dump);
            // El manifiesto al final: pull.sh no baja uno sin su volcado.
            File::put($directory."/{$name}.json.tmp", (string) json_encode($this->manifest($name, $dump, $connection, $tables), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
            File::move($directory."/{$name}.json.tmp", $directory."/{$name}.json");
        } catch (Throwable $error) {
            File::delete([$dump.'.tmp', $dump, $directory."/{$name}.json.tmp"]);
            Log::error('El respaldo falló.', ['error' => $error->getMessage()]);
            $this->components->error('El respaldo falló: '.$error->getMessage());

            return self::FAILURE;
        }

        $removed = $this->prune($directory);
        $rows = array_sum(array_map(fn (?array $table): int => $table['rows'] ?? 0, $tables));
        $this->components->info(sprintf('Respaldo %s: %d tablas, %d filas.%s', $name, count($tables), $rows, $removed > 0 ? " Borrados {$removed} viejos." : ''));

        return self::SUCCESS;
    }

    /**
     * @param  array<string, array{rows: int, sha256: string}|null>  $tables
     * @return array<string, mixed>
     */
    private function manifest(string $name, string $dump, Connection $connection, array $tables): array
    {
        $version = $connection->scalar('select version()');
        $release = base_path('RELEASE');

        return [
            'name' => $name,
            'created_at' => now('UTC')->toIso8601ZuluString(),
            'release' => is_file($release) ? trim((string) file_get_contents($release)) : null,
            'dump' => basename($dump),
            'sha256' => hash_file('sha256', $dump),
            'mysql' => is_string($version) ? $version : null,
            // Filas y huella por tabla; null: solo la estructura (sesiones, caché).
            'tables' => $tables,
            'photos' => $this->photos(),
        ];
    }

    /** @return array{files: int, bytes: int} */
    private function photos(): array
    {
        $disk = Storage::disk('local');
        // Que exista aunque no haya fotos: pull.sh la baja siempre.
        $disk->makeDirectory('photos');
        $files = 0;
        $bytes = 0;

        foreach ($disk->allFiles('photos') as $path) {
            try {
                $bytes += $disk->size($path);
                $files++;
            } catch (UnableToRetrieveMetadata) {
                // Se borró mientras se contaba: no es motivo para perder el respaldo.
            }
        }

        return ['files' => $files, 'bytes' => $bytes];
    }

    /** Deja los `backup.keep` más nuevos. Los nombres ordenan por fecha. */
    private function prune(string $directory): int
    {
        $manifests = array_values(array_filter(File::glob($directory.'/taller-*.json'), is_string(...)));
        rsort($manifests);
        $old = array_slice($manifests, max(1, config()->integer('backup.keep')));

        foreach ($old as $manifest) {
            File::delete([$manifest, substr($manifest, 0, -strlen('.json')).'.sql.gz']);
        }

        return count($old);
    }
}
