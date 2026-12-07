<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

// Se arranca Laravel en otro proceso para usar una conexión MySQL independiente.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if (! $app->environment('testing')) {
    throw new RuntimeException('Este cliente solo puede usarse en pruebas.');
}

$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$request = Request::create($input['uri'], 'POST', server: [
    'CONTENT_TYPE' => 'application/json',
    'HTTP_ACCEPT' => 'application/json',
    'HTTP_IDEMPOTENCY_KEY' => $input['key'],
], content: json_encode($input['body'], JSON_THROW_ON_ERROR));
$app->instance('request', $request);
Auth::guard('web')->setUser(User::query()->findOrFail($input['userId']));

echo DB::scalar('SELECT CONNECTION_ID()'), "\n";
flush();

$response = $kernel->handle($request);
$kernel->terminate($request, $response);

echo json_encode([
    'status' => $response->getStatusCode(),
    'replayed' => $response->headers->get('Idempotent-Replayed'),
    'location' => $response->headers->get('Location'),
    'etag' => $response->headers->get('ETag'),
    'body' => $response->getContent(),
], JSON_THROW_ON_ERROR), "\n";
