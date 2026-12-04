<?php

declare(strict_types=1);

namespace Workshop\Shared\Domain;

/**
 * Reglas de texto libre: recorta espacios, trata el texto vacío como
 * ausente y limita la longitud en caracteres (no en bytes).
 *
 * La etiqueta va en minúscula y con artículo ("la marca", "las notas"):
 * los mensajes ("Falta la marca.", "Máximo 2000 caracteres en las notas.")
 * no dependen del género ni del número del campo.
 */
final class Text
{
    public static function required(?string $value, int $maxLength, string $label): string
    {
        return self::optional($value, $maxLength, $label)
            ?? throw InvalidValue::because(sprintf('Falta %s.', $label));
    }

    public static function optional(?string $value, int $maxLength, string $label): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            return null;
        }

        if (mb_strlen($trimmed) > $maxLength) {
            throw InvalidValue::because(sprintf('Máximo %d caracteres en %s.', $maxLength, $label));
        }

        return $trimmed;
    }
}
