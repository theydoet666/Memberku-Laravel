<?php

namespace App\Policies;

use App\Domain\Tenant\Enums\Permission;
use App\Models\Business;
use App\Models\User;

class BusinessPolicy
{
    public function view(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::BusinessView);
    }

    public function update(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::BusinessUpdate);
    }

    public function manageStaff(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::StaffManage);
    }

    public function viewCustomers(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::CustomerView);
    }

    public function manageCustomers(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::CustomerManage);
    }

    public function viewMemberships(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::MembershipView);
    }

    public function manageMemberships(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::MembershipManage);
    }

    public function viewAudit(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::AuditView);
    }

    public function viewReports(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::ReportView);
    }

    public function exportReports(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::ReportExport);
    }

    public function viewLoyalty(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::LoyaltyView);
    }

    public function manageLoyalty(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::LoyaltyManage);
    }

    public function viewTransactions(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::TransactionView);
    }

    public function createTransaction(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::TransactionCreate);
    }

    public function voidTransaction(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::TransactionVoid);
    }

    public function viewRewards(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::RewardView);
    }

    public function manageRewards(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::RewardManage);
    }

    public function redeemRewards(User $user, Business $business): bool
    {
        return $user->hasBusinessPermission($business, Permission::RewardRedeem)
            || $user->hasBusinessPermission($business, Permission::RewardManage);
    }
}
