<?php

declare(strict_types=1);

namespace App\Modules\Consultations\Policies;

use App\Modules\Access\Policies\BasePolicy;
use App\Modules\Auth\Models\User;
use App\Modules\Consultations\Models\Medicine;

class MedicinePolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'medicines.view');
    }

    public function view(User $user, Medicine $medicine): bool
    {
        return $this->allows($user, 'medicines.view');
    }

    public function create(User $user): bool
    {
        return $this->isAdmin($user) && $this->allows($user, 'medicines.manage');
    }

    public function update(User $user, Medicine $medicine): bool
    {
        return $this->isAdmin($user) && $this->allows($user, 'medicines.manage');
    }

    public function delete(User $user, Medicine $medicine): bool
    {
        return $this->isAdmin($user) && $this->allows($user, 'medicines.manage');
    }
}
