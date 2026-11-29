<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Modules\Access\Policies\BasePolicy;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Expense;

class ExpensePolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return ($this->isAdmin($user) || $user->hasRole('accountant'))
            && $this->allows($user, 'expenses.view');
    }

    public function view(User $user, Expense $expense): bool
    {
        return ($this->isAdmin($user) || $user->hasRole('accountant'))
            && $this->allows($user, 'expenses.view');
    }

    public function create(User $user): bool
    {
        return ($this->isAdmin($user) || $user->hasRole('accountant'))
            && $this->allows($user, 'expenses.manage');
    }

    public function update(User $user, Expense $expense): bool
    {
        return ($this->isAdmin($user) || $user->hasRole('accountant'))
            && $this->allows($user, 'expenses.manage');
    }

    public function void(User $user, Expense $expense): bool
    {
        return ($this->isAdmin($user) || $user->hasRole('accountant'))
            && $this->allows($user, 'expenses.manage');
    }
}
