<?php

namespace App\Domain\Tenant\Enums;

enum BusinessRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Manager => 'Manager',
            self::Staff => 'Staff',
        };
    }

    /**
     * Permission matrix for tenant roles.
     *
     * Roles are scoped per business. There is no global tenant role.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => Permission::cases(),
            self::Manager => [
                Permission::BusinessView,
                Permission::StaffView,
                Permission::CustomerView,
                Permission::CustomerManage,
                Permission::MembershipView,
                Permission::MembershipManage,
                Permission::LoyaltyView,
                Permission::LoyaltyManage,
                Permission::TransactionView,
                Permission::TransactionCreate,
                Permission::TransactionVoid,
                Permission::RewardView,
                Permission::RewardManage,
                Permission::RewardRedeem,
                Permission::ReportView,
                Permission::ReportExport,
                Permission::SettingView,
                Permission::AuditView,
                Permission::BillingView,
            ],
            self::Staff => [
                Permission::BusinessView,
                Permission::StaffView,
                Permission::CustomerView,
                Permission::CustomerManage,
                Permission::MembershipView,
                Permission::MembershipManage,
                Permission::LoyaltyView,
                Permission::TransactionView,
                Permission::TransactionCreate,
                Permission::RewardView,
                Permission::RewardRedeem,
                Permission::SettingView,
            ],
        };
    }

    public function hasPermission(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * @return list<string>
     */
    public function permissionValues(): array
    {
        return array_map(
            static fn (Permission $permission): string => $permission->value,
            $this->permissions(),
        );
    }
}
