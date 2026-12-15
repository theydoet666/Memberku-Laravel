<?php

namespace App\Domain\Tenant\Enums;

enum Permission: string
{
    case BusinessView = 'business.view';
    case BusinessUpdate = 'business.update';

    case StaffView = 'staff.view';
    case StaffManage = 'staff.manage';

    case CustomerView = 'customer.view';
    case CustomerManage = 'customer.manage';

    case MembershipView = 'membership.view';
    case MembershipManage = 'membership.manage';

    case LoyaltyView = 'loyalty.view';
    case LoyaltyManage = 'loyalty.manage';

    case TransactionView = 'transaction.view';
    case TransactionCreate = 'transaction.create';
    case TransactionVoid = 'transaction.void';

    case RewardView = 'reward.view';
    case RewardManage = 'reward.manage';
    case RewardRedeem = 'reward.redeem';

    case ReportView = 'report.view';
    case ReportExport = 'report.export';

    case SettingView = 'setting.view';
    case SettingManage = 'setting.manage';

    case AuditView = 'audit.view';
    case BillingView = 'billing.view';

    public function label(): string
    {
        return match ($this) {
            self::BusinessView => 'Melihat usaha',
            self::BusinessUpdate => 'Mengubah profil usaha',
            self::StaffView => 'Melihat staff',
            self::StaffManage => 'Mengelola staff dan role',
            self::CustomerView => 'Melihat customer',
            self::CustomerManage => 'Mengelola customer',
            self::MembershipView => 'Melihat membership',
            self::MembershipManage => 'Mengelola membership',
            self::LoyaltyView => 'Melihat program loyalitas',
            self::LoyaltyManage => 'Mengelola program loyalitas',
            self::TransactionView => 'Melihat transaksi',
            self::TransactionCreate => 'Mencatat transaksi',
            self::TransactionVoid => 'Void atau reversal transaksi',
            self::RewardView => 'Melihat reward',
            self::RewardManage => 'Mengelola reward',
            self::RewardRedeem => 'Memproses penukaran reward',
            self::ReportView => 'Melihat laporan',
            self::ReportExport => 'Export laporan',
            self::SettingView => 'Melihat pengaturan',
            self::SettingManage => 'Mengubah pengaturan usaha',
            self::AuditView => 'Melihat audit log',
            self::BillingView => 'Melihat langganan dan kuota',
        };
    }
}
