<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Base de los cuerpos de la API. Valida tipos y forma; las reglas de
 * negocio (formatos de RFC, placas, VIN…) las valida el dominio.
 * Un campo que el endpoint no conoce se rechaza en lugar de ignorarse.
 */
abstract class ApiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    abstract public function rules(): array;

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $known = array_keys($this->rules());

                foreach (array_keys($this->all()) as $field) {
                    if (! in_array($field, $known, true)) {
                        $validator->errors()->add((string) $field, 'Este campo no existe en este endpoint.');
                    }
                }
            },
        ];
    }

    /**
     * Valor ya validado como texto o null.
     */
    public function nullableString(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) ? $value : null;
    }

    public function nullableInt(string $key): ?int
    {
        $value = $this->validated($key);

        return is_int($value) ? $value : null;
    }
}
