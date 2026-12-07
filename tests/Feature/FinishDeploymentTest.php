<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/*
 * deploy:finish (docs/despliegue.md): el cron de cada minuto aplica el
 * release que subió el script por FTP.
 */

beforeEach(function () {
    $this->deployDir = sys_get_temp_dir().'/deploy-test-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->deployDir.'/migrations');
    config()->set('deploy.release_file', $this->deployDir.'/RELEASE');
    config()->set('deploy.state_path', $this->deployDir.'/state');
    app('migrator')->path($this->deployDir.'/migrations');

    // El script de subida deja la app en mantenimiento antes del código.
    app()->maintenanceMode()->activate(['status' => 503]);
});

afterEach(function () {
    app()->maintenanceMode()->deactivate();
    File::deleteDirectory($this->deployDir);
});

/** Sube el archivo RELEASE, como lo hace el script al final. */
function uploadRelease(string $release): void
{
    File::put(config()->string('deploy.release_file'), $release."\n");
}

/**
 * Una migración nueva del release. Anota cada vez que corre en `runs`; si
 * `$fails`, lanza un error después de anotar. Laravel guarda en memoria la
 * migración de cada archivo: una corregida va con otro nombre.
 */
function pendingMigration(string $dir, bool $fails = false, string $name = 'release_probe'): void
{
    $runs = var_export($dir.'/runs', true);
    $failure = $fails ? "throw new RuntimeException('columna duplicada');" : '';

    File::put($dir."/migrations/2099_01_01_000000_{$name}.php", <<<PHP
        <?php

        use Illuminate\\Database\\Migrations\\Migration;

        return new class extends Migration
        {
            public function up(): void
            {
                file_put_contents({$runs}, "corrió\\n", FILE_APPEND);
                {$failure}
            }
        };
        PHP);
}

function migrationRuns(string $dir): int
{
    return is_file($dir.'/runs') ? count(file($dir.'/runs')) : 0;
}

it('no hace nada si no hay un release subido', function () {
    $this->artisan('deploy:finish')->assertSuccessful();

    expect(app()->isDownForMaintenance())->toBeTrue()
        ->and(is_file($this->deployDir.'/state/applied'))->toBeFalse();
});

it('aplica un release nuevo: migra y saca la app de mantenimiento', function () {
    pendingMigration($this->deployDir);
    uploadRelease('20261207180000-abc1234');

    $this->artisan('deploy:finish')->assertSuccessful();

    expect(migrationRuns($this->deployDir))->toBe(1)
        ->and(app()->isDownForMaintenance())->toBeFalse()
        ->and(trim(File::get($this->deployDir.'/state/applied')))->toBe('20261207180000-abc1234');
    $this->getJson('/api/v1/customers')->assertUnauthorized();
});

it('no vuelve a aplicar un release ya aplicado', function () {
    uploadRelease('20261207180000-abc1234');
    $this->artisan('deploy:finish')->assertSuccessful();

    // Si alguien vuelve a poner el mantenimiento, el cron no lo quita.
    app()->maintenanceMode()->activate(['status' => 503]);
    pendingMigration($this->deployDir);
    $this->artisan('deploy:finish')->assertSuccessful();

    expect(app()->isDownForMaintenance())->toBeTrue()
        ->and(migrationRuns($this->deployDir))->toBe(0);
});

it('si falla una migración, sigue en mantenimiento, anota el motivo y no reintenta', function () {
    pendingMigration($this->deployDir, fails: true);
    uploadRelease('20261207180000-abc1234');

    $this->artisan('deploy:finish')->assertFailed();
    $this->artisan('deploy:finish')->assertFailed();

    $failed = File::get($this->deployDir.'/state/failed');
    expect(app()->isDownForMaintenance())->toBeTrue()
        ->and(migrationRuns($this->deployDir))->toBe(1)
        ->and($failed)->toStartWith("20261207180000-abc1234\n")
        ->and($failed)->toContain('columna duplicada')
        ->and(is_file($this->deployDir.'/state/applied'))->toBeFalse();
    // `/up` responde aunque esté en mantenimiento; la API, no.
    $this->getJson('/api/v1/customers')->assertServiceUnavailable();
});

it('con un release nuevo después de una falla, lo intenta otra vez', function () {
    pendingMigration($this->deployDir, fails: true);
    uploadRelease('20261207180000-abc1234');
    $this->artisan('deploy:finish')->assertFailed();

    // El release corregido trae la migración arreglada.
    File::delete($this->deployDir.'/migrations/2099_01_01_000000_release_probe.php');
    pendingMigration($this->deployDir, name: 'release_probe_fixed');
    uploadRelease('20261207190000-def5678');
    $this->artisan('deploy:finish')->assertSuccessful();

    expect(app()->isDownForMaintenance())->toBeFalse()
        ->and(is_file($this->deployDir.'/state/failed'))->toBeFalse()
        ->and(trim(File::get($this->deployDir.'/state/applied')))->toBe('20261207190000-def5678');
});
