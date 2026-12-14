<?php

namespace App\Policies;

use App\Domain\Tenant\Enums\Permission;
use App\Models\ReportExport;
use App\Models\User;

class ReportExportPolicy
{
    public function view(User $user, ReportExport $export): bool
    {
        return $user->hasBusinessPermission($export->business, Permission::ReportView);
    }

    public function download(User $user, ReportExport $export): bool
    {
        return $user->hasBusinessPermission($export->business, Permission::ReportExport);
    }
}
