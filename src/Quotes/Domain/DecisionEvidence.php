<?php

declare(strict_types=1);

namespace Workshop\Quotes\Domain;

/**
 * Desde dónde decidió el cliente en el portal: la IP y el navegador quedan
 * con la decisión como evidencia. Se recortan al tamaño de sus columnas.
 */
final readonly class DecisionEvidence
{
    public const IP_MAX = 45;

    public const USER_AGENT_MAX = 255;

    public ?string $ip;

    public ?string $userAgent;

    public function __construct(?string $ip, ?string $userAgent)
    {
        $this->ip = self::clip($ip, self::IP_MAX);
        $this->userAgent = self::clip($userAgent, self::USER_AGENT_MAX);
    }

    private static function clip(?string $value, int $max): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
