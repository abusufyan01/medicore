<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Policies;

use App\Modules\Access\Policies\BasePolicy;
use App\Modules\Admissions\Models\Bed;
use App\Modules\Auth\Models\User;

class BedPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'beds.view');
    }

    public function view(User $user, Bed $bed): bool
    {
        return $this->allows($user, 'beds.view');
    }

    public function create(User $user): bool
    {
        return $this->isAdmin($user) && $this->allows($user, 'beds.manage');
    }

    public function update(User $user, Bed $bed): bool
    {
        return $this->isAdmin($user) && $this->allows($user, 'beds.manage');
    }

    public function delete(User $user, Bed $bed): bool
    {
        return $this->isAdmin($user) && $this->allows($user, 'beds.manage');
    }
}
