<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application;

use Workshop\Collaborators\Domain\Assignment;
use Workshop\Collaborators\Domain\AssignmentId;
use Workshop\Collaborators\Domain\AssignmentNotFound;
use Workshop\Collaborators\Domain\AssignmentRepository;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\FieldParser;

/**
 * El trabajo no se hizo (o se registró por error): se cancela con motivo
 * sobre la versión que se veía (If-Match). Queda a la vista en la orden.
 */
final readonly class CancelAssignment
{
    public function __construct(
        private AssignmentRepository $assignments,
        private Clock $clock,
    ) {}

    public function handle(AssignmentId $id, int $expectedVersion, ?string $reason): void
    {
        $assignment = $this->assignments->find($id) ?? throw AssignmentNotFound::withId($id);
        $assignment->ensureVersion($expectedVersion);
        $assignment->ensureOpen();

        $fields = new FieldParser;
        $reason = $fields->parse('reason', fn (): string => Assignment::parseCancellationReason($reason));

        $fields->throwIfInvalid();
        assert($reason !== null);

        $assignment->cancel($reason, $this->clock->now());
        $this->assignments->save($assignment);
    }
}
