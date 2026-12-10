<?php

namespace Tests\Unit\Enums;

use App\Enums\ReportStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReportStatusTest extends TestCase
{
    /**
     * Every allowed transition from CLAUDE.md section 6.
     *
     * @return array<string, array{ReportStatus, ReportStatus}>
     */
    public static function allowedTransitions(): array
    {
        return [
            'submitted -> accepted' => [ReportStatus::Submitted, ReportStatus::Accepted],
            'submitted -> rejected' => [ReportStatus::Submitted, ReportStatus::Rejected],
            'accepted -> assigned' => [ReportStatus::Accepted, ReportStatus::Assigned],
            'accepted -> rejected' => [ReportStatus::Accepted, ReportStatus::Rejected],
            'assigned -> in_progress' => [ReportStatus::Assigned, ReportStatus::InProgress],
            'in_progress -> resolved' => [ReportStatus::InProgress, ReportStatus::Resolved],
        ];
    }

    #[DataProvider('allowedTransitions')]
    public function test_allowed_transition_is_permitted(ReportStatus $from, ReportStatus $to): void
    {
        $this->assertTrue($from->canTransitionTo($to));
    }

    public function test_every_other_transition_is_forbidden(): void
    {
        $allowed = array_map(
            fn (array $pair): string => $pair[0]->value.'->'.$pair[1]->value,
            self::allowedTransitions(),
        );

        foreach (ReportStatus::cases() as $from) {
            foreach (ReportStatus::cases() as $to) {
                $key = $from->value.'->'.$to->value;

                $this->assertSame(
                    in_array($key, $allowed, true),
                    $from->canTransitionTo($to),
                    "Unexpected result for {$key}",
                );
            }
        }
    }

    /**
     * @return array<string, array{ReportStatus, ReportStatus}>
     */
    public static function forbiddenTransitions(): array
    {
        return [
            'submitted -> assigned (skips acceptance)' => [ReportStatus::Submitted, ReportStatus::Assigned],
            'submitted -> resolved' => [ReportStatus::Submitted, ReportStatus::Resolved],
            'accepted -> in_progress (skips assignment)' => [ReportStatus::Accepted, ReportStatus::InProgress],
            'assigned -> rejected' => [ReportStatus::Assigned, ReportStatus::Rejected],
            'in_progress -> assigned (backwards)' => [ReportStatus::InProgress, ReportStatus::Assigned],
            'resolved -> in_progress (final)' => [ReportStatus::Resolved, ReportStatus::InProgress],
            'rejected -> accepted (final)' => [ReportStatus::Rejected, ReportStatus::Accepted],
            'submitted -> submitted (no-op)' => [ReportStatus::Submitted, ReportStatus::Submitted],
        ];
    }

    #[DataProvider('forbiddenTransitions')]
    public function test_forbidden_transition_is_rejected(ReportStatus $from, ReportStatus $to): void
    {
        $this->assertFalse($from->canTransitionTo($to));
    }

    public function test_only_resolved_and_rejected_are_final(): void
    {
        $final = array_values(array_filter(ReportStatus::cases(), fn (ReportStatus $s): bool => $s->isFinal()));

        $this->assertSame([ReportStatus::Resolved, ReportStatus::Rejected], $final);
    }

    public function test_enum_has_the_six_database_values(): void
    {
        $this->assertSame(
            ['submitted', 'accepted', 'assigned', 'in_progress', 'resolved', 'rejected'],
            array_map(fn (ReportStatus $s): string => $s->value, ReportStatus::cases()),
        );
    }

    public function test_open_statuses_are_the_non_final_ones(): void
    {
        $this->assertSame(
            [ReportStatus::Submitted, ReportStatus::Accepted, ReportStatus::Assigned, ReportStatus::InProgress],
            ReportStatus::open(),
        );
        foreach (ReportStatus::open() as $status) {
            $this->assertFalse($status->isFinal());
        }
    }
}
