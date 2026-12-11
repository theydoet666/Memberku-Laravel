<?php

namespace App\Domain\Tenant;

use App\Domain\Tenant\Enums\BusinessUserStatus;
use App\Models\Business;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class BusinessContextResolver
{
    /**
     * Resolve the tenant context from an authenticated user and a business.
     *
     * The client's business_id is never trusted. Access is granted only when the
     * user has an active membership row for an active business.
     *
     * @throws AccessDeniedHttpException
     */
    public function resolve(User $user, Business $business): BusinessContext
    {
        if (! $business->isActive()) {
            throw new AccessDeniedHttpException('Usaha tidak dalam status aktif.');
        }

        $membership = $user->businessUsers()
            ->where('business_id', $business->getKey())
            ->where('status', BusinessUserStatus::Active->value)
            ->first();

        if ($membership === null) {
            throw new AccessDeniedHttpException('Anda tidak memiliki akses ke usaha ini.');
        }

        return new BusinessContext($business, $membership);
    }
}
