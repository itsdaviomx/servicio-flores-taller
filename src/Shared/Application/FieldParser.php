<?php

declare(strict_types=1);

namespace Workshop\Shared\Application;

use Workshop\Shared\Domain\InvalidValue;

/**
 * Convierte la entrada en value objects campo por campo y acumula los
 * errores del dominio con el nombre del campo que los causó.
 *
 *   $fields = new FieldParser;
 *   $email = $fields->parse('email', fn () => EmailAddress::fromNullable($input->email));
 *   $fields->throwIfInvalid();
 */
final class FieldParser
{
    /** @var array<string, list<string>> */
    private array $errors = [];

    /**
     * @template T
     *
     * @param  callable(): T  $parse
     * @return T|null null si el valor no es válido (el error queda registrado)
     */
    public function parse(string $field, callable $parse): mixed
    {
        try {
            return $parse();
        } catch (InvalidValue $error) {
            $this->errors[$field][] = $error->getMessage();

            return null;
        }
    }

    public function throwIfInvalid(): void
    {
        if ($this->errors !== []) {
            throw new InvalidInput($this->errors);
        }
    }
}
