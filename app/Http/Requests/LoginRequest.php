<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Workshop\Shared\Infrastructure\Http\ApiRequest;

final class LoginRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:150'],
            'password' => ['required', 'string', 'max:200'],
        ];
    }

    /** @return array{email: string, password: string} */
    public function credentials(): array
    {
        return [
            'email' => mb_strtolower((string) $this->nullableString('email')),
            'password' => (string) $this->nullableString('password'),
        ];
    }
}
