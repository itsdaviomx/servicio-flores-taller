<?php

declare(strict_types=1);

namespace Workshop\Portal\Domain;

use DateTimeImmutable;

/**
 * Link del portal de un trabajo. Sirve hasta que el taller lo revoca o
 * hasta 30 días después de que el trabajo terminó (se entregó el carro, se
 * canceló la orden o se rechazó la cotización): el cliente lo guarda en
 * WhatsApp y no debe abrir su trabajo para siempre.
 */
final class PortalLink
{
    public const DAYS_AFTER_CLOSE = 30;

    private function __construct(
        private readonly PortalLinkId $id,
        private readonly string $tokenHash,
        private readonly PortalJob $job,
        private readonly DateTimeImmutable $createdAt,
        private ?DateTimeImmutable $lastUsedAt,
        private ?DateTimeImmutable $revokedAt,
    ) {}

    public static function create(PortalLinkId $id, PortalToken $token, PortalJob $job, DateTimeImmutable $now): self
    {
        return new self($id, $token->hash(), $job, $now, null, null);
    }

    public static function restore(
        PortalLinkId $id,
        string $tokenHash,
        PortalJob $job,
        DateTimeImmutable $createdAt,
        ?DateTimeImmutable $lastUsedAt,
        ?DateTimeImmutable $revokedAt,
    ): self {
        return new self($id, $tokenHash, $job, $createdAt, $lastUsedAt, $revokedAt);
    }

    /** Hasta cuándo sirve, según cuándo terminó el trabajo (null: sigue abierto). */
    public static function expiresAt(?DateTimeImmutable $closedAt): ?DateTimeImmutable
    {
        return $closedAt?->modify(sprintf('+%d days', self::DAYS_AFTER_CLOSE));
    }

    public static function activeAt(?DateTimeImmutable $revokedAt, ?DateTimeImmutable $expiresAt, DateTimeImmutable $now): bool
    {
        return $revokedAt === null && ($expiresAt === null || $now < $expiresAt);
    }

    public function isActive(?DateTimeImmutable $closedAt, DateTimeImmutable $now): bool
    {
        return self::activeAt($this->revokedAt, self::expiresAt($closedAt), $now);
    }

    /** Revocar dos veces no cambia la fecha de la primera. */
    public function revoke(DateTimeImmutable $now): void
    {
        $this->revokedAt ??= $now;
    }

    public function open(DateTimeImmutable $now): void
    {
        $this->lastUsedAt = $now;
    }

    public function id(): PortalLinkId
    {
        return $this->id;
    }

    public function tokenHash(): string
    {
        return $this->tokenHash;
    }

    public function job(): PortalJob
    {
        return $this->job;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function lastUsedAt(): ?DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function revokedAt(): ?DateTimeImmutable
    {
        return $this->revokedAt;
    }
}
