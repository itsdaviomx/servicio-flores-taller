<?php

declare(strict_types=1);

namespace Workshop\Photos\Infrastructure;

use GdImage;
use RuntimeException;
use Workshop\Photos\Application\PhotoProcessor;
use Workshop\Photos\Application\ProcessedPhoto;
use Workshop\Shared\Domain\InvalidValue;

/**
 * Procesa las fotos con GD, que trae PHP en el hosting compartido: sin
 * dependencias ni programas externos. La app ya las reduce en el navegador;
 * aquí se vuelven a codificar siempre, así lo guardado es un JPEG limpio,
 * sin metadatos y con un tamaño acotado, venga de donde venga.
 */
final readonly class GdPhotoProcessor implements PhotoProcessor
{
    /** Lado mayor de la foto guardada: se ve bien a pantalla completa en el iPad. */
    public const MAX_SIDE = 2048;

    /** Lado mayor de la miniatura de las cuadrículas. */
    public const THUMBNAIL_SIDE = 480;

    /** Más que esto no cabe en la memoria de un hosting compartido al decodificar. */
    private const MAX_PIXELS = 30_000_000;

    private const QUALITY = 82;

    private const THUMBNAIL_QUALITY = 75;

    public function process(string $path): ProcessedPhoto
    {
        $info = @getimagesize($path);

        if ($info === false) {
            throw InvalidValue::because('No es una imagen o está dañada. Usa una foto JPG, PNG o WebP.');
        }

        [$width, $height, $type] = $info;

        if (! in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw InvalidValue::because('Usa una foto JPG, PNG o WebP.');
        }

        if ($width * $height > self::MAX_PIXELS) {
            throw InvalidValue::because('La foto tiene demasiada resolución (más de 30 megapíxeles).');
        }

        $source = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            default => @imagecreatefromwebp($path),
        };

        if ($source === false) {
            throw InvalidValue::because('No es una imagen o está dañada. Usa una foto JPG, PNG o WebP.');
        }

        $source = $type === IMAGETYPE_JPEG ? self::upright($source, $path) : $source;
        $image = self::fit($source, self::MAX_SIDE);
        $thumbnail = self::fit($image, self::THUMBNAIL_SIDE);

        return new ProcessedPhoto(
            image: self::jpeg($image, self::QUALITY),
            thumbnail: self::jpeg($thumbnail, self::THUMBNAIL_QUALITY),
            width: imagesx($image),
            height: imagesy($image),
        );
    }

    /**
     * La cámara guarda la foto de lado y anota cómo girarla (EXIF
     * Orientation). Al recodificar se pierde la nota, así que se gira aquí.
     * Sin la extensión exif se deja como viene.
     */
    private static function upright(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) && is_int($exif['Orientation'] ?? null) ? $exif['Orientation'] : 1;

        // imagerotate gira contra las manecillas del reloj.
        [$flip, $angle] = match ($orientation) {
            2 => [true, 0],
            3 => [false, 180],
            4 => [true, 180],
            5 => [true, 90],
            6 => [false, 270],
            7 => [true, 270],
            8 => [false, 90],
            default => [false, 0],
        };

        if ($flip) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated === false ? $image : $rotated;
    }

    /**
     * Copia que cabe en un cuadro de `$side` por lado, sin agrandar. El fondo
     * es blanco: un PNG transparente no queda negro en JPEG.
     */
    private static function fit(GdImage $source, int $side): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $side / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        $white = imagecolorallocate($target, 255, 255, 255);

        if ($white === false) {
            throw new RuntimeException('GD no pudo preparar la imagen.');
        }

        imagefill($target, 0, 0, $white);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $target;
    }

    /** JPEG progresivo: en una red lenta se ve completa y borrosa antes de terminar. */
    private static function jpeg(GdImage $image, int $quality): string
    {
        imageinterlace($image, true);
        ob_start();
        $written = imagejpeg($image, null, $quality);
        $bytes = ob_get_clean();

        if (! $written || ! is_string($bytes) || $bytes === '') {
            throw new RuntimeException('GD no pudo codificar el JPEG.');
        }

        return $bytes;
    }
}
