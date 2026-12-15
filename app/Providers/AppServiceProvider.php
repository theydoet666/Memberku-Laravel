<?php

namespace App\Providers;

use App\Domain\Identity\Listeners\ActivateUserOnVerification;
use App\Domain\Identity\Listeners\CreateCustomerProfile;
use App\Domain\Identity\Listeners\LogSuccessfulLogin;
use App\Domain\Identity\Listeners\LogSuccessfulLogout;
use App\Domain\Platform\BusinessSubscriptionObserver;
use App\Models\Business;
use App\Models\BusinessSubscription;
use App\Models\BusinessUser;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyReward;
use App\Models\Membership;
use App\Models\Notification;
use App\Models\ReportExport;
use App\Models\RewardRedemption;
use App\Models\Transaction;
use App\Policies\BusinessPolicy;
use App\Policies\BusinessSubscriptionPolicy;
use App\Policies\BusinessUserPolicy;
use App\Policies\LoyaltyProgramPolicy;
use App\Policies\LoyaltyRewardPolicy;
use App\Policies\MembershipPolicy;
use App\Policies\NotificationPolicy;
use App\Policies\ReportExportPolicy;
use App\Policies\RewardRedemptionPolicy;
use App\Policies\TransactionPolicy;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('security.force_https') && $this->app->environment('production')) {
            URL::forceScheme('https');
        }

        Gate::policy(Business::class, BusinessPolicy::class);
        Gate::policy(BusinessSubscription::class, BusinessSubscriptionPolicy::class);
        Gate::policy(BusinessUser::class, BusinessUserPolicy::class);
        Gate::policy(LoyaltyProgram::class, LoyaltyProgramPolicy::class);
        Gate::policy(LoyaltyReward::class, LoyaltyRewardPolicy::class);
        Gate::policy(Membership::class, MembershipPolicy::class);
        Gate::policy(Notification::class, NotificationPolicy::class);
        Gate::policy(ReportExport::class, ReportExportPolicy::class);
        Gate::policy(RewardRedemption::class, RewardRedemptionPolicy::class);
        Gate::policy(Transaction::class, TransactionPolicy::class);

        // Volt page components do not expose their mount() signature to the
        // router, so "{business}" needs an explicit binding that respects the
        // model's slug route key. Controller routes keep using the same lookup.
        Route::model('business', Business::class);
        Route::model('subscription', BusinessSubscription::class);
        Route::model('membership', Membership::class);
        Route::model('transaction', Transaction::class);
        Route::model('program', LoyaltyProgram::class);
        Route::model('reward', LoyaltyReward::class);
        Route::model('redemption', RewardRedemption::class);
        Route::model('notification', Notification::class);
        Route::model('reportExport', ReportExport::class);

        Event::listen(Registered::class, CreateCustomerProfile::class);
        Event::listen(Verified::class, ActivateUserOnVerification::class);
        Event::listen(Login::class, LogSuccessfulLogin::class);
        Event::listen(Logout::class, LogSuccessfulLogout::class);

        Business::observe(BusinessSubscriptionObserver::class);
    }
}
