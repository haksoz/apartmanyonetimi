<?php

namespace Database\Factories;

use App\Models\Package;
use App\Models\User;
use App\Models\UserSubscription;
use App\Support\LegalConsent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => 'manager',
            'activated_at' => now(),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => 'admin',
        ]);
    }

    public function withBankTransfer(): static
    {
        return $this->state(fn () => ['bank_transfer_allowed' => true]);
    }

    public function withPaymentContact(): static
    {
        return $this->state(fn () => ['phone' => '5551234567', 'address' => 'Test Mahallesi, Test Sokak No: 1']);
    }

    public function withMembershipDocuments(): static
    {
        return $this->afterCreating(function (User $user) {
            $consent = app(LegalConsent::class);
            $request = Request::create('/');
            $consent->recordMembership($user, $request);
            $consent->recordPrivacy($user, $request);
        });
    }

    public function withSubscription(?Package $package = null, string $period = 'monthly'): static
    {
        return $this->afterCreating(function (User $user) use ($package, $period) {
            $package ??= Package::factory()->create();

            UserSubscription::factory()->create([
                'user_id' => $user->id,
                'package_id' => $package->id,
                'period' => $period,
                'price' => $period === 'yearly' ? $package->yearly_price : $package->monthly_price,
            ]);
        });
    }

    public function withApartmentQuota(int $max): static
    {
        return $this->afterCreating(function (User $user) use ($max) {
            $user->quotaOverride()->create(['max_apartments' => $max]);
        });
    }
}
