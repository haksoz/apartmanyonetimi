<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Apartment;
use App\Models\BillingProfile;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriberPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_manager_with_creation_room_gets_the_first_apartment_prompt(): void
    {
        $user = User::factory()->withApartmentQuota(1)->create();

        $consent = app(\App\Support\LegalConsent::class);
        $consent->recordMembership($user, request());
        $consent->recordPrivacy($user, request());

        $this->actingAs($user)->get(route('subscriber.dashboard'))
            ->assertOk()
            ->assertSee('id="first-apartment-setup"', false)
            ->assertSee('İlk apartmanınızı oluşturun')
            ->assertSee('Kurulumda sizi neler bekliyor?')
            ->assertSeeText('1 apartman')
            ->assertSee(route('subscriber.apartments.create'), false);
    }

    public function test_user_with_explicit_creation_room_also_gets_the_prompt(): void
    {
        $user = User::factory()->withApartmentQuota(3)->create(['role' => 'user']);

        $consent = app(\App\Support\LegalConsent::class);
        $consent->recordMembership($user, request());
        $consent->recordPrivacy($user, request());

        $this->actingAs($user)->get(route('subscriber.dashboard'))
            ->assertOk()
            ->assertSee('id="first-apartment-setup"', false)
            ->assertSeeText('3 apartman');
    }

    public function test_manager_without_a_defined_limit_does_not_get_the_prompt(): void
    {
        $user = User::factory()->create();

        $consent = app(\App\Support\LegalConsent::class);
        $consent->recordMembership($user, request());
        $consent->recordPrivacy($user, request());

        $this->actingAs($user)->get(route('subscriber.dashboard'))
            ->assertOk()
            ->assertDontSee('id="first-apartment-setup"', false);
    }

    public function test_missing_consents_are_requested_before_the_first_apartment_prompt(): void
    {
        $user = User::factory()->withApartmentQuota(1)->create();
        $url = route('subscriber.dashboard');

        $this->actingAs($user)->get($url)->assertOk()
            ->assertSee('id="legal-consent-prompt"', false)
            ->assertDontSee('id="first-apartment-setup"', false);

        $this->from($url)->post(route('legal.membership.accept.store'), [
            'accept_membership' => 1,
        ])->assertSessionHasErrors('accept_privacy');

        $this->get($url)->assertOk()
            ->assertSee('id="legal-consent-prompt"', false)
            ->assertDontSee('id="first-apartment-setup"', false);

        app(\App\Support\LegalConsent::class)->recordMembership($user, request());
        $this->get($url)->assertOk()
            ->assertSee('id="legal-consent-prompt"', false)
            ->assertDontSee('id="first-apartment-setup"', false);

        $this->from($url)->post(route('legal.membership.accept.store'), [
            'accept_privacy' => 1,
        ])->assertRedirect($url)->assertSessionHasNoErrors();

        $this->get($url)->assertOk()
            ->assertDontSee('id="legal-consent-prompt"', false)
            ->assertSee('id="first-apartment-setup"', false);
    }
    public function test_resident_with_creation_room_is_not_prompted_to_create_an_apartment(): void
    {
        $user = User::factory()->withApartmentQuota(1)->create(['role' => 'user']);
        $this->residence($user, 'Mevcut Daire', '1');

        $this->actingAs($user)->get(route('subscriber.dashboard'))
            ->assertOk()
            ->assertSee('Dairelerim')
            ->assertDontSee('id="first-apartment-setup"', false);
    }

    public function test_first_apartment_prompt_requires_creation_permission(): void
    {
        foreach ([
            User::factory()->withApartmentQuota(0)->create(),
            User::factory()->create(['role' => 'user']),
        ] as $user) {
            $this->actingAs($user)->get(route('subscriber.dashboard'))
                ->assertOk()
                ->assertDontSee('id="first-apartment-setup"', false)
                ->assertSee(route('profile.edit').'#apartment-management', false)
                ->assertDontSee('Yeni Apartman Oluştur');
        }
    }

    public function test_existing_managed_apartment_does_not_get_the_first_apartment_prompt(): void
    {
        $user = User::factory()->withApartmentQuota(1)->create();
        $apartment = Apartment::factory()->forUser($user)->create([
            'is_active' => true,
            'setup_completed_at' => now(),
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);

        $this->actingAs($user)->get(route('subscriber.dashboard'))
            ->assertOk()
            ->assertDontSee('id="first-apartment-setup"', false)
            ->assertSee(route('pricing').'#coklu-apartman-yonetimi', false)
            ->assertSee('500 TL')
            ->assertSee('5.000 TL')
            ->assertDontSee('id="apartment-quota-request-dialog"', false);
    }

    public function test_resumable_setup_is_listed_first_with_the_next_step_and_apartment_code(): void
    {
        $user = User::factory()->withApartmentQuota(3)->create();
        $ready = Apartment::factory()->forUser($user)->create(['name' => 'A Blok', 'setup_completed_at' => now()]);
        $unfinished = Apartment::factory()->forUser($user)->create([
            'name' => 'Z Blok',
            'code' => 'W74G',
            'setup_completed_at' => null,
            'setup_manager_completed_at' => now(),
        ]);
        foreach ([$ready, $unfinished] as $apartment) {
            $apartment->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
        }

        $this->actingAs($user)->get(route('subscriber.dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['Z Blok', 'W74G', '3/5 — Kasa oluşturma', 'Kuruluma Devam Et', 'A Blok', 'Apartmanı Yönet'])
            ->assertSee('1 apartman daha oluşturabilirsiniz.')
            ->assertSee('2 / 3')
            ->assertDontSee('Taslak fiyatlar')
            ->assertDontSee('Abonelik hakkında bilgi alın')
            ->assertSee(route('subscriber.apartments.show', $ready), false);

        $this->get(route('subscriber.apartments.show', $unfinished))
            ->assertOk()
            ->assertSee('W74G')
            ->assertSee('Kuruluma Devam Et')
            ->assertSee('3/5 — Kasa oluşturma')
            ->assertSee('Abonelik ve kullanım');

        $this->get(route('subscriber.apartments.show', $ready))
            ->assertOk()
            ->assertSee('Apartmanı Yönet')
            ->assertDontSee('Kuruluma Devam Et');

        $this->post(route('subscriber.apartment.update'), ['apartment_id' => $unfinished->id])
            ->assertRedirect(route('apartments.wizard.cash-box', $unfinished));
    }

    public function test_two_residences_are_cards_under_one_heading(): void
    {
        $member = User::factory()->create(['role' => 'user']);
        $this->residence($member, 'Eyup Apartmani', '1');
        $this->residence($member, 'Camlik Apartmani', '4');

        $this->actingAs($member)
            ->get(route('subscriber.dashboard'))
            ->assertOk()
            ->assertSee('Dairelerim')
            ->assertSee('Eyup Apartmani')
            ->assertSee('Camlik Apartmani')
            ->assertSee('Daire 01')
            ->assertSee('Daire 04')
            ->assertSee('Kat Maliki')
            ->assertDontSee('Yönettiğim apartman')
            ->assertDontSee('Yeni Apartman Oluştur')
            ->assertDontSee('id="first-apartment-setup"', false)
            ->assertDontSee('sidebar-text">Siparişlerim', false)
            ->assertSee('sidebar-text">Abone Paneli', false)
            ->assertSee('sidebar-text">Hesabım', false);
    }

    public function test_own_order_history_keeps_the_commerce_menu_after_management_ends(): void
    {
        $member = User::factory()->create(['role' => 'user']);

        $this->actingAs($member)
            ->get(route('subscriber.subscriptions.index'))
            ->assertForbidden();

        UserSubscription::factory()->create([
            'user_id' => $member->id,
            'is_active' => false,
            'status' => UserSubscription::STATUS_CANCELLED,
        ]);

        $this->actingAs($member)
            ->get(route('subscriber.dashboard'))
            ->assertOk()
            ->assertSee('sidebar-text">Siparişlerim', false)
            ->assertSee('sidebar-text">Fatura bilgilerim', false);

        $this->actingAs($member)
            ->get(route('subscriber.subscriptions.index'))
            ->assertOk();
    }

    public function test_a_billing_profile_keeps_the_commerce_menu(): void
    {
        $member = User::factory()->create(['role' => 'user']);
        BillingProfile::query()->create([
            'user_id' => $member->id,
            'label' => 'Eski Fatura',
            'party_type' => BillingProfile::TYPE_INDIVIDUAL,
            'legal_name' => 'Eski Kisi',
            'identity_number' => '11111111111',
            'address' => 'Adres',
            'is_active' => false,
        ]);

        $this->actingAs($member)
            ->get(route('subscriber.billing-profiles.index'))
            ->assertOk()
            ->assertSee('Eski Fatura');
    }

    private function residence(User $member, string $building, string $unitNo): void
    {
        $manager = User::factory()->create();
        $apartment = Apartment::factory()->forUser($manager)->create([
            'name' => $building,
            'is_active' => true,
            'setup_completed_at' => now(),
        ]);
        $apartment->members()->attach($manager->id, ['role' => 'owner', 'is_active' => true]);
        $apartment->members()->attach($member->id, ['role' => 'member', 'is_active' => true]);
        $unit = Unit::create([
            'apartment_id' => $apartment->id,
            'unit_no' => $unitNo,
        ]);
        Account::create([
            'apartment_id' => $apartment->id,
            'unit_id' => $unit->id,
            'user_id' => $member->id,
            'type' => Account::TYPE_OWNER,
            'name' => $building.' Maliki',
            'is_active' => true,
        ]);
    }
}
