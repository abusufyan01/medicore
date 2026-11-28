<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Modules\Access\Policies\BasePolicy;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Service;

class ServicePolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'services.view');
    }

    public function view(User $user, Service $service): bool
    {
        return $this->allows($user, 'services.view');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'services.manage');
    }

    public function update(User $user, Service $service): bool
    {
        return $this->allows($user, 'services.manage');
    }

    public function delete(User $user, Service $service): bool
    {
        return $this->allows($user, 'services.manage');
    }
}
