<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiRequest;

final class PortalSessionRequest extends ApiRequest
{
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['token.required' => 'Falta el token del link.'];
    }
}
