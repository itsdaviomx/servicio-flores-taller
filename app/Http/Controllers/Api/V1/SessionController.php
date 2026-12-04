<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Sesión de la app interna (Sanctum en modo SPA: cookie HttpOnly + CSRF).
 * La autenticación no es parte del negocio del taller, por eso vive en
 * app/ y no en un módulo de src/.
 */
final class SessionController
{
    public function store(LoginRequest $request): JsonResponse
    {
        if (! Auth::guard('web')->attempt($request->credentials())) {
            // Mismo mensaje para correo o contraseña: no revela cuál falló.
            throw ValidationException::withMessages([
                'email' => ['El correo o la contraseña no son correctos.'],
            ]);
        }

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        $user = Auth::guard('web')->user();

        return new JsonResponse(['data' => $user instanceof User ? $this->toArray($user) : null]);
    }

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        return new JsonResponse(['data' => $user instanceof User ? $this->toArray($user) : null]);
    }

    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    /** @return array{id: int, name: string, email: string} */
    private function toArray(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
        ];
    }
}
