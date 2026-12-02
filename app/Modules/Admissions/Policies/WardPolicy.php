<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Policies;

use App\Modules\Access\Policies\BasePolicy;
use App\Modules\Admissions\Models\Ward;
use App\Modules\Auth\Models\User;

class WardPolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'wards.view');
    }

    public function view(User $user, Ward $ward): bool
    {
        return $this->allows($user, 'wards.view');
    }

    public function create(User $user): bool
    {
        return $this->isAdmin($user) && $this->allows($user, 'wards.manage');
    }

    public function update(User $user, Ward $ward): bool
    {
        return $this->isAdmin($user) && $this->allows($user, 'wards.manage');
    }

    public function delete(User $user, Ward $ward): bool
    {
        return $this->isAdmin($user) && $this->allows($user, 'wards.manage');
    }
}
