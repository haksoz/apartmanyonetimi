<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Paytr\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaytrTestAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['registration.enabled' => false, 'payments.card_enabled' => true, 'paytr.test_mode' => true,
            'paytr.allow_test_settlement' => true]);
    }

    public function test_signup_is_closed_on_get_and_post_and_public_links_are_hidden(): void
    {
        $this->get(route('register'))->assertForbidden()->assertSee('Yeni üyelikler geçici olarak kapalı');
        $this->get(route('register', ['package' => 'anything']))->assertForbidden();
        $this->post(route('register'), ['email' => 'new@example.com'])->assertForbidden();
        $this->assertDatabaseCount('users', 0);
        $this->get(route('landing'))->assertOk()->assertDontSee('href="'.route('register').'"', false);
        $this->get(route('pricing'))->assertOk()->assertDontSee('href="'.route('register').'"', false);
        $this->get(route('login'))->assertOk()->assertDontSee('Hesabınız yok mu?');
    }

    public function test_card_access_uses_customer_permission_and_environment_instead_of_email(): void
    {
        $user = User::factory()->create();
        $access = app(Access::class);
        $this->assertTrue($access->canStart($user));
        $this->assertTrue($access->canSettleTest());
        $this->assertFalse($access->canStart(null));

        $user->card_payment_allowed = false;
        $this->assertFalse($access->canStart($user));
        $user->card_payment_allowed = true;
        $user->deactivated_at = now();
        $this->assertFalse($access->canStart($user));
        $user->deactivated_at = null;

        app()->instance('env', 'production');
        $this->assertFalse($access->canStart($user));
        $this->assertFalse($access->canSettleTest());
        config(['paytr.test_mode' => false]);
        $this->assertTrue($access->canStart($user));
    }
}
