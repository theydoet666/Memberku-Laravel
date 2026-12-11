<?php

use App\Domain\Audit\ActivityLogger;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;

new class extends Component {
    public string $name = '';
    public string $email = '';
    public ?string $phone = null;

    public ?string $birth_date = null;
    public ?string $gender = null;
    public ?string $address = null;
    public bool $marketing_consent = false;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $user = Auth::user();
        $profile = $user->customerProfile;

        $this->name = $user->name;
        $this->email = $user->email;
        $this->phone = $user->phone;
        $this->birth_date = $profile?->birth_date?->toDateString();
        $this->gender = $profile?->gender;
        $this->address = $profile?->address;
        $this->marketing_consent = $profile?->marketing_consent_at !== null;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(ActivityLogger $logger): void
    {
        $user = Auth::user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],

            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($user->id)
            ],

            'phone' => ['nullable', 'string', 'max:32'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['nullable', 'string', 'in:male,female,other,prefer_not_to_say'],
            'address' => ['nullable', 'string', 'max:500'],
            'marketing_consent' => ['boolean'],
        ]);

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $profile = $user->customerProfile()->firstOrCreate();

        $profile->update([
            'birth_date' => $validated['birth_date'] ?: null,
            'gender' => $validated['gender'],
            'address' => $validated['address'],
            'marketing_consent_at' => $validated['marketing_consent']
                ? ($profile->marketing_consent_at ?? now())
                : null,
        ]);

        $logger->log('customer.profile_updated', $user, null, $profile, [
            'fields' => ['birth_date', 'gender', 'address', 'marketing_consent'],
        ]);

        $this->dispatch('profile-updated', name: $user->name);
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-settings.layout heading="Profile" subheading="Update your name, email address and customer details">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" label="{{ __('Name') }}" type="text" name="name" required autofocus autocomplete="name" />

            <flux:input wire:model="phone" label="{{ __('Phone number') }}" type="tel" name="phone" autocomplete="tel" />

            <div>
                <flux:input wire:model="email" label="{{ __('Email') }}" type="email" name="email" required autocomplete="email" />

                @if (auth()->user() instanceof \Illuminate\Contracts\Auth\MustVerifyEmail &&! auth()->user()->hasVerifiedEmail())
                    <div>
                        <p class="mt-2 text-sm text-gray-800">
                            {{ __('Your email address is unverified.') }}

                            <button
                                wire:click.prevent="resendVerificationNotification"
                                class="rounded-md text-sm text-gray-600 underline hover:text-gray-900 focus:outline-hidden focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                            >
                                {{ __('Click here to re-send the verification email.') }}
                            </button>
                        </p>

                        @if (session('status') === 'verification-link-sent')
                            <p class="mt-2 text-sm font-medium text-green-600">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </p>
                        @endif
                    </div>
                @endif
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="birth_date" label="{{ __('Birth date') }}" type="date" name="birth_date" />
                <flux:select wire:model="gender" label="{{ __('Gender') }}">
                    <flux:select.option value="">—</flux:select.option>
                    <flux:select.option value="male">Male</flux:select.option>
                    <flux:select.option value="female">Female</flux:select.option>
                    <flux:select.option value="other">Other</flux:select.option>
                    <flux:select.option value="prefer_not_to_say">Prefer not to say</flux:select.option>
                </flux:select>
            </div>

            <flux:textarea wire:model="address" label="{{ __('Address') }}" rows="2" />

            <flux:checkbox wire:model="marketing_consent" label="{{ __('Receive marketing updates from businesses you join') }}" />

            <div class="flex items-center gap-4">
                <div class="flex items-center justify-end">
                    <flux:button variant="primary" type="submit" class="w-full">{{ __('Save') }}</flux:button>
                </div>

                <x-action-message class="me-3" on="profile-updated">
                    {{ __('Saved.') }}
                </x-action-message>
            </div>
        </form>

        <livewire:settings.delete-user-form />
    </x-settings.layout>
</section>
