<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Ids;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;

beforeEach(function () {
    Storage::fake('local');
    $this->actingAs(User::factory()->create());
    // 10:30 en el taller (UTC−6).
    $this->travelTo('2026-12-05 16:30:00');

    CustomerRecord::factory()->create(['id' => Ids::JUAN, 'name' => 'Juan Pérez']);
    VehicleRecord::factory()->create([
        'id' => Ids::VERSA, 'customer_id' => Ids::JUAN, 'make' => 'Nissan', 'model' => 'Versa', 'year' => 2019, 'plate' => 'TNM1234',
    ]);

    $this->order = test()->postJson('/api/v1/work-orders', ['vehicleId' => Ids::VERSA], [
        'Idempotency-Key' => photoKey(900),
    ])->assertCreated()->json('data.id');

    test()->putJson('/api/v1/quotes/'.Ids::QUOTE, [
        'vehicleId' => Ids::VERSA,
        'items' => [['description' => 'Reparación de cofre', 'unitPrice' => '3500']],
    ])->assertCreated();
});

function photoKey(int $n = 1): string
{
    return sprintf('0193a6f6-0000-7000-8000-%012d', $n);
}

/** @param  array<string, mixed>  $fields */
function uploadPhoto(string $uri, array $fields = [], int $key = 1, ?UploadedFile $file = null): TestResponse
{
    return test()->post($uri, [
        'file' => $file ?? UploadedFile::fake()->image('cofre.jpg', 3000, 2000),
        ...$fields,
    ], [
        'Accept' => 'application/json',
        'Content-Type' => 'multipart/form-data',
        'Idempotency-Key' => photoKey($key),
    ]);
}

/** @param  array<string, mixed>  $fields */
function uploadToOrder(string $order, array $fields = ['kind' => 'intake'], int $key = 1, ?UploadedFile $file = null): TestResponse
{
    return uploadPhoto("/api/v1/work-orders/{$order}/photos", $fields, $key, $file);
}

/** @param  array<string, mixed>  $changes */
function patchPhotoVia(string $id, array $changes): TestResponse
{
    return test()->json('PATCH', "/api/v1/photos/{$id}", $changes, ['CONTENT_TYPE' => 'application/merge-patch+json']);
}

