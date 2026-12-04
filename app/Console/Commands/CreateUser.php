<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Crea el usuario de la app interna. Es la forma de darlo de alta en
 * producción: la contraseña se escribe oculta y nunca queda en el repo.
 */
#[Signature('user:create')]
#[Description('Crea un usuario de la app interna')]
final class CreateUser extends Command
{
    public function handle(): int
    {
        $name = text('Nombre', required: true);
        $email = text(
            'Correo',
            required: true,
            validate: fn (string $value): ?string => match (true) {
                filter_var($value, FILTER_VALIDATE_EMAIL) === false => 'Escribe un correo válido.',
                User::query()->where('email', mb_strtolower($value))->exists() => 'Ya existe un usuario con ese correo.',
                default => null,
            },
        );
        $password = password(
            'Contraseña (mínimo 12 caracteres)',
            required: true,
            validate: fn (string $value): ?string => mb_strlen($value) < 12 ? 'Usa al menos 12 caracteres.' : null,
        );

        User::query()->create([
            'name' => $name,
            'email' => mb_strtolower($email),
            'password' => $password,
        ]);

        $this->components->info('Usuario creado.');

        return self::SUCCESS;
    }
}
