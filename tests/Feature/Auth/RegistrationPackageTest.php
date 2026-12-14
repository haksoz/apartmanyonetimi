<?php

namespace Tests\Feature\Auth;

use App\Models\Package;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationPackageTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_page_does_not_list_packages(): void
    {
        $package = Package::factory()->create(['is_active' => true, 'name' => 'Deneme Paketi']);

        $this->get(route('register'))
            ->assertOk()
            ->assertDontSee('name="address"', false)
            ->assertDontSee($package->name);
    }

    public function test_registration_requires_phone_without_requiring_address(): void
    {
        $this->withSession(['register_challenge' => ['a' => 2, 'b' => 3, 'sum' => 5, 'opened_at' => now()->subSeconds(10)->timestamp]])
            ->post(route('register'), ['name' => 'Yeni müşteri', 'email' => 'new@example.com',
                'password' => 'password123', 'password_confirmation' => 'password123', 'human_answer' => 5,
                'accept_membership' => 1, 'accept_privacy' => 1])->assertSessionHasErrors('phone')
            ->assertSessionDoesntHaveErrors('address');
        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_registration_does_not_create_a_subscription(): void
    {
        $response = $this->withSession([
            'register_challenge' => [
                'a' => 2,
                'b' => 3,
                'sum' => 5,
                'opened_at' => now()->subSeconds(10)->timestamp,
            ],
        ])->post(route('register'), [
            'name' => 'Test Manager',
            'email' => 'manager@example.com',
            'phone' => '5551234567',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'human_answer' => 5,
            'accept_membership' => '1',
            'accept_privacy' => '1',
        ]);

        $response->assertRedirect(route('subscriber.dashboard'));

        $this->assertDatabaseHas('users', [
            'email' => 'manager@example.com',
            'phone' => '5551234567',
            'address' => null,
            'role' => 'manager',
        ]);

        $this->assertDatabaseCount('user_subscriptions', 0);
        $this->assertDatabaseHas('user_quota_overrides', [
            'user_id' => \App\Models\User::query()->where('email', 'manager@example.com')->value('id'),
            'max_apartments' => 1,
        ]);

        $user = \App\Models\User::query()->where('email', 'manager@example.com')->firstOrFail();
        $this->assertSame(['address'], \App\Support\Paytr\PayerContact::fieldsToComplete($user));
        $this->patch(route('profile.update'), [
            'name' => $user->name, 'phone' => $user->phone, 'address' => 'Sonradan eklenen adres',
        ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
        $this->assertSame('Sonradan eklenen adres', $user->fresh()->address);
        $this->assertSame([], \App\Support\Paytr\PayerContact::fieldsToComplete($user->fresh()));
    }

    public function test_registration_rejects_array_email_and_oversized_multibyte_password(): void
    {
        $password = str_repeat('ş', 37);

        $this->from(route('register'))->post(route('register'), [
            'name' => 'Test Manager',
            'email' => ['manager@example.com'],
            'phone' => '0555123456',
            'address' => 'Test adresi',
            'password' => $password,
            'password_confirmation' => $password,
            'human_answer' => 3,
            'accept_membership' => 'no',
        ])->assertRedirect(route('register'))
            ->assertSessionHasErrors(['email', 'phone', 'password', 'human_answer', 'accept_membership', 'accept_privacy'])
            ->assertSessionHasErrors(['email' => 'Geçerli bir e-posta adresi girin.'])
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('name="email" maxlength="100" type="email" value=""', false)
            ->assertDontSee('name="accept_membership" value="1" class="mt-0.5" checked', false);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_wrong_security_answer_preserves_contact_details_and_consents(): void
    {
        $this->withSession([
            'register_challenge' => ['a' => 2, 'b' => 3, 'sum' => 5, 'opened_at' => now()->subSeconds(10)->timestamp],
        ])->from(route('register'))->post(route('register'), [
            'name' => 'Test Manager',
            'email' => 'manager@example.com',
            'phone' => '5551234567',
            'address' => 'Test adresi',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'human_answer' => 6,
            'accept_membership' => '1',
            'accept_privacy' => '1',
        ])->assertRedirect(route('register'))
            ->assertSessionHasErrors('human_answer')
            ->assertSessionHasInput('phone', '5551234567')
            ->assertSessionMissing('_old_input.address')
            ->assertSessionHasInput('accept_membership', '1')
            ->assertSessionHasInput('accept_privacy', '1')
            ->assertSessionMissing('_old_input.human_answer')
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');

        $this->assertDatabaseCount('users', 0);
    }
}
