<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    public function viewAny(?User $user): bool
    {
        return true; // public
    }

    public function view(?User $user, Company $company): bool
    {
        return true; // public
    }

    public function create(User $user): bool
    {
        return $user->isCompany() && ! $user->isSuspended();
    }

    public function update(User $user, Company $company): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isCompany()
            && $company->user_id === $user->id
            && ! $user->isSuspended();
    }

    public function delete(User $user, Company $company): bool
    {
        return $user->isAdmin();
    }

    public function approve(User $user, Company $company): bool
    {
        return $user->isAdmin();
    }

    public function reject(User $user, Company $company): bool
    {
        return $user->isAdmin();
    }

    public function suspend(User $user, Company $company): bool
    {
        return $user->isAdmin();
    }
}