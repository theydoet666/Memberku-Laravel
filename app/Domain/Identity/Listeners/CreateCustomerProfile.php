<?php

namespace App\Domain\Identity\Listeners;

use App\Models\CustomerProfile;
use Illuminate\Auth\Events\Registered;

class CreateCustomerProfile
{
    public function handle(Registered $event): void
    {
        if (! $event->user->customerProfile()->exists()) {
            $event->user->customerProfile()->save(new CustomerProfile);
        }
    }
}
