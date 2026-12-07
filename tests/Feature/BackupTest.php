<?php

declare(strict_types=1);

use App\Support\Backup\MysqlDump;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\FilesystemAdapter as FlysystemAdapter;
use League\Flysystem\FilesystemOperator;
use Workshop\Catalog\Infrastructure\Persistence\ServiceRecord;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;

/*
 * Respaldos (docs/respaldos.md): backup:create vuelca MySQL con un
 * manifiesto y backup:verify compara una base restaurada contra él. Son
 * de MySQL: en SQLite se omiten (CI corre contra MySQL 8.0).
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('El respaldo vuelca MySQL.');
    }

    $this->backups = sys_get_temp_dir().'/backup-test-'.bin2hex(random_bytes(6));
    config()->set('backup.path', $this->backups);
    Storage::fake('local');
});

afterEach(function () {
    if (isset($this->backups)) {
        File::deleteDirectory($this->backups);
    }
});

/** @return array<string, mixed> el manifiesto más nuevo */
function latestManifest(string $directory): array
{
    $manifests = File::glob($directory.'/taller-*.json');
    rsort($manifests);

    return json_decode(File::get($manifests[0]), true);
}

/** Una foto registrada con sus dos archivos en el disco local. */
function photoWithFiles(): string
{
    $id = (string) Str::uuid7();
    $vehicle = VehicleRecord::factory()->create();
    $path = "photos/{$vehicle->id}/{$id}.jpg";
    $thumbnail = "photos/{$vehicle->id}/{$id}-thumb.jpg";
    Storage::disk('local')->put($path, 'foto');
    Storage::disk('local')->put($thumbnail, 'mini');

    DB::table('photos')->insert([
        'id' => $id,
        'vehicle_id' => $vehicle->id,
        'kind' => 'intake',
        'path' => $path,
        'thumbnail_path' => $thumbnail,
        'width' => 2048,
        'height' => 1536,
        'bytes' => 4,
        'visible_to_customer' => false,
        'taken_at' => '2026-12-07 18:30:00',
        'created_at' => '2026-12-07 18:30:00',
        'updated_at' => '2026-12-07 18:30:00',
    ]);

    return $thumbnail;
}

it('vuelca la base con su manifiesto: filas y huella por tabla, fotos y sha256', function () {
    CustomerRecord::factory()->count(3)->create();
    CustomerRecord::factory()->create(['name' => "Ana O'Neil \\ 😀\nsegunda línea"]);
    DB::table('sessions')->insert(['id' => 'sesion-de-prueba', 'payload' => 'secreto-de-sesion', 'last_activity' => time()]);
    photoWithFiles();

    $this->artisan('backup:create')->assertSuccessful();

    $manifest = latestManifest($this->backups);
    $sql = gzdecode(File::get($this->backups.'/'.$manifest['dump']));

    // 4 y el dueño del vehículo de la foto.
    expect($manifest['tables']['customers']['rows'])->toBe(5)
        ->and($manifest['tables']['photos']['rows'])->toBe(1)
        ->and($manifest['tables']['sessions'])->toBeNull()
        ->and($manifest['photos'])->toBe(['files' => 2, 'bytes' => 8])
        ->and($manifest['sha256'])->toBe(hash_file('sha256', $this->backups.'/'.$manifest['dump']))
        ->and(File::glob($this->backups.'/*.tmp'))->toBe([])
        ->and($sql)->toContain("SET time_zone = '+00:00';")
        ->and($sql)->toContain('CREATE TABLE `customers`')
        ->and($sql)->toContain('INSERT INTO `customers`')
        ->and($sql)->toContain('CREATE TABLE `sessions`')
        ->and($sql)->not->toContain('secreto-de-sesion');

    foreach ($manifest['tables'] as $table => $expected) {
        if ($expected !== null) {
            expect($expected['rows'])->toBe(DB::table($table)->count(), $table);
        }
    }
});

