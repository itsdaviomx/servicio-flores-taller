<?php

declare(strict_types=1);

use Workshop\Photos\Infrastructure\GdPhotoProcessor;
use Workshop\Shared\Domain\InvalidValue;

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/photo*') ?: [] as $path) {
        @unlink($path);
    }
});

/**
 * Imagen de prueba: mitad izquierda roja y derecha azul, para saber hacia
 * dónde quedó girada.
 */
function halvesImage(int $width, int $height): GdImage
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height - 1, (int) imagecolorallocate($image, 255, 0, 0));
    imagefilledrectangle($image, intdiv($width, 2), 0, $width - 1, $height - 1, (int) imagecolorallocate($image, 0, 0, 255));

    return $image;
}

/** Guarda la imagen en un archivo temporal con el formato indicado y devuelve la ruta. */
function imageFile(GdImage $image, string $format = 'jpeg', string $prefix = ''): string
{
    $path = tempnam(sys_get_temp_dir(), 'photo');
    ob_start();
    match ($format) {
        'png' => imagepng($image),
        'gif' => imagegif($image),
        default => imagejpeg($image, null, 95),
    };
    $bytes = (string) ob_get_clean();

    // Un segmento EXIF va justo después de la marca de inicio del JPEG (FFD8).
    file_put_contents($path, $prefix === '' ? $bytes : substr($bytes, 0, 2).$prefix.substr($bytes, 2));

    return $path;
}

/** Segmento APP1 con solo la orientación EXIF, como la anota la cámara del iPad. */
function exifOrientation(int $orientation): string
{
    $tiff = "MM\x00\x2A\x00\x00\x00\x08"
        ."\x00\x01"
        ."\x01\x12\x00\x03\x00\x00\x00\x01".pack('n', $orientation)."\x00\x00"
        ."\x00\x00\x00\x00";
    $payload = "Exif\x00\x00".$tiff;

    return "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;
}

/** @return array{int, int, int} rojo, verde y azul del pixel */
function pixelOf(string $jpeg, int $x, int $y): array
{
    $image = imagecreatefromstring($jpeg);
    $rgb = imagecolorat($image, $x, $y);

    return [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
}

it('reduce a 2048 por lado y hace una miniatura de 480, en JPEG', function () {
    $photo = (new GdPhotoProcessor)->process(imageFile(halvesImage(4000, 3000)));

    expect([$photo->width, $photo->height])->toBe([2048, 1536])
        ->and(getimagesizefromstring($photo->image))->toMatchArray([0 => 2048, 1 => 1536, 2 => IMAGETYPE_JPEG])
        ->and(getimagesizefromstring($photo->thumbnail))->toMatchArray([0 => 480, 1 => 360, 2 => IMAGETYPE_JPEG]);
});

it('no agranda una foto chica', function () {
    $photo = (new GdPhotoProcessor)->process(imageFile(halvesImage(320, 240)));

    expect([$photo->width, $photo->height])->toBe([320, 240])
        ->and(getimagesizefromstring($photo->thumbnail)[0])->toBe(320);
});

it('endereza la foto que la cámara guardó de lado y no conserva los metadatos', function () {
    // Orientación 6: el carro se ve bien girando 90° a la derecha.
    $photo = (new GdPhotoProcessor)->process(imageFile(halvesImage(300, 200), prefix: exifOrientation(6)));

    expect([$photo->width, $photo->height])->toBe([200, 300]);

    // La mitad izquierda (roja) queda arriba.
    [$red] = pixelOf($photo->image, 100, 40);
    [, , $blue] = pixelOf($photo->image, 100, 260);
    expect($red)->toBeGreaterThan(200)
        ->and($blue)->toBeGreaterThan(200)
        ->and(str_contains($photo->image, 'Exif'))->toBeFalse();
});

it('un PNG transparente queda con fondo blanco', function () {
    $image = imagecreatetruecolor(100, 100);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));

    $photo = (new GdPhotoProcessor)->process(imageFile($image, 'png'));

    expect(pixelOf($photo->image, 50, 50))->each->toBeGreaterThan(245);
});

it('rechaza lo que no es una imagen JPG, PNG o WebP', function (string $path, string $message) {
    expect(fn () => (new GdPhotoProcessor)->process($path))->toThrow(InvalidValue::class, $message);
})->with([
    'texto' => fn () => [tap(tempnam(sys_get_temp_dir(), 'photo'), fn ($path) => file_put_contents($path, 'no soy una foto')), 'No es una imagen o está dañada.'],
    'GIF' => fn () => [imageFile(halvesImage(10, 10), 'gif'), 'Usa una foto JPG, PNG o WebP.'],
]);

it('rechaza fotos de más de 30 megapíxeles antes de abrirlas', function () {
    // Solo la cabecera importa: getimagesize lee las medidas sin decodificar.
    $png = file_get_contents(imageFile(imagecreatetruecolor(1, 1), 'png'));
    $huge = substr($png, 0, 16).pack('N', 8000).pack('N', 4000).substr($png, 24);
    $path = tempnam(sys_get_temp_dir(), 'photo');
    file_put_contents($path, $huge);

    expect(fn () => (new GdPhotoProcessor)->process($path))->toThrow(InvalidValue::class, 'más de 30 megapíxeles');
});
