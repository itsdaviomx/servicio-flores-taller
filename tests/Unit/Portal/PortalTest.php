<?php

declare(strict_types=1);

use Tests\Support\FixedClock;
use Tests\Support\Ids;
use Tests\Support\MemoryAuditTrail;
use Tests\Support\RecordingTransactionRunner;
use Tests\Support\SequentialIdGenerator;
use Workshop\Portal\Application\CreatePortalLink;
use Workshop\Portal\Application\DecideFromPortal;
use Workshop\Portal\Application\PortalAccess;
use Workshop\Portal\Application\PortalJobs;
use Workshop\Portal\Application\PortalQuoteDecisions;
use Workshop\Portal\Application\RevokePortalLink;
use Workshop\Portal\Domain\PortalJob;
use Workshop\Portal\Domain\PortalJobClosed;
use Workshop\Portal\Domain\PortalJobWithoutQuote;
use Workshop\Portal\Domain\PortalLink;
use Workshop\Portal\Domain\PortalLinkId;
use Workshop\Portal\Domain\PortalLinkNotFound;
use Workshop\Portal\Domain\PortalLinkRepository;
use Workshop\Portal\Domain\PortalToken;
use Workshop\Quotes\Domain\DecisionEvidence;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\AuditEntry;
use Workshop\WorkOrders\Domain\WorkOrderId;

final class MemoryPortalLinks implements PortalLinkRepository
{
    /** @var array<string, PortalLink> */
    public array $links = [];

    public function find(PortalLinkId $id): ?PortalLink
    {
        return $this->links[$id->toString()] ?? null;
    }

    public function findByTokenHash(string $tokenHash): ?PortalLink
    {
        foreach ($this->links as $link) {
            if ($link->tokenHash() === $tokenHash) {
                return $link;
            }
        }

        return null;
    }

    public function save(PortalLink $link): void
    {
        $this->links[$link->id()->toString()] = $link;
    }
}

final class FakePortalJobs implements PortalJobs
{
    /** @var list<PortalJob> */
    public array $shared = [];

    public ?DateTimeImmutable $closedAt = null;

    public ?QuoteId $quote = null;

    public function share(PortalJob $job, DateTimeImmutable $at): void
    {
        $this->shared[] = $job;
    }

    public function closedAt(PortalJob $job): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function quoteOf(PortalJob $job): ?QuoteId
    {
        return $this->quote;
    }
}

beforeEach(function () {
    $this->links = new MemoryPortalLinks;
    $this->jobs = new FakePortalJobs;
    $this->clock = new FixedClock('2026-12-05', '10:30:00');
    $this->job = PortalJob::quote(QuoteId::fromString(Ids::QUOTE));
});

function storedLink(PortalToken $token, ?DateTimeImmutable $revokedAt = null): PortalLink
{
    $link = PortalLink::restore(
        PortalLinkId::fromString(Ids::MISSING),
        $token->hash(),
        test()->job,
        new DateTimeImmutable('2026-12-01 10:00:00'),
        null,
        $revokedAt,
    );
    test()->links->save($link);

    return $link;
}

describe('PortalToken', function () {
    it('son 256 bits en base64url, distintos cada vez, y se guarda solo el hash', function () {
        $token = PortalToken::generate();

        expect($token->value)->toMatch('/^[A-Za-z0-9_-]{43}$/')
            ->and($token->value)->not->toBe(PortalToken::generate()->value)
            ->and($token->hash())->toBe(hash('sha256', $token->value));
    });

    it('lo que no tiene forma de token ni se busca', function (string $value) {
        expect(PortalToken::tryFrom($value))->toBeNull();
    })->with(['', 'abc', str_repeat('a', 44), str_repeat('a', 42).'=', str_repeat('a', 42).'/']);
});

describe('PortalLink', function () {
    it('sirve hasta 30 días después de que terminó el trabajo', function () {
        $link = PortalLink::create(PortalLinkId::fromString(Ids::MISSING), PortalToken::generate(), test()->job, new DateTimeImmutable('2026-12-01'));
        $delivered = new DateTimeImmutable('2026-12-05 10:00:00');

        expect($link->isActive(null, new DateTimeImmutable('2030-01-01')))->toBeTrue()
            ->and(PortalLink::expiresAt($delivered))->toEqual(new DateTimeImmutable('2027-01-04 10:00:00'))
            ->and($link->isActive($delivered, new DateTimeImmutable('2027-01-04 09:59:59')))->toBeTrue()
            ->and($link->isActive($delivered, new DateTimeImmutable('2027-01-04 10:00:00')))->toBeFalse();
    });

    it('revocado ya no sirve, y revocar otra vez conserva la primera fecha', function () {
        $link = PortalLink::create(PortalLinkId::fromString(Ids::MISSING), PortalToken::generate(), test()->job, new DateTimeImmutable('2026-12-01'));
        $first = new DateTimeImmutable('2026-12-02');
        $link->revoke($first);
        $link->revoke(new DateTimeImmutable('2026-12-03'));

        expect($link->revokedAt())->toBe($first)
            ->and($link->isActive(null, new DateTimeImmutable('2026-12-02')))->toBeFalse();
    });
});