it('escribe literales que MySQL lee de vuelta igual', function () {
    $pdo = DB::connection()->getPdo();
    $strings = ["O'Neil", 'C:\\ruta\\', "línea\nnueva\ttab", '😀 ñ', '', '0', "\x1a\0fin"];

    foreach ($strings as $value) {
        $back = DB::selectOne('select '.MysqlDump::literal($value, false, $pdo).' as v')->v;
        expect($back)->toBe($value);
    }

    $binary = "\x00\xff'\\\x80";
    expect(DB::selectOne('select '.MysqlDump::literal($binary, true, $pdo).' as v')->v)->toBe($binary)
        ->and(MysqlDump::literal(null, false, $pdo))->toBe('NULL')
        ->and(MysqlDump::literal(42, false, $pdo))->toBe('42')
        ->and((float) DB::selectOne('select '.MysqlDump::literal(0.1, false, $pdo).' as v')->v)->toBe(0.1)
        ->and((float) DB::selectOne('select '.MysqlDump::literal(1.0E-10, false, $pdo).' as v')->v)->toBe(1.0E-10);
});

it('se queda con los respaldos más nuevos y borra restos de uno cortado', function () {
    File::ensureDirectoryExists($this->backups);

    foreach (range(1, 15) as $i) {
        $name = sprintf('taller-20260101-%06d', $i);
        File::put("{$this->backups}/{$name}.sql.gz", 'viejo');
        File::put("{$this->backups}/{$name}.json", '{}');
    }

    File::put("{$this->backups}/taller-20261201-000000.sql.gz.tmp", 'cortado');

    $this->artisan('backup:create')->assertSuccessful();

    $manifests = File::glob($this->backups.'/taller-*.json');
    expect($manifests)->toHaveCount(14)
        ->and(File::exists("{$this->backups}/taller-20260101-000001.json"))->toBeFalse()
        ->and(File::exists("{$this->backups}/taller-20260101-000001.sql.gz"))->toBeFalse()
        ->and(File::exists("{$this->backups}/taller-20260101-000002.json"))->toBeFalse()
        ->and(File::exists("{$this->backups}/taller-20260101-000003.json"))->toBeTrue()
        ->and(File::glob($this->backups.'/*.tmp'))->toBe([]);
});

it('no pierde el respaldo si una foto se borra mientras se cuentan', function () {
    $thumbnail = photoWithFiles();
    $disk = Storage::disk('local');

    // La app borra la miniatura justo cuando el respaldo va a medirla.
    Storage::set('local', new class($disk->getDriver(), $disk->getAdapter(), $disk->getConfig(), $thumbnail) extends FilesystemAdapter
    {
        public function __construct(FilesystemOperator $driver, FlysystemAdapter $adapter, array $config, private readonly string $vanishing)
        {
            parent::__construct($driver, $adapter, $config);
        }

        public function size($path)
        {
            if ($path === $this->vanishing) {
                $this->delete($path);
            }

            return parent::size($path);
        }
    });

    $this->artisan('backup:create')->assertSuccessful();

    expect(latestManifest($this->backups)['photos'])->toBe(['files' => 1, 'bytes' => 4]);
});

it('verify: la base coincide con su respaldo', function () {
    CustomerRecord::factory()->count(2)->create();
    photoWithFiles();
    $this->artisan('backup:create')->assertSuccessful();
    $manifest = File::glob($this->backups.'/taller-*.json')[0];

    $this->artisan('backup:verify', ['manifest' => $manifest, '--photos' => Storage::disk('local')->path('')])
        ->expectsOutputToContain('El respaldo coincide')
        ->assertSuccessful();
});

it('verify: avisa si cambió una fila, faltan filas o falta un archivo de foto', function () {
    $customers = CustomerRecord::factory()->count(2)->create();
    $thumbnail = photoWithFiles();
    $this->artisan('backup:create')->assertSuccessful();
    $manifest = File::glob($this->backups.'/taller-*.json')[0];

    DB::table('customers')->where('id', $customers[0]->id)->update(['name' => 'Otro nombre']);
    ServiceRecord::factory()->create();
    Storage::disk('local')->delete($thumbnail);

    $this->artisan('backup:verify', ['manifest' => $manifest, '--photos' => Storage::disk('local')->path('')])
        ->expectsOutputToContain('customers: las mismas filas, pero con otro contenido.')
        ->expectsOutputToContain('services: 1 filas; el respaldo tiene 0.')
        ->expectsOutputToContain('Faltan 1 archivos de fotos')
        ->assertFailed();
});
