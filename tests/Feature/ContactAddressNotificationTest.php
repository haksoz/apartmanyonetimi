<?php

namespace Tests\Feature;

use App\Models\Apartment;
use App\Models\User;
use App\Support\HeaderNotifications;
use App\Support\Paytr\PayerContact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactAddressNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_without_buildings_see_the_address_notice_for_blank_addresses(): void
    {
        foreach ([null, '', '   '] as $address) {
            $user = User::factory()->withMembershipDocuments()->withPaymentContact()
                ->create(['role' => 'user', 'address' => $address]);
            $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk()
                ->assertSee('Bildirimler, 1 bildirim')->assertSee('İletişim adresinizi tamamlayın')
                ->assertSee('Adresi tamamla')
                ->assertSee(e(route('profile.edit', ['complete' => 'address']).'#address'), false);
        }
        $this->assertDatabaseCount('apartments', 0);
    }

    public function test_notice_links_to_address_and_disappears_after_profile_completion_without_changing_billing_address(): void
    {
        $user = User::factory()->withMembershipDocuments()->withPaymentContact()->create(['address' => null]);
        $profile = $user->billingProfiles()->create(['label' => 'Şirket faturası', 'party_type' => 'corporate',
            'legal_name' => 'Test Şirketi', 'address' => 'FATURA-ADRESI', 'is_active' => true]);
        $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk()->assertSee('İletişim adresinizi tamamlayın');
        $this->get(route('profile.edit', ['complete' => 'address']))->assertOk()
            ->assertSee('aria-describedby="contact-address-help"  autofocus', false)
            ->assertSee('Fatura adresi, fatura profilinizde ayrıca saklanır.');
        $this->patch(route('profile.update'), ['name' => $user->name, 'phone' => $user->phone,
            'address' => 'ILETISIM-ADRESI'])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
        $this->get(route('subscriber.dashboard'))->assertOk()->assertDontSee('İletişim adresinizi tamamlayın')
            ->assertSee('Şu anda bildiriminiz yok.');
        $this->assertSame('ILETISIM-ADRESI', $user->fresh()->address);
        $this->assertSame('FATURA-ADRESI', $profile->fresh()->address);
        $this->assertSame([], PayerContact::fieldsToComplete($user->fresh()));
    }

    public function test_notice_is_not_hidden_by_unfinished_setup_or_lack_of_management_permission(): void
    {
        $user = User::factory()->withMembershipDocuments()->create(['address' => null]);
        $apartment = Apartment::factory()->forUser($user)->create(['setup_completed_at' => null]);
        $apartment->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
        $notifications = app(HeaderNotifications::class);
        foreach ([false, true] as $canManage) {
            $notices = $notifications->forUser($user, $apartment, $canManage);
            $this->assertCount(1, $notices);
            $this->assertSame('Adresi tamamla', $notices[0]['action']);
            $this->assertArrayNotHasKey('dismissal', $notices[0]);
        }
    }

    public function test_complete_profiles_and_internal_management_accounts_do_not_get_an_address_notice(): void
    {
        $member = User::factory()->withPaymentContact()->create();
        $notifications = app(HeaderNotifications::class);
        $this->assertSame([], $notifications->forUser($member, null, false));
        foreach (User::adminRoles() as $role) {
            $admin = User::factory()->create(['role' => $role, 'address' => null]);
            $this->assertSame([], $notifications->forUser($admin, null, false));
        }
    }
}
