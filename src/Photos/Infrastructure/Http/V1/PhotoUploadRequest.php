<?php

declare(strict_types=1);

namespace Workshop\Photos\Infrastructure\Http\V1;

use Illuminate\Http\UploadedFile;
use Workshop\Photos\Application\PhotoInput;
use Workshop\Shared\Infrastructure\Http\ApiRequest;

/**
 * Cuerpo `multipart/form-data` de POST …/photos. Aquí solo se revisa que
 * venga un archivo de hasta 5 MB y los tipos; si es una imagen usable, el
 * tipo de foto y la fecha los valida el caso de uso. En un formulario todo
 * llega como texto: `visibleToCustomer` es "true" o "false".
 */
final class PhotoUploadRequest extends ApiRequest
{
    public const MAX_KILOBYTES = 5120;

    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES],
            'kind' => ['nullable', 'string'],
            'visibleToCustomer' => ['sometimes', 'in:true,false'],
            'takenAt' => ['nullable', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => 'Falta la foto.',
            'file.file' => 'Envía la foto como archivo.',
            'file.uploaded' => 'La foto no se pudo subir; quizá pesa demasiado.',
            'file.max' => 'La foto pesa más de 5 MB.',
            'visibleToCustomer.in' => 'Debe ser true o false.',
        ];
    }

    public function toInput(): PhotoInput
    {
        $file = $this->file('file');
        assert($file instanceof UploadedFile);

        return new PhotoInput(
            filePath: $file->getRealPath() ?: $file->getPathname(),
            kind: $this->nullableString('kind'),
            visibleToCustomer: $this->validated('visibleToCustomer', 'false') === 'true',
            takenAt: $this->nullableString('takenAt'),
        );
    }
}
