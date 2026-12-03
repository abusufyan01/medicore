<?php

declare(strict_types=1);

namespace App\Modules\Reports\Policies;

use App\Modules\Access\Policies\BasePolicy;
use App\Modules\Auth\Models\User;
use App\Modules\Reports\Models\ReportExport;

class ReportExportPolicy extends BasePolicy
{
    public function view(User $user, ReportExport $reportExport): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        return $reportExport->user_id === $user->id;
    }

    public function download(User $user, ReportExport $reportExport): bool
    {
        return $this->view($user, $reportExport);
    }
}
