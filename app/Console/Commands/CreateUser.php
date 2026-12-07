<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Crea el usuario de la app interna. Es la forma de darlo de alta en
 * producción: la contraseña se escribe oculta y nunca queda en el repo.
 *
 * El hosting no tiene SSH: con `--sql` se corre en local y en lugar de
 * crear el usuario imprime el INSERT, con la contraseña ya cifrada, para
 * pegarlo en phpMyAdmin (docs/despliegue.md). La contraseña no viaja ni
 * queda en ningún archivo.
 */
#[Signature('user:create {--sql : Imprime el INSERT para phpMyAdmin en lugar de crear el usuario}')]
#[Description('Crea un usuario de la app interna')]
final class CreateUser extends Command
{
    public function handle(): int
    {
        $sql = (bool) $this->option('sql');
        $name = text('Nombre', required: true);
        $email = text(
            'Correo',
            required: true,
            validate: fn (string $value): ?string => match (true) {
                filter_var($value, FILTER_VALIDATE_EMAIL) === false => 'Escribe un correo válido.',
                // Con --sql la base es la de producción: ahí lo revisa MySQL.
                ! $sql && User::query()->where('email', mb_strtolower($value))->exists() => 'Ya existe un usuario con ese correo.',
                default => null,
            },
        );
        $password = password(
            'Contraseña (mínimo 12 caracteres)',
            required: true,
            validate: fn (string $value): ?string => mb_strlen($value) < 12 ? 'Usa al menos 12 caracteres.' : null,
        );

        if ($sql) {
            $this->line($this->insertStatement($name, mb_strtolower($email), Hash::make($password)));
            $this->components->info('Pégalo en phpMyAdmin, en la pestaña SQL de la base de producción.');

            return self::SUCCESS;
        }

        User::query()->create([
            'name' => $name,
            'email' => mb_strtolower($email),
            'password' => $password,
        ]);

        $this->components->info('Usuario creado.');

        return self::SUCCESS;
    }

    private function insertStatement(string $name, string $email, string $hash): string
    {
        $now = now()->format('Y-m-d H:i:s');
        $values = array_map(
            fn (string $value): string => "'".str_replace(['\\', "'"], ['\\\\', "''"], $value)."'",
            [$name, $email, $hash, $now, $now],
        );

        return 'INSERT INTO users (name, email, password, created_at, updated_at) VALUES ('.implode(', ', $values).');';
    }
}
