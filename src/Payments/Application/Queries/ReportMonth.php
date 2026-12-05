<?php

declare(strict_types=1);

namespace Workshop\Payments\Application\Queries;

use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;

/** Un mes del calendario (AAAA-MM), como lo cierra la contadora. */
final readonly class ReportMonth
{
    private function __construct(
        private int $year,
        private int $month,
    ) {}

    public static function fromString(string $value): self
    {
        if (preg_match('/^(2\d{3})-(0[1-9]|1[0-2])$/', $value, $match) !== 1) {
            throw InvalidValue::because('Usa el mes como AAAA-MM, por ejemplo 2026-12.');
        }

        return new self((int) $match[1], (int) $match[2]);
    }

    public static function of(CalendarDate $date): self
    {
        return self::fromString(substr($date->toString(), 0, 7));
    }

    public function firstDay(): CalendarDate
    {
        return CalendarDate::fromString(sprintf('%s-01', $this->toString()));
    }

    public function lastDay(): CalendarDate
    {
        $day = 31;

        while (! checkdate($this->month, $day, $this->year)) {
            $day--;
        }

        return CalendarDate::fromString(sprintf('%s-%02d', $this->toString(), $day));
    }

    /** "2026-12" */
    public function toString(): string
    {
        return sprintf('%04d-%02d', $this->year, $this->month);
    }
}
