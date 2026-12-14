<?php

namespace App\Policies;

use App\Domain\Tenant\Enums\Permission;
use App\Models\Membership;
use App\Models\Transaction;
use App\Models\User;

class TransactionPolicy
{
    public function view(User $user, Transaction $transaction): bool
    {
        $membership = $transaction->membership;

        if ($membership !== null && (int) $membership->customer_id === (int) $user->getKey()) {
            return true;
        }

        return $user->hasBusinessPermission($transaction->business_id, Permission::TransactionView);
    }

    public function create(User $user, Transaction $transaction): bool
    {
        return $user->hasBusinessPermission($transaction->business_id, Permission::TransactionCreate);
    }

    public function void(User $user, Transaction $transaction): bool
    {
        return $user->hasBusinessPermission($transaction->business_id, Permission::TransactionVoid);
    }

    public function refund(User $user, Transaction $transaction): bool
    {
        return $user->hasBusinessPermission($transaction->business_id, Permission::TransactionVoid);
    }

    public function viewHistory(User $user, Membership $membership): bool
    {
        return (int) $membership->customer_id === (int) $user->getKey();
    }
}
