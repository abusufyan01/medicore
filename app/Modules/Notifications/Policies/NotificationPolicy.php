<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Policies;

use App\Modules\Auth\Models\User;
use App\Modules\Notifications\Models\Notification;

class NotificationPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Notification $notification): bool
    {
        return $notification->user_id !== null && $notification->user_id === $user->id;
    }

    public function markRead(User $user, Notification $notification): bool
    {
        return $notification->user_id !== null && $notification->user_id === $user->id;
    }
}
