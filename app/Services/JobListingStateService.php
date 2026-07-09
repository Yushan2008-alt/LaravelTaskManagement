<?php

namespace App\Services;

use App\Enums\JobStatus;
use App\Models\JobListing;
use InvalidArgumentException;

/**
 * Job Listing State Machine
 *
 * Validates state transitions for job listings.
 */
class JobListingStateService
{
    private static function getTransitions(): array
    {
        return [
            JobStatus::Draft->value     => [
                JobStatus::Pending->value,
            ],
            JobStatus::Pending->value   => [
                JobStatus::Published->value,
                JobStatus::Rejected->value,
            ],
            JobStatus::Published->value => [
                JobStatus::Closed->value,
                JobStatus::Archived->value,
            ],
            JobStatus::Closed->value    => [
                JobStatus::Archived->value,
                JobStatus::Published->value,
            ],
            JobStatus::Archived->value  => [
                JobStatus::Published->value,
            ],
            JobStatus::Rejected->value  => [
                JobStatus::Draft->value,
            ],
        ];
    }

    /**
     * Check if a transition is allowed.
     */
    public static function canTransition(JobStatus $from, JobStatus $to): bool
    {
        $transitions = self::getTransitions();
        return in_array($to->value, $transitions[$from->value] ?? [], true);
    }

    /**
     * Transition the job listing to a new status.
     *
     * @throws InvalidArgumentException if transition is not allowed.
     */
    public static function transition(JobListing $jobListing, JobStatus $to, ?string $rejectionReason = null): void
    {
        $from = $jobListing->status;

        if (! self::canTransition($from, $to)) {
            throw new InvalidArgumentException(
                "Cannot transition job listing from '{$from->value}' to '{$to->value}'."
            );
        }

        $data = ['status' => $to];

        if ($to === JobStatus::Rejected) {
            $data['rejection_reason'] = $rejectionReason;
        }

        if ($to === JobStatus::Published && ! $jobListing->published_at) {
            $data['published_at'] = \now();
        }

        $jobListing->update($data);
    }
}