describe('CreatePortalLink', function () {
    it('comparte el trabajo y guarda el link en una sola transacción; devuelve el token', function () {
        $transaction = new RecordingTransactionRunner;
        $audit = new MemoryAuditTrail;
        $create = new CreatePortalLink($this->links, $this->jobs, new SequentialIdGenerator(Ids::MISSING), $this->clock, $transaction, $audit);

        $created = $create->handle($this->job);

        expect($transaction->runs)->toBe(1)
            ->and($audit->only())->toEqual(new AuditEntry(AuditEntity::PortalLink, Ids::MISSING, AuditAction::Created, quoteId: Ids::QUOTE))
            ->and($this->jobs->shared)->toBe([$this->job])
            ->and($created->id->toString())->toBe(Ids::MISSING)
            ->and($this->links->find($created->id)?->tokenHash())->toBe($created->token->hash())
            ->and($this->links->find($created->id)?->createdAt())->toEqual($this->clock->now());
    });

    it('rechaza un trabajo cerrado hace más de 30 días: el link nacería vencido', function () {
        $create = new CreatePortalLink($this->links, $this->jobs, new SequentialIdGenerator(Ids::MISSING), $this->clock, new RecordingTransactionRunner, new MemoryAuditTrail);

        // Desde el reloj, en su zona: cerrado hace 30 días justos vence ahora;
        // un minuto después, todavía sirve.
        $closedAt = $this->clock->now()->modify('-30 days');
        $this->jobs->closedAt = $closedAt->modify('+1 minute');
        $create->handle($this->job);

        $this->jobs->closedAt = $closedAt;
        expect(fn () => $create->handle($this->job))->toThrow(PortalJobClosed::class)
            ->and($this->links->links)->toHaveCount(1)
            ->and($this->jobs->shared)->toHaveCount(1);
    });
});

describe('PortalAccess', function () {
    it('abre con el token, anota cuándo y devuelve el link', function () {
        $token = PortalToken::generate();
        $link = storedLink($token);
        $access = new PortalAccess($this->links, $this->jobs, $this->clock);

        expect($access->open($token->value)?->toString())->toBe(Ids::MISSING)
            ->and($link->lastUsedAt())->toEqual($this->clock->now())
            ->and($access->current(Ids::MISSING))->toBe($link);
    });

    it('no abre un token desconocido, revocado o vencido', function () {
        $access = new PortalAccess($this->links, $this->jobs, $this->clock);
        $revoked = PortalToken::generate();
        storedLink($revoked, new DateTimeImmutable('2026-12-02'));

        expect($access->open(PortalToken::generate()->value))->toBeNull()
            ->and($access->open('no es token'))->toBeNull()
            ->and($access->open($revoked->value))->toBeNull()
            ->and($access->current(Ids::MISSING))->toBeNull();

        $expired = PortalToken::generate();
        $this->links->links = [];
        storedLink($expired);
        $this->jobs->closedAt = new DateTimeImmutable('2026-11-01');

        expect($access->open($expired->value))->toBeNull()
            ->and($access->current(Ids::MISSING))->toBeNull()
            ->and($access->current('no-es-uuid'))->toBeNull()
            ->and($access->current(null))->toBeNull();
    });
});

describe('RevokePortalLink', function () {
    it('revoca con la hora del reloj y lo anota; un link que no existe es 404', function () {
        $link = storedLink(PortalToken::generate());
        $audit = new MemoryAuditTrail;
        $revoke = new RevokePortalLink($this->links, $this->clock, new RecordingTransactionRunner, $audit);

        $revoke->handle($link->id());

        expect($link->revokedAt())->toEqual($this->clock->now())
            ->and($audit->only())->toEqual(new AuditEntry(AuditEntity::PortalLink, Ids::MISSING, AuditAction::Revoked, quoteId: Ids::QUOTE))
            ->and(fn () => $revoke->handle(PortalLinkId::fromString(Ids::QUOTE)))->toThrow(PortalLinkNotFound::class);
    });
});

describe('DecideFromPortal', function () {
    it('decide sobre la cotización del trabajo, con la evidencia', function () {
        $decisions = new class implements PortalQuoteDecisions
        {
            /** @var list<array<int, mixed>> */
            public array $calls = [];

            public function decide(QuoteId $quote, int $expectedVersion, ?string $decision, ?string $reason, DecisionEvidence $evidence): void
            {
                $this->calls[] = [$quote->toString(), $expectedVersion, $decision, $reason, $evidence->ip];
            }
        };
        $this->jobs->quote = QuoteId::fromString(Ids::QUOTE);
        $link = storedLink(PortalToken::generate());
        $decide = new DecideFromPortal($this->jobs, $decisions);

        $decide->handle($link, 2, 'accepted', null, new DecisionEvidence('203.0.113.7', 'Safari'));

        expect($decisions->calls)->toBe([[Ids::QUOTE, 2, 'accepted', null, '203.0.113.7']]);

        $this->jobs->quote = null;
        expect(fn () => $decide->handle($link, 2, 'accepted', null, new DecisionEvidence(null, null)))
            ->toThrow(PortalJobWithoutQuote::class, 'Este trabajo no tiene una cotización que aceptar o rechazar.');
    });
});

it('un trabajo es de una cotización o de una orden', function () {
    expect(PortalJob::quote(QuoteId::fromString(Ids::QUOTE))->workOrderId)->toBeNull()
        ->and(PortalJob::order(WorkOrderId::fromString(Ids::ORDER))->quoteId)->toBeNull();
});
