<?php

namespace Tests\Feature\Admin;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_and_close_public_registration(): void
    {
        config(['registration.enabled' => false]);
        $admin = User::factory()->admin()->create();
        $settings = route('admin.settings.registration.update');
        $registration = route('register');

        $this->get($registration)->assertForbidden();
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee($settings);
        $this->patch($settings, ['registration_enabled' => 1])->assertRedirect(route('admin.settings.index'));
        $this->assertDatabaseHas('system_settings', ['registration_enabled' => true]);
        auth()->forgetGuards();

        $this->get($registration)->assertOk();
        $this->get(route('landing'))->assertOk()->assertSee('href="'.$registration.'"', false);

        config(['registration.enabled' => true]);
        $this->actingAs($admin)->patch($settings, ['registration_enabled' => 0])->assertRedirect(route('admin.settings.index'));
        auth()->forgetGuards();

        $this->get($registration)->assertForbidden();
        $this->post($registration)->assertForbidden();
        $this->get(route('landing'))->assertOk()->assertDontSee('href="'.$registration.'"', false);
        $this->assertDatabaseHas('system_settings', ['registration_enabled' => false]);
    }

    public function test_customer_cannot_change_public_registration(): void
    {
        $this->actingAs(User::factory()->create())
            ->patch(route('admin.settings.registration.update'), ['registration_enabled' => 1])
            ->assertForbidden();

        $this->assertNull(SystemSetting::query()->value('registration_enabled'));
    }
}
