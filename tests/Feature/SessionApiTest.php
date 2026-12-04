<?php

declare(strict_types=1);

use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->create([
        'name' => 'Papá',
        'email' => 'papa@taller.test',
        'password' => 'una-contraseña-de-prueba',
    ]);
});

it('inicia sesión con correo y contraseña (el correo sin importar mayúsculas)', function () {
    $this->postJson('/api/v1/session', [
        'email' => 'Papa@Taller.test',
        'password' => 'una-contraseña-de-prueba',
    ])
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => $this->user->id,
            'name' => 'Papá',
            'email' => 'papa@taller.test',
        ]]);

    $this->assertAuthenticatedAs($this->user, 'web');
});

it('no revela si falló el correo o la contraseña', function (string $email, string $password) {
    $this->postJson('/api/v1/session', ['email' => $email, 'password' => $password])
        ->assertUnprocessable()
        ->assertJson([
            'code' => 'VALIDATION_FAILED',
            'errors' => ['email' => ['El correo o la contraseña no son correctos.']],
        ]);

    $this->assertGuest('web');
})->with([
    'contraseña incorrecta' => ['papa@taller.test', 'otra-contraseña'],
    'correo inexistente' => ['nadie@taller.test', 'una-contraseña-de-prueba'],
]);

it('valida la forma de la petición antes de intentar', function () {
    $this->postJson('/api/v1/session', ['email' => 'no-es-correo', 'remember' => true])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email', ['Debe ser un correo electrónico válido.'])
        ->assertJsonPath('errors.password', ['Este campo es obligatorio.'])
        ->assertJsonPath('errors.remember', ['Este campo no existe en este endpoint.']);
});

it('bloquea tras 5 intentos fallidos por minuto', function () {
    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/session', ['email' => 'papa@taller.test', 'password' => 'mal'])->assertUnprocessable();
    }

    $this->postJson('/api/v1/session', ['email' => 'papa@taller.test', 'password' => 'una-contraseña-de-prueba'])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After')
        ->assertJson(['code' => 'TOO_MANY_REQUESTS']);

    $this->assertGuest('web');
});

it('muestra la sesión actual', function () {
    $this->actingAs($this->user)
        ->getJson('/api/v1/session')
        ->assertOk()
        ->assertJsonPath('data.email', 'papa@taller.test');
});

it('cierra la sesión', function () {
    $this->actingAs($this->user)
        ->deleteJson('/api/v1/session')
        ->assertNoContent();

    $this->assertGuest('web');
});