describe('POST /work-orders/{id}/photos', function () {
    it('reduce la foto, guarda una miniatura fuera de public/ y responde sus datos', function () {
        $response = uploadToOrder($this->order, ['kind' => 'intake', 'takenAt' => '2026-12-05T10:05:00-06:00'])
            ->assertCreated();

        $id = $response->json('data.id');
        $response->assertHeader('Location', "http://localhost/api/v1/photos/{$id}")
            ->assertExactJson(['data' => [
                'id' => $id,
                'vehicleId' => Ids::VERSA,
                'workOrderId' => $this->order,
                'quoteId' => null,
                'kind' => 'intake',
                'width' => 2048,
                'height' => 1365,
                'bytes' => $response->json('data.bytes'),
                'visibleToCustomer' => false,
                'takenAt' => '2026-12-05T16:05:00+00:00',
                'createdAt' => '2026-12-05T16:30:00+00:00',
            ]]);

        $folder = 'photos/'.Ids::VERSA;
        Storage::disk('local')->assertExists(["{$folder}/{$id}.jpg", "{$folder}/{$id}-thumb.jpg"]);
        expect(Storage::disk('local')->size("{$folder}/{$id}.jpg"))->toBe($response->json('data.bytes'))
            ->and(getimagesizefromstring(Storage::disk('local')->get("{$folder}/{$id}-thumb.jpg") ?? '')[0])->toBe(480);
    });

    it('marca la foto visible para el cliente y, sin fecha, la toma como de ahora', function () {
        uploadToOrder($this->order, ['kind' => 'delivery', 'visibleToCustomer' => 'true'])
            ->assertCreated()
            ->assertJsonPath('data.kind', 'delivery')
            ->assertJsonPath('data.visibleToCustomer', true)
            ->assertJsonPath('data.takenAt', '2026-12-05T16:30:00+00:00');
    });

    it('acepta la fecha del navegador con milisegundos y Z', function () {
        uploadToOrder($this->order, ['kind' => 'progress', 'takenAt' => '2026-12-05T15:00:00.000Z'])
            ->assertCreated()
            ->assertJsonPath('data.takenAt', '2026-12-05T15:00:00+00:00');
    });

    it('valida tipo de foto, fecha, archivo y campos', function () {
        uploadToOrder($this->order, ['kind' => 'quote', 'takenAt' => '2026-12-06T10:00:00-06:00', 'visibleToCustomer' => 'sí', 'notes' => 'x'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonPath('errors.visibleToCustomer.0', 'Debe ser true o false.')
            ->assertJsonPath('errors.notes.0', 'Este campo no existe en este endpoint.');

        uploadToOrder($this->order, ['kind' => 'quote', 'takenAt' => '2026-12-06T10:00:00-06:00'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.kind.0', 'En una orden usa intake (recepción), progress (avance) o delivery (entrega).')
            ->assertJsonPath('errors.takenAt.0', 'No puede ser en el futuro.');

        uploadToOrder($this->order, [], file: UploadedFile::fake()->create('notas.pdf', 10, 'application/pdf'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.kind.0', 'Falta el tipo de foto.')
            ->assertJsonPath('errors.file.0', 'No es una imagen o está dañada. Usa una foto JPG, PNG o WebP.');

        uploadToOrder($this->order, file: UploadedFile::fake()->image('grande.jpg')->size(6000))
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'La foto pesa más de 5 MB.');

        uploadToOrder($this->order, file: UploadedFile::fake()->image('vieja.gif'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'Usa una foto JPG, PNG o WebP.');

        test()->post("/api/v1/work-orders/{$this->order}/photos", ['kind' => 'intake'], [
            'Accept' => 'application/json',
            'Content-Type' => 'multipart/form-data',
            'Idempotency-Key' => photoKey(50),
        ])->assertUnprocessable()->assertJsonPath('errors.file.0', 'Falta la foto.');

        expect(Storage::disk('local')->allFiles())->toBe([]);
        $this->assertDatabaseCount('photos', 0);
    });

    it('exige multipart, Idempotency-Key y una orden que exista', function () {
        $this->postJson("/api/v1/work-orders/{$this->order}/photos", ['kind' => 'intake'], ['Idempotency-Key' => photoKey()])
            ->assertStatus(415)
            ->assertHeader('Accept', 'multipart/form-data');

        test()->post("/api/v1/work-orders/{$this->order}/photos", [
            'file' => UploadedFile::fake()->image('cofre.jpg'),
            'kind' => 'intake',
        ], ['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data'])
            ->assertBadRequest()
            ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');

        uploadToOrder(Ids::MISSING)->assertNotFound()->assertJsonPath('code', 'WORK_ORDER_NOT_FOUND');
    });

    it('repetida con la misma clave no sube otra; con otra foto y la misma clave, se rechaza', function () {
        $file = UploadedFile::fake()->image('cofre.jpg', 800, 600);
        $first = uploadToOrder($this->order, key: 7, file: $file)->assertCreated();

        uploadToOrder($this->order, key: 7, file: $file)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.id', $first->json('data.id'));

        uploadToOrder($this->order, key: 7, file: UploadedFile::fake()->image('otra.jpg', 640, 480))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REUSED');

        $this->assertDatabaseCount('photos', 1);
    });

    it('una orden entregada sigue recibiendo fotos', function () {
        test()->postJson("/api/v1/work-orders/{$this->order}/status-changes", ['status' => 'delivered'], ['If-Match' => '"v1"'])->assertOk();

        uploadToOrder($this->order, ['kind' => 'delivery'])->assertCreated();
    });
});

describe('POST /quotes/{id}/photos', function () {
    it('son de tipo quote aunque no se diga, y no aceptan otro', function () {
        uploadPhoto('/api/v1/quotes/'.Ids::QUOTE.'/photos')
            ->assertCreated()
            ->assertJsonPath('data.kind', 'quote')
            ->assertJsonPath('data.quoteId', Ids::QUOTE)
            ->assertJsonPath('data.workOrderId', null);

        uploadPhoto('/api/v1/quotes/'.Ids::QUOTE.'/photos', ['kind' => 'intake'], key: 2)
            ->assertUnprocessable()
            ->assertJsonPath('errors.kind.0', 'Las fotos de una cotización son de tipo quote.');

        uploadPhoto('/api/v1/quotes/'.Ids::OTHER_QUOTE.'/photos', key: 3)->assertNotFound()->assertJsonPath('code', 'QUOTE_NOT_FOUND');
    });
});

describe('listas, archivo, cambios y baja', function () {
    beforeEach(function () {
        $this->intake = uploadToOrder($this->order, ['kind' => 'intake', 'takenAt' => '2026-12-05T09:00:00-06:00'], key: 1)->json('data.id');
        $this->progress = uploadToOrder($this->order, ['kind' => 'progress', 'takenAt' => '2026-12-05T08:00:00-06:00'], key: 2)->json('data.id');
        $this->quotePhoto = uploadPhoto('/api/v1/quotes/'.Ids::QUOTE.'/photos', key: 3)->json('data.id');
    });

    it('lista las fotos de la orden y de la cotización por fecha en que se tomaron', function () {
        $ids = fn (string $uri): array => array_column($this->getJson($uri)->assertOk()->json('data'), 'id');

        expect($ids("/api/v1/work-orders/{$this->order}/photos"))->toBe([$this->progress, $this->intake])
            ->and($ids("/api/v1/work-orders/{$this->order}/photos?sort=-takenAt"))->toBe([$this->intake, $this->progress])
            ->and($ids('/api/v1/quotes/'.Ids::QUOTE.'/photos'))->toBe([$this->quotePhoto]);

        $this->getJson("/api/v1/work-orders/{$this->order}/photos?perPage=1")->assertJsonPath('meta.lastPage', 2);
        $this->getJson("/api/v1/work-orders/{$this->order}/photos?filter[kind]=intake")->assertBadRequest();
        $this->getJson('/api/v1/work-orders/'.Ids::MISSING.'/photos')->assertNotFound();
        $this->getJson('/api/v1/quotes/'.Ids::OTHER_QUOTE.'/photos')->assertNotFound();
    });

    it('entrega el JPEG o su miniatura, sin guardarlo en caché', function () {
        $full = $this->get("/api/v1/photos/{$this->intake}/file")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Cache-Control', 'no-store, private');
        $thumbnail = $this->get("/api/v1/photos/{$this->intake}/file?size=thumbnail")->assertOk();

        expect(getimagesizefromstring($full->streamedContent())[0] ?? null)->toBe(2048)
            ->and(getimagesizefromstring($thumbnail->streamedContent())[0] ?? null)->toBe(480);

        $this->getJson("/api/v1/photos/{$this->intake}/file?size=big")->assertBadRequest()->assertJsonPath('code', 'INVALID_PARAMETER');
        $this->getJson("/api/v1/photos/{$this->intake}/file?download=1")->assertBadRequest();
        $this->getJson('/api/v1/photos/'.Ids::MISSING.'/file')->assertNotFound()->assertJsonPath('code', 'PHOTO_NOT_FOUND');
    });

    it('PATCH cambia el tipo y si el cliente la ve', function () {
        patchPhotoVia($this->intake, ['kind' => 'progress', 'visibleToCustomer' => true])
            ->assertOk()
            ->assertJsonPath('data.kind', 'progress')
            ->assertJsonPath('data.visibleToCustomer', true);

        patchPhotoVia($this->intake, ['visibleToCustomer' => false])->assertOk()->assertJsonPath('data.kind', 'progress');

        patchPhotoVia($this->intake, ['kind' => null, 'visibleToCustomer' => 'sí'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.visibleToCustomer.0', 'Debe ser true o false.');

        patchPhotoVia($this->intake, ['kind' => null])->assertUnprocessable()->assertJsonPath('errors.kind.0', 'Falta el tipo de foto.');
        patchPhotoVia($this->quotePhoto, ['kind' => 'delivery'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.kind.0', 'Las fotos de una cotización son de tipo quote.');
        patchPhotoVia(Ids::MISSING, ['kind' => 'intake'])->assertNotFound();
    });

    it('DELETE la borra con sus archivos; una segunda vez, 404', function () {
        $this->deleteJson("/api/v1/photos/{$this->intake}")->assertNoContent();

        Storage::disk('local')->assertMissing([
            'photos/'.Ids::VERSA."/{$this->intake}.jpg",
            'photos/'.Ids::VERSA."/{$this->intake}-thumb.jpg",
        ]);
        Storage::disk('local')->assertExists('photos/'.Ids::VERSA."/{$this->progress}.jpg");

        $this->deleteJson("/api/v1/photos/{$this->intake}")->assertNotFound();
        $this->getJson("/api/v1/photos/{$this->intake}")->assertNotFound();
    });
});
