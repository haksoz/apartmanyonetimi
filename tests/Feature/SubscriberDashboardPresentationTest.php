<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Apartment;
use App\Models\SubscriptionItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriberDashboardPresentationTest extends TestCase
{
    use RefreshDatabase;

    private function member(int $limit = 1): User
    {
        return User::factory()->withMembershipDocuments()->withBankTransfer()->withApartmentQuota($limit)->create();
    }

    private function building(User $user, string $name): Apartment
    {
        $apartment = Apartment::factory()->forUser($user)->create([
            'name' => $name, 'unit_count' => 10, 'setup_completed_at' => now(),
            'province' => 'İstanbul', 'district' => 'Kartal',
        ]);
        $apartment->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);

        return $apartment;
    }

    private function multi(User $user, array $attributes = []): UserSubscription
    {
        return UserSubscription::factory()->create(array_merge([
            'user_id' => $user->id, 'product_code' => UserSubscription::PRODUCT_MULTI_APARTMENT,
            'period' => 'yearly', 'started_at' => now()->subMonth(), 'expires_at' => now()->addMonths(11),
            'status' => UserSubscription::STATUS_ACTIVE, 'is_active' => true,
        ], $attributes));
    }

    private function paid(User $user, Apartment $apartment, $end, array $attributes = []): SubscriptionItem
    {
        $order = UserSubscription::factory()->create(['user_id' => $user->id, 'period' => 'monthly']);

        return SubscriptionItem::create(array_merge([
            'subscription_id' => $order->id, 'apartment_id' => $apartment->id,
            'apartment_name' => $apartment->name, 'unit_count' => 10, 'band_label' => '1–14 daire',
            'band_min_units' => 1, 'amount' => 150, 'currency' => 'TRY',
            'plan' => SubscriptionItem::PLAN_PAID, 'status' => SubscriptionItem::STATUS_ACTIVE,
            'started_at' => now()->subMonth(), 'expires_at' => $end,
        ], $attributes));
    }

    private function card($response, Apartment $apartment): string
    {
        preg_match('/<article data-apartment-card="'.$apartment->id.'".*?<\/article>/s', $response->getContent(), $matches);
        $this->assertNotEmpty($matches);

        return $matches[0];
    }

    public function test_zero_buildings_shows_capacity_product_and_empty_state_with_available_checkout(): void
    {
        $user = $this->member();
        $page = $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk()
            ->assertSeeInOrder(['Apartman Yönetim Hakkınız', '0 / 1', 'AidatCep Çoklu Apartman Yönetimi Aboneliği', 'Yönettiğim Apartmanlar'])
            ->assertSee('Henüz bir apartmanınız bulunmuyor.')
            ->assertSee('500 TL')->assertSee('5.000 TL')->assertSee('Fiyatlara KDV dahildir.')
            ->assertSee('Abonelik seçeneklerini incele')->assertSee('Aylık seç')->assertSee('Yıllık seç')
            ->assertDontSee('ilk apartmanınızı oluşturduktan sonra');
        $this->assertSame(1, substr_count($page->getContent(), 'id="multi-apartment-management-title"'));
        $this->get(route('subscriber.subscriptions.create', ['product' => UserSubscription::PRODUCT_MULTI_APARTMENT]))->assertOk();
        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    public function test_multi_subscription_with_no_buildings_shows_zero_of_five_and_active_details(): void
    {
        $user = $this->member();
        $order = $this->multi($user);
        $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk()->assertSee('0 / 5')
            ->assertSee('5 apartman daha ekleyebilirsiniz.')->assertSee('Aktif abonelik')->assertSee('Yıllık')
            ->assertSee($order->expires_at->format('d.m.Y'))->assertSee(route('subscriber.subscriptions.receipt', $order), false)
            ->assertDontSee('1 apartman ücretsiz yönetim hakkınız bulunuyor.');
    }

    public function test_capacity_excludes_residence_members_and_inactive_management_memberships(): void
    {
        $user = $this->member();
        $this->multi($user);
        for ($index = 1; $index <= 3; $index++) {
            $this->building($user, 'Yönetim '.$index);
        }
        $other = $this->member();
        foreach (['owner', 'tenant'] as $type) {
            $apartment = $this->building($other, 'Daire '.$type);
            $apartment->members()->attach($user->id, ['role' => 'member', 'is_active' => true]);
            $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
            Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
                'user_id' => $user->id, 'name' => 'Daire sakini', 'type' => $type, 'is_active' => true]);
        }
        $inactive = $this->building($user, 'Pasif yönetim');
        $inactive->members()->updateExistingPivot($user->id, ['is_active' => false]);
        $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk()->assertSee('3 / 5')
            ->assertSee('2 apartman daha ekleyebilirsiniz.')->assertSee('Dairelerim')
            ->assertViewHas('apartments', fn ($apartments) => $apartments->count() === 3)
            ->assertViewHas('residenceAccounts', fn ($accounts) => $accounts->count() === 2);
    }

    public function test_full_capacity_hides_create_link_and_preserves_quota_request(): void
    {
        $user = $this->member(5);
        for ($index = 1; $index <= 5; $index++) {
            $this->building($user, 'Yönetim '.$index);
        }
        $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk()->assertSee('5 / 5')
            ->assertSee('Apartman yönetim kapasiteniz dolu.')->assertSee('Ek apartman hakkı talep edin')
            ->assertDontSee('+ Apartman Ekle')->assertViewHas('canCreateApartment', false);
    }

    public function test_apartment_cards_independently_present_free_active_renewal_and_expired_states(): void
    {
        $user = $this->member(5);
        $free = $this->building($user, 'Ücretsiz Apartman');
        $active = $this->building($user, 'Aktif Apartman');
        $near = $this->building($user, 'Yenilenecek Apartman');
        $expired = $this->building($user, 'Süresi Dolmuş Apartman');
        $this->paid($user, $active, now()->addDays(20));
        $this->paid($user, $near, now()->addDays(3));
        $this->paid($user, $expired, now()->subDay());
        $response = $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk();
        $this->assertStringContainsString('AidatCep Apartman Yazılım Aboneliği', $this->card($response, $free));
        $this->assertStringContainsString('Aylık satın al', $this->card($response, $free));
        $this->assertStringContainsString('Kartal / İstanbul', $this->card($response, $free));
        $activeCard = $this->card($response, $active);
        $this->assertStringContainsString('Aboneliği Yenile', $activeCard);
        $this->assertStringNotContainsString('Aylık satın al', $activeCard);
        $this->assertStringNotContainsString('gün kaldı', $activeCard);
        $this->assertStringContainsString('3 gün kaldı', $this->card($response, $near));
        $this->assertStringContainsString('Yeni dönem mevcut abonelik bitişiniz', $this->card($response, $near));
        $this->assertStringContainsString('Ücretli aboneliğiniz sona erdi.', $this->card($response, $expired));
        $this->assertStringContainsString('Aboneliği Yeniden Başlat', $this->card($response, $expired));
        $this->assertStringContainsString('Apartmanı Yönet', $this->card($response, $expired));
        file_put_contents(storage_path('framework/testing/subscriber-panel-preview.html'), $response->getContent());
    }

    public function test_multi_renewal_uses_current_subscription_and_full_already_paid_future_coverage(): void
    {
        $user = $this->member();
        $this->building($user, 'Bir Apartman');
        $current = $this->multi($user, ['expires_at' => now()->addDays(3), 'period' => 'monthly']);
        $next = $this->multi($user, ['started_at' => $current->expires_at, 'expires_at' => now()->addMonths(2)]);
        $last = $this->multi($user, ['started_at' => $next->expires_at, 'expires_at' => now()->addYear()]);
        $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk()
            ->assertViewHas('multiApartmentCoverage', fn ($order) => $order->id === $current->id)
            ->assertSee($last->expires_at->format('d.m.Y'))->assertSee('Sonraki dönem')
            ->assertSee('Aboneliği Yenile')->assertDontSee('Aboneliğinizin bitmesine 3 gün kaldı.');
    }

    public function test_expired_multi_subscription_preserves_buildings_and_current_capacity_rules(): void
    {
        $user = $this->member();
        $order = $this->multi($user, ['started_at' => now()->subYear(), 'expires_at' => now()->subDay()]);
        for ($index = 1; $index <= 3; $index++) {
            $this->building($user, 'Korunan Apartman '.$index);
        }
        $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk()->assertSee('3 / 1')
            ->assertSee('Çoklu yönetim aboneliğiniz sona erdi.')->assertSee('Aboneliği Yeniden Başlat')
            ->assertViewHas('apartments', fn ($apartments) => $apartments->count() === 3)
            ->assertViewHas('canCreateApartment', false)->assertDontSee('+ Apartman Ekle');
        $this->assertSame('active', $order->fresh()->status);
        $this->assertDatabaseCount('apartments', 3);
    }

    public function test_pending_multi_renewal_keeps_current_entitlement_and_directs_to_existing_order(): void
    {
        $user = $this->member();
        $this->building($user, 'Bir Apartman');
        $this->multi($user, ['expires_at' => now()->addDays(2)]);
        $pending = $this->multi($user, ['status' => 'pending', 'is_active' => false]);
        $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk()->assertSee('1 / 5')
            ->assertSee('Aktif abonelik')->assertSee('Ödeme bekleniyor')
            ->assertSee(route('subscriber.subscriptions.receipt', $pending), false)->assertDontSee('Aboneliği Yenile');
    }

    public function test_seven_day_renewal_reminder_is_visual_only_and_future_start_does_not_grant_capacity_early(): void
    {
        $user = $this->member();
        $this->building($user, 'Bir Apartman');
        $order = $this->multi($user, ['expires_at' => now()->addDays(7)]);
        $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk()->assertSee('7 gün kaldı.');
        $order->update(['expires_at' => now()->addDays(8)]);
        $this->get(route('subscriber.dashboard'))->assertOk()->assertDontSee('8 gün kaldı.');
        $order->update(['started_at' => now()->addDay(), 'expires_at' => now()->addYear()]);
        $this->get(route('subscriber.dashboard'))->assertOk()->assertSee('1 / 1')->assertSee('Başlangıç bekleniyor')
            ->assertDontSee('Aktif abonelik')->assertViewHas('canCreateApartment', false);
    }

    public function test_residence_only_member_keeps_current_and_historical_account_access_without_consuming_capacity(): void
    {
        $member = $this->member();
        $manager = $this->member();
        $apartment = $this->building($manager, 'Daire Apartmanı');
        $apartment->members()->attach($member->id, ['role' => 'member', 'is_active' => true]);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        foreach ([true, false] as $isActive) {
            Account::create(['apartment_id' => $apartment->id, 'unit_id' => $unit->id,
                'user_id' => $member->id, 'name' => 'Daire hesabı', 'type' => 'owner', 'is_active' => $isActive]);
        }
        $this->actingAs($member)->get(route('subscriber.dashboard'))->assertOk()->assertSee('Daire Portalı')
            ->assertSee('Daire Portalı')->assertSee('Kat malikliği sonlanmış')->assertSee('name="destination" value="dairem"', false)
            ->assertViewHas('apartments', fn ($apartments) => $apartments->isEmpty())
            ->assertViewHas('residenceAccounts', fn ($accounts) => $accounts->count() === 2);
    }
}
