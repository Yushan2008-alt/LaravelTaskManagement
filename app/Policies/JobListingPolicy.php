<?php

namespace App\Policies;

use App\Models\JobListing;
use App\Models\User;

class JobListingPolicy
{
    public function viewAny(?User $user): bool
    {
        return true; // public listing
    }

public function view(?User $user, JobListing $jobListing): bool
    {
        return $jobListing->isPublished() || $user?->isAdmin() || $jobListing->user_id === $user?->id;
    }

    public function create(User $user): bool
    {
        return $user->isCompany() && ! $user->isSuspended();
    }

    public function update(User $user, JobListing $jobListing): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isCompany()
            && $jobListing->user_id === $user->id
            && ! $user->isSuspended();
    }

    public function delete(User $user, JobListing $jobListing): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isCompany()
            && $jobListing->user_id === $user->id;
    }

    public function apply(User $user, JobListing $jobListing): bool
    {
        return $user->isJobSeeker()
            && ! $user->isSuspended()
            && $jobListing->status === \App\Enums\JobStatus::Published;
    }

    public function publish(User $user, JobListing $jobListing): bool
    {
        return $user->isCompany()
            && $jobListing->user_id === $user->id
            && ! $user->isSuspended();
    }

    public function close(User $user, JobListing $jobListing): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isCompany() && $jobListing->user_id === $user->id;
    }
}