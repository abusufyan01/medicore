<?php

declare(strict_types=1);

namespace App\Modules\Billing\Policies;

use App\Modules\Access\Policies\BasePolicy;
use App\Modules\Auth\Models\User;
use App\Modules\Billing\Models\Invoice;

class InvoicePolicy extends BasePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'invoices.view');
    }

    public function view(User $user, Invoice $invoice): bool
    {
        if (! $this->allows($user, 'invoices.view')) {
            return false;
        }

        if ($this->isAdmin($user) || $user->hasRole('accountant') || $user->hasRole('receptionist')) {
            return true;
        }

        if ($user->hasRole('patient')) {
            return $invoice->patient->user_id === $user->id;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'invoices.create');
    }

    public function update(User $user, Invoice $invoice): bool
    {
        if (! $this->allows($user, 'invoices.update')) {
            return false;
        }

        return $this->isAdmin($user) || $user->hasRole('accountant') || $user->hasRole('receptionist');
    }

    public function issue(User $user, Invoice $invoice): bool
    {
        if (! $this->allows($user, 'invoices.issue')) {
            return false;
        }

        return $this->isAdmin($user) || $user->hasRole('accountant') || $user->hasRole('receptionist');
    }

    public function cancel(User $user, Invoice $invoice): bool
    {
        if (! $this->allows($user, 'invoices.cancel')) {
            return false;
        }

        return $this->isAdmin($user) || $user->hasRole('accountant');
    }

    public function recordPayment(User $user, Invoice $invoice): bool
    {
        if (! $this->allows($user, 'payments.create')) {
            return false;
        }

        return $this->isAdmin($user) || $user->hasRole('accountant') || $user->hasRole('receptionist');
    }
}
