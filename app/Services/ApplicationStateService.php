<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use InvalidArgumentException;

/**
 * Application State Machine
 *
 * Validates state transitions for job applications.
 *
 * Allowed transitions:
 *   PENDING     → REVIEWING, WITHDRAWN
 *   REVIEWING   → SHORTLISTED, REJECTED, WITHDRAWN
 *   SHORTLISTED → ACCEPTED, REJECTED, WITHDRAWN
 *   ACCEPTED    → (none – terminal)
 *   REJECTED    → (none – terminal)
 *   WITHDRAWN   → (none – terminal)
 */
class ApplicationStateService
{
    private static array $transitions = [
        ApplicationStatus::Pending->value     => [
            ApplicationStatus::Reviewing->value,
            ApplicationStatus::Withdrawn->value,
        ],
        ApplicationStatus::Reviewing->value   => [
            ApplicationStatus::Shortlisted->value,
            ApplicationStatus::Rejected->value,
            ApplicationStatus::Withdrawn->value,
        ],
        ApplicationStatus::Shortlisted->value => [
            ApplicationStatus::Accepted->value,
            ApplicationStatus::Rejected->value,
            ApplicationStatus::Withdrawn->value,
        ],
        ApplicationStatus::Accepted->value    => [],
        ApplicationStatus::Rejected->value    => [],
        ApplicationStatus::Withdrawn->value   => [],
    ];

    /**
     * Check if a transition is allowed.
     */
    public static function canTransition(ApplicationStatus $from, ApplicationStatus $to): bool
    {
        return in_array($to->value, self::$transitions[$from->value] ?? [], true);
    }

    /**
     * Transition the application to a new status.
     *
     * @throws InvalidArgumentException if transition is not allowed.
     */
    public static function transition(Application $application, ApplicationStatus $to): void
    {
        $from = $application->status;

        if (! self::canTransition($from, $to)) {
            throw new InvalidArgumentException(
                "Cannot transition from '{$from->value}' to '{$to->value}'."
            );
        }

        $timestamps = [
            ApplicationStatus::Reviewing->value   => 'reviewed_at',
            ApplicationStatus::Shortlisted->value => 'shortlisted_at',
            ApplicationStatus::Rejected->value    => 'rejected_at',
            ApplicationStatus::Accepted->value    => 'accepted_at',
            ApplicationStatus::Withdrawn->value   => 'withdrawn_at',
        ];

        $data = ['status' => $to];

        if (isset($timestamps[$to->value])) {
            $data[$timestamps[$to->value]] = now();
        }

        $application->update($data);
    }
}