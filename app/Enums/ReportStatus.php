<?php

namespace App\Enums;

enum ReportStatus: string
{
    case Submitted = 'submitted';
    case Accepted = 'accepted';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Rejected = 'rejected';

    /**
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
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Submitted, self::Accepted, self::Assigned, self::InProgress];
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }
}
