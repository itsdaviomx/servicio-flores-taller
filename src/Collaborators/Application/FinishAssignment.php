<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application;

use Workshop\Collaborators\Domain\AssignmentId;
use Workshop\Collaborators\Domain\AssignmentNotFound;
use Workshop\Collaborators\Domain\AssignmentRepository;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Domain\CalendarDate;

/**
 * El carro regresó o el maestro acabó (If-Match). Sin fecha, hoy. Si el
 * carro estaba fuera, desde ese momento vuelve a estar en el taller.
 */
final readonly class FinishAssignment
{
    public function __construct(
        private AssignmentRepository $assignments,
        private Clock $clock,
    ) {}

    public function handle(AssignmentId $id, int $expectedVersion, ?string $finishedOn): void
    {
        $assignment = $this->assignments->find($id) ?? throw AssignmentNotFound::withId($id);
        $assignment->ensureVersion($expectedVersion);
        $assignment->ensureOpen();

        $today = $this->clock->today();
        $fields = new FieldParser;
        $date = $fields->parse('finishedOn', function () use ($assignment, $finishedOn, $today): CalendarDate {
            $date = $finishedOn === null || trim($finishedOn) === '' ? $today : CalendarDate::fromString(trim($finishedOn));
            $assignment->checkFinishedOn($date, $today);

            return $date;
        });

        $fields->throwIfInvalid();
        assert($date !== null);

        $assignment->finish($date, $today);
        $this->assignments->save($assignment);
    }
}
