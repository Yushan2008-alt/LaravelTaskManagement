<?php

namespace App\Policies;

use App\Models\Application;
use App\Models\User;

class ApplicationPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Application $application): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        // Applicant can view their own application
        if ($application->user_id === $user->id) {
            return true;
        }

        // Employer can view applications to their job listings
        if ($user->isCompany()) {
            return $application->jobListing->user_id === $user->id;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->isJobSeeker() && ! $user->isSuspended();
    }

    public function update(User $user, Application $application): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        // Employer can update status of applications to their jobs
        if ($user->isCompany()) {
            return $application->jobListing->user_id === $user->id;
        }

        return false;
    }

    public function updateStatus(User $user, Application $application): bool
    {
        return $this->update($user, $application);
    }

    public function delete(User $user, Application $application): bool
    {
        return $user->isAdmin();
    }

    public function withdraw(User $user, Application $application): bool
    {
        return $application->user_id === $user->id
            && $application->canBeWithdrawn();
    }
}