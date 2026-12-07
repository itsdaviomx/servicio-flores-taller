<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/*
 * user:create: alta de usuarios de la app interna desde la terminal, o con
 * --sql para pegar el INSERT en phpMyAdmin (el hosting no tiene SSH).
 */

it('crea el usuario con el correo en minúsculas y la contraseña cifrada', function () {
    $this->artisan('user:create')
        ->expectsQuestion('Nombre', 'Ana Prueba')
        ->expectsQuestion('Correo', 'Ana@Example.test')
        ->expectsQuestion('Contraseña (mínimo 12 caracteres)', 'una-clave-de-prueba')
        ->assertSuccessful();

    $user = User::query()->sole();
    expect($user->email)->toBe('ana@example.test')
        ->and(Hash::check('una-clave-de-prueba', $user->password))->toBeTrue();
});

it('con --sql imprime el INSERT para phpMyAdmin, no crea nada aquí y ese INSERT deja iniciar sesión', function () {
    Date::setTestNow('2026-12-07 18:30:00');
    $hash = password_hash('una-clave-de-prueba', PASSWORD_BCRYPT);
    Hash::partialMock()->shouldReceive('make')->once()->with('una-clave-de-prueba')->andReturn($hash);
    $insert = "INSERT INTO users (name, email, password, created_at, updated_at) VALUES ('Ana O''Neil', 'ana@example.test', '{$hash}', '2026-12-07 18:30:00', '2026-12-07 18:30:00');";

    $this->artisan('user:create --sql')
        ->expectsQuestion('Nombre', "Ana O'Neil")
        ->expectsQuestion('Correo', 'Ana@Example.test')
        ->expectsQuestion('Contraseña (mínimo 12 caracteres)', 'una-clave-de-prueba')
        ->expectsOutput($insert)
        ->assertSuccessful();

    expect(User::query()->count())->toBe(0);

    // Lo que se pegaría en phpMyAdmin; el login usa el cifrado real.
    app()->forgetInstance('hash');
    Hash::clearResolvedInstance('hash');
    DB::unprepared($insert);

    expect(User::query()->sole()->name)->toBe("Ana O'Neil");
    $this->postJson('/api/v1/session', ['email' => 'ana@example.test', 'password' => 'una-clave-de-prueba'])
        ->assertSuccessful();
});
