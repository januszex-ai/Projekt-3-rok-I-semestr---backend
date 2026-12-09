<?php

namespace App\Enums;

/**
 * Lifecycle of a report. The transition table below is the single source of truth;
 * every status change must go through App\Actions\ChangeReportStatus.
 *
 * submitted ──► accepted ──► assigned ──► in_progress ──► resolved
 *     │             │
 *     └──► rejected ◄┘
 */
enum ReportStatus: string
{
    case Submitted = 'submitted';
    case Accepted = 'accepted';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Rejected = 'rejected';

    /**
     * Statuses this status may change to.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Submitted => [self::Accepted, self::Rejected],
            self::Accepted => [self::Assigned, self::Rejected],
            self::Assigned => [self::InProgress],
            self::InProgress => [self::Resolved],
            self::Resolved, self::Rejected => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * User-facing Polish label (e-mails, notifications).
     */
    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Zgłoszone',
            self::Accepted => 'Przyjęte',
            self::Assigned => 'Przekazane do realizacji',
            self::InProgress => 'W realizacji',
            self::Resolved => 'Rozwiązane',
            self::Rejected => 'Odrzucone',
        };
    }

    /**
     * Statuses of reports that are still being handled (neither resolved nor rejected).
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Submitted, self::Accepted, self::Assigned, self::InProgress];
    }

    /**
     * Final statuses cannot change anymore.
     */
    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }
}
