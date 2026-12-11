<?php

namespace App\Domain\Tenant;

use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use App\Models\BusinessUser;
use Illuminate\Database\Eloquent\Model;

class BusinessContext
{
    public function __construct(
        public readonly Business $business,
        public readonly BusinessUser $membership,
    ) {}

    public function can(Permission $permission): bool
    {
        return $this->membership->hasPermission($permission);
    }

    /**
     * Guard against IDOR: a tenant-owned model must belong to the active business.
     */
    public function owns(Model $model): bool
    {
        $businessId = $model->getAttribute('business_id');

        return $businessId !== null && (int) $businessId === (int) $this->business->getKey();
    }
}
