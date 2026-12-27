<?php

namespace Tests\Feature;

use App\Models\Apartment;
use App\Models\ManagementOffer;
use App\Models\SubscriptionItem;
use App\Models\User;
use App\Models\UserSubscription;
use App\Support\ApartmentPlus;
use App\Support\FeatureGate;
use App\Support\FinalizeSubscriptionPayment;
use App\Support\ManagementCapacity;
use App\Support\PortfolioAcquisition;
use App\Support\SubscriptionCheckout;
use App\Support\UserApartmentQuota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ApartmentPlusPortfolioTest extends TestCase
{
    use RefreshDatabase;

    private function member(): User
    {
        return User::factory()->withMembershipDocuments()->withPaymentContact()->withBankTransfer()->create(['role' => 'manager']);
    }

    private function building(User $user, string $name = 'Apartman'): Apartment
    {
        $apartment = Apartment::factory()->forUser($user)->create(['name' => $name, 'unit_count' => 2, 'setup_completed_at' => now()]);
        $apartment->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
        app(SubscriptionCheckout::class)->openFree($user, $apartment);
        return $apartment;
    }

    private function draft(string $name = 'Yeni Apartman'): array
    {
        return ['name' => $name, 'address' => 'Test sokak', 'province' => 'İstanbul', 'district' => 'Kadıköy',
            'unit_count' => 2, 'account_opening_date' => today()->toDateString()];
    }

    private function acquire(User $user, string $name = 'Yeni Apartman')
    {
        $draft = $this->draft($name);
        $preview = $this->actingAs($user)->post(route('subscriber.apartments.store'), $draft);
        if ($preview->isRedirect()) return $preview;
        $preview->assertOk()->assertViewIs('subscriber.acquisition-confirmation');
        return $this->post(route('subscriber.apartments.store'), $draft + ['commercial_confirmed' => '1',
            'commercial_terms_token' => $preview->viewData('termsToken')]);
    }

    private function buy(User $user, Apartment $apartment): UserSubscription
    {
        $billing = $this->billingSelection($user);
        $order = app(SubscriptionCheckout::class)->openPending($user, collect([$apartment]), 'monthly', 'havale',
            $user->billingProfiles()->findOrFail($billing['billing_profile_id']));
        app(FinalizeSubscriptionPayment::class)->manual($order, 'havale');
        return $order->fresh();
    }

    private function offer(User $sender, User $recipient, Apartment $apartment): ManagementOffer
    {
        $apartment->members()->attach($recipient->id, ['role' => 'member', 'is_active' => true]);
        return ManagementOffer::create(['apartment_id' => $apartment->id, 'user_id' => $recipient->id,
            'offered_by' => $sender->id, 'status' => 'pending', 'expires_at' => now()->addDay()]);
    }

    public function test_single_apartment_starts_basic_and_explicit_trial_has_no_sale_records(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 15)->setTime(10, 0));
        $user = $this->member();
        $this->actingAs($user)->post(route('subscriber.apartments.store'), $this->draft())->assertRedirect();
        $apartment = Apartment::sole();
        $this->assertNull(app(ApartmentPlus::class)->current($apartment));
        $acceptances = DB::table('legal_acceptances')->count();
        $this->post(route('subscriber.apartments.plus-trial', $apartment), ['confirm_trial' => 1])->assertRedirect();
        $grant = app(ApartmentPlus::class)->current($apartment->fresh());
        $this->assertSame('trial', $grant->plan);
        $this->assertTrue($grant->expires_at->equalTo(now('Europe/Istanbul')->addMonth()->endOfDay()->startOfSecond()));
        $this->assertTrue(FeatureGate::allows($apartment, 'auto_dues', $user));
        $this->assertDatabaseCount('user_subscriptions', 0);
        $this->assertDatabaseCount('subscription_payments', 0);
        $this->assertDatabaseCount('order_invoices', 0);
        $this->assertSame($acceptances, DB::table('legal_acceptances')->count());
        $this->get(route('subscriber.dashboard'))->assertOk()
            ->assertSeeText('deneme bittiğinde apartmanınız ücretsiz Temel kullanıma geçer');
        $this->post(route('subscriber.apartments.plus-trial', $apartment), ['confirm_trial' => 1])->assertSessionHasErrors('apartment');
        $this->travelTo($grant->expires_at->copy()->subDays(6));
        $this->get(route('subscriber.dashboard'))->assertOk()
            ->assertDontSeeText('Plus denemenin bitmesine')
            ->assertDontSeeText('Plus deneme bitiyor');
        $this->travelTo($grant->expires_at->copy()->subDays(5));
        $this->get(route('subscriber.dashboard'))->assertOk()
            ->assertSeeText('Plus denemenin bitmesine 5 gün kaldı')
            ->assertSeeText('Plus deneme bitiyor');
        $this->get(route('subscriber.apartments.show', $apartment))->assertOk()
            ->assertSee('id="edit-apartment-dialog"', false)
            ->assertSeeText('Plus denemenin bitmesine 5 gün kaldı')
            ->assertSeeText('Deneme bitişi')
            ->assertSeeText('Aylık abonelik')
            ->assertSeeText('Yıllık abonelik')
            ->assertSeeText('Aboneliği uzat')
            ->assertSee(route('subscriber.subscriptions.create', ['apartment_id' => $apartment->id]), false);
        $this->get(route('subscriber.apartments.edit', $apartment))
            ->assertRedirect(route('subscriber.apartments.show', ['apartment' => $apartment, 'edit' => 1]));
        $this->travelTo($grant->expires_at->copy()->subHour());
        $this->get(route('subscriber.dashboard'))->assertOk()
            ->assertSeeText('Plus deneme bugün bitiyor');
        $this->travelTo($grant->expires_at->copy()->addSecond());
        $this->assertFalse(FeatureGate::allows($apartment, 'auto_dues', $user));
        $this->assertTrue(app(ManagementCapacity::class)->allows($user, $apartment));
        $this->get(route('subscriber.dashboard'))->assertOk()
            ->assertSeeText('Ücretsiz Temel kullanıma geçtiniz')
            ->assertDontSeeText('Apartmanınızı yeniden yönetmek için aylık veya yıllık Plus aboneliği başlatmalısınız.');
    }

    public function test_second_apartment_requires_disclosure_and_cancellation_has_no_effect(): void
    {
        $user = $this->member();$first = $this->building($user);
        $response = $this->actingAs($user)->post(route('subscriber.apartments.store'), $this->draft());
        $response->assertOk()->assertSee('Ödeme gereken tarih')->assertSee('KDV dahil');
        $this->assertDatabaseCount('apartments', 1);
        $this->assertFalse(app(ApartmentPlus::class)->hasUsed($first));
        $this->assertDatabaseCount('subscription_items', 1);
        $this->post(route('subscriber.apartments.store'), $this->draft() + ['commercial_terms_token' => $response->viewData('termsToken')])->assertOk();
        $this->assertDatabaseCount('apartments', 1);
        $this->post(route('subscriber.apartments.store'), $this->draft() + ['commercial_terms_token' => $response->viewData('termsToken'), 'commercial_confirmed' => 1])->assertRedirect();
        $this->assertDatabaseCount('apartments', 2);
        $this->assertSame(2, SubscriptionItem::where('plan', 'trial')->count());
        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    public function test_tampered_or_stale_prices_cannot_consume_a_trial(): void
    {
        $user = $this->member();$first = $this->building($user);
        $preview = $this->actingAs($user)->post(route('subscriber.apartments.store'), $this->draft());
        DB::table('price_bands')->where('min_units', 1)->update(['monthly_price' => 999]);
        $this->post(route('subscriber.apartments.store'), $this->draft() + ['commercial_confirmed' => 1,
            'commercial_terms_token' => $preview->viewData('termsToken')])->assertOk()->assertSee('yeniden hesaplandı');
        $this->assertDatabaseCount('apartments', 1);
        $this->assertFalse(app(ApartmentPlus::class)->hasUsed($first));
    }

    public function test_second_creation_with_active_trial_skips_extra_confirmation(): void
    {
        $user = $this->member();
        $first = $this->building($user);
        $trialUrl = route('subscriber.apartments.plus-trial', $first);
        $this->actingAs($user)->post($trialUrl, ['add_apartment' => 1])->assertSessionHasErrors('confirm_trial');
        $this->assertFalse(app(ApartmentPlus::class)->hasUsed($first));
        $this->post($trialUrl, ['confirm_trial' => 1, 'add_apartment' => 1])
            ->assertSessionHasNoErrors()->assertRedirect(route('subscriber.apartments.create'));
        $this->get(route('subscriber.apartments.create'))->assertOk();
        $trial = app(ApartmentPlus::class)->current($first);
        $end = $trial->expires_at->copy();
        $response = $this->actingAs($user)->post(route('subscriber.apartments.store'), $this->draft());
        $second = Apartment::whereKeyNot($first->id)->sole();
        $response->assertRedirect(route('apartments.wizard.manager', $second));
        $this->assertTrue($trial->fresh()->expires_at->equalTo($end));
        $this->assertSame('trial', app(ApartmentPlus::class)->current($second)->plan);
        $this->assertDatabaseCount('user_subscriptions', 0);
        $incoming = Apartment::factory()->create();
        $this->assertFalse(app(PortfolioAcquisition::class)->creationAlreadyCovered(
            app(PortfolioAcquisition::class)->preview($user, [], $incoming)));
    }

    public function test_second_creation_with_paid_plus_skips_extra_confirmation(): void
    {
        $user = $this->member();
        $first = $this->building($user);
        $this->buy($user, $first);
        $period = app(ApartmentPlus::class)->current($first);
        $end = $period->expires_at->copy();
        $response = $this->actingAs($user)->post(route('subscriber.apartments.store'), $this->draft());
        $second = Apartment::whereKeyNot($first->id)->sole();
        $response->assertRedirect(route('apartments.wizard.manager', $second));
        $this->assertTrue($period->fresh()->expires_at->equalTo($end));
        $this->assertSame('trial', app(ApartmentPlus::class)->current($second)->plan);
        $this->assertDatabaseCount('user_subscriptions', 1);
    }

    public function test_existing_trial_and_paid_periods_are_not_extended_by_acquisition(): void
    {
        $user = $this->member();$first = $this->building($user);
        $trial = app(ApartmentPlus::class)->startTrial($user, $first);
        $end = $trial->expires_at;
        $this->acquire($user)->assertRedirect();
        $this->assertTrue($trial->fresh()->expires_at->equalTo($end));
        $this->acquire($user, 'Üçüncü Apartman')->assertRedirect();
        $this->assertSame(3, SubscriptionItem::where('plan', 'trial')->count());
        $this->assertSame(0, SubscriptionItem::where('plan', 'transition')->count());
        $this->assertTrue($trial->fresh()->expires_at->equalTo($end));
    }

    public function test_real_single_to_two_transition_can_repeat_but_never_on_normal_expiry_or_third_acquisition(): void
    {
        $user = $this->member();$first = $this->building($user);
        $trial = app(ApartmentPlus::class)->startTrial($user, $first);
        $this->travelTo($trial->expires_at->copy()->addDay());
        $this->assertNull(app(ApartmentPlus::class)->current($first));
        $this->acquire($user)->assertRedirect();
        $grant = $first->subscriptionItems()->where('plan', 'transition')->sole();
        $this->assertTrue($grant->expires_at->equalTo(now('Europe/Istanbul')->addDays(3)->endOfDay()->startOfSecond()));
        $second = Apartment::whereKeyNot($first->id)->sole();
        $second->members()->updateExistingPivot($user->id, ['role' => 'member', 'is_active' => false]);
        $this->travelTo($grant->expires_at->copy()->addDay());
        $this->acquire($user, 'Gerçek yeni ikinci')->assertRedirect();
        $this->assertSame(2, $first->subscriptionItems()->where('plan', 'transition')->count());
    }

    public function test_expiry_blocks_only_affected_building_and_all_new_acquisitions_until_all_expired_are_renewed(): void
    {
        $user = $this->member();$first = $this->building($user);$this->acquire($user)->assertRedirect();
        $second = Apartment::whereKeyNot($first->id)->sole();
        $first->subscriptionItems()->where('plan', 'trial')->update(['expires_at' => now()->subSecond()]);
        $capacity = app(ManagementCapacity::class);
        $this->assertFalse($capacity->allows($user, $first));
        $this->assertTrue($capacity->allows($user, $second));
        $this->assertFalse(app(UserApartmentQuota::class)->canCreate($user));
        $this->post(route('subscriber.apartments.store'), $this->draft('Engelli'))->assertSessionHasErrors('name');
        $this->buy($user, $first);
        $this->assertTrue(app(UserApartmentQuota::class)->canCreate($user));
        $second->subscriptionItems()->where('plan', 'trial')->update(['expires_at' => now()->subSecond()]);
        $this->assertFalse(app(UserApartmentQuota::class)->canCreate($user));
        $this->assertTrue($capacity->allows($user, $first));
        $this->get(route('subscriber.dashboard'))->assertOk()->assertSee('Yeni apartman');
    }

    public function test_all_expired_buildings_stay_in_portfolio_and_no_free_selection_is_allowed(): void
    {
        $user = $this->member();$first = $this->building($user);$this->acquire($user)->assertRedirect();
        SubscriptionItem::where('plan', 'trial')->update(['expires_at' => now()->subDay()]);
        foreach (Apartment::all() as $apartment) $this->assertFalse(app(ManagementCapacity::class)->allows($user, $apartment));
        $this->assertSame(2, app(UserApartmentQuota::class)->currentCount($user));
        $this->post(route('subscriber.free-management-apartment.store'), ['apartment_id' => $first->id])->assertSessionHasErrors('apartment_id');
        $this->assertDatabaseCount('apartments', 2);
        $this->assertSame(2, Apartment::where('is_active', true)->count());
        $this->get(route('subscriber.subscriptions.create', ['apartment_id' => $first->id]))->assertOk();
    }

    public function test_payment_during_trial_keeps_trial_and_schedules_paid_period_after_its_end(): void
    {
        $user = $this->member();$first = $this->building($user);
        $trial = app(ApartmentPlus::class)->startTrial($user, $first);
        $end = $trial->expires_at;$number = $trial->apartmentSubscription->subscription_no;
        $paid = $this->buy($user, $first);
        $this->assertTrue($paid->started_at->equalTo($end));
        $this->assertTrue($paid->items()->sole()->started_at->equalTo($end));
        $this->assertTrue($paid->expires_at->equalTo($end->copy()->timezone('Europe/Istanbul')->addMonth()->endOfDay()->startOfSecond()));
        $this->assertTrue($paid->items()->sole()->expires_at->equalTo($paid->expires_at));
        $this->assertTrue($trial->fresh()->isCovering());
        $this->assertSame($number, $paid->items()->sole()->apartmentSubscription->subscription_no);
        $this->assertDatabaseCount('subscription_payments', 1);
        $this->actingAs($user)->get(route('subscriber.dashboard'))->assertOk()->assertSee('Plus deneme')->assertSee('Sonraki ödenmiş dönem');
    }

    public function test_direct_paid_purchase_prevents_later_trial(): void
    {
        $user = $this->member();$first = $this->building($user);$paid = $this->buy($user, $first);
        $this->travelTo($paid->expires_at->copy()->addDay());
        $this->actingAs($user)->post(route('subscriber.apartments.plus-trial', $first), ['confirm_trial' => 1])->assertSessionHasErrors('apartment');
        $this->assertSame(0, SubscriptionItem::where('plan', 'trial')->count());
    }

    public function test_transfer_to_first_time_manager_preserves_used_history_and_basic_access(): void
    {
        $old = $this->member();$recipient = $this->member();$apartment = $this->building($old);
        $trial = app(ApartmentPlus::class)->startTrial($old, $apartment);
        $this->travelTo($trial->expires_at->copy()->addDay());
        $offer = $this->offer($old, $recipient, $apartment);
        $this->actingAs($recipient)->post(route('management-offers.accept', $offer))->assertRedirect();
        $this->assertTrue(app(ManagementCapacity::class)->allows($recipient, $apartment));
        $this->assertTrue(app(ApartmentPlus::class)->hasUsed($apartment->fresh()));
        $this->assertNull(app(ApartmentPlus::class)->current($apartment));
        $this->post(route('subscriber.apartments.plus-trial', $apartment), ['confirm_trial' => 1])->assertSessionHasErrors('apartment');
    }

    public function test_transfer_to_existing_manager_discloses_both_and_grants_only_unused_trials(): void
    {
        $old = $this->member();$recipient = $this->member();$incoming = $this->building($old, 'Devralınan');$existing = $this->building($recipient, 'Mevcut');
        $offer = $this->offer($old, $recipient, $incoming);
        $preview = $this->actingAs($recipient)->post(route('management-offers.accept', $offer));
        $preview->assertOk()->assertSee('Devralınan')->assertSee('Mevcut');
        $this->assertSame('pending', $offer->fresh()->status);
        $this->assertSame(0, SubscriptionItem::where('plan', 'trial')->count());
        $this->post(route('management-offers.accept', $offer), ['commercial_confirmed' => 1,
            'commercial_terms_token' => $preview->viewData('termsToken')])->assertRedirect();
        $this->assertSame('accepted', $offer->fresh()->status);
        $this->assertSame(2, SubscriptionItem::where('plan', 'trial')->count());
        $this->assertFalse($incoming->members()->whereKey($old->id)->wherePivot('role', 'owner')->exists());
    }

    public function test_restricted_sender_cannot_transfer_and_restricted_recipient_cannot_acquire(): void
    {
        $old = $this->member();$recipient = $this->member();$first = $this->building($old);$this->acquire($old)->assertRedirect();
        $first->subscriptionItems()->where('plan', 'trial')->update(['expires_at' => now()->subDay()]);
        $offer = $this->offer($old, $recipient, $first);
        $this->actingAs($recipient)->post(route('management-offers.accept', $offer))->assertForbidden();
        $this->assertSame('pending', $offer->fresh()->status);
    }

    public function test_old_capacity_limits_and_product_cannot_grant_new_rights_or_be_purchased(): void
    {
        $user = $this->member();$user->quotaOverride()->create(['max_apartments' => 1]);
        $first = $this->building($user);$this->acquire($user)->assertRedirect();
        $this->assertTrue(app(UserApartmentQuota::class)->canCreate($user));
        $this->get(route('subscriber.subscriptions.create', ['product' => UserSubscription::PRODUCT_MULTI_APARTMENT]))->assertOk()->assertSee('satışa kapalı');
        $this->postJson(route('subscriber.subscriptions.store'), ['product_code' => UserSubscription::PRODUCT_MULTI_APARTMENT])->assertUnprocessable();
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.commercial.index'))->assertOk()->assertDontSee('commercial-management-sales');
        $this->get(route('admin.customers.show', $user))->assertOk()->assertSee('Apartman portföyü');
    }
    public function test_paid_coverage_is_preserved_when_a_second_apartment_is_acquired(): void
    {
        $user = $this->member();$first = $this->building($user);$paid = $this->buy($user, $first);
        $end = $paid->expires_at;$snapshot = $paid->getRawOriginal();
        $this->acquire($user)->assertRedirect();
        $this->assertSame($snapshot, $paid->fresh()->getRawOriginal());
        $this->assertTrue(app(ApartmentPlus::class)->current($first)->expires_at->equalTo($end));
        $this->assertSame(1, SubscriptionItem::where('plan', 'trial')->count());
    }

    public function test_trial_cannot_be_started_by_an_unrelated_customer(): void
    {
        $owner = $this->member();$apartment = $this->building($owner);$other = $this->member();
        $this->actingAs($other)->post(route('subscriber.apartments.plus-trial', $apartment), ['confirm_trial' => 1])->assertForbidden();
        $this->assertFalse(app(ApartmentPlus::class)->hasUsed($apartment));
    }

    public function test_expired_or_reused_confirmation_does_not_create_another_apartment(): void
    {
        $user = $this->member();$first = $this->building($user);
        $preview = $this->actingAs($user)->post(route('subscriber.apartments.store'), $this->draft());
        $token = $preview->viewData('termsToken');
        $this->travel(16)->minutes();
        $this->post(route('subscriber.apartments.store'), $this->draft() + ['commercial_confirmed' => 1, 'commercial_terms_token' => $token])->assertOk();
        $this->assertDatabaseCount('apartments', 1);
        $this->assertFalse(app(ApartmentPlus::class)->hasUsed($first));
        $this->acquire($user)->assertRedirect();
        $this->post(route('subscriber.apartments.store'), $this->draft() + ['commercial_confirmed' => 1, 'commercial_terms_token' => $token])->assertOk();
        $this->assertDatabaseCount('apartments', 2);
    }

    public function test_admin_lists_trial_and_restricted_subscriptions_without_fake_orders(): void
    {
        $user = $this->member();$first = $this->building($user);$this->acquire($user)->assertRedirect();
        $record = $first->subscriptions()->first();
        $this->actingAs(User::factory()->admin()->create());
        $this->get(route('admin.subscriptions.show', $record))->assertOk()->assertSee('Plus deneme')->assertSee('Satış siparişi yok');
        $this->get(route('admin.customers.show', $user))->assertOk()->assertSee('Plus deneme');
        $first->subscriptionItems()->where('plan', 'trial')->update(['expires_at' => now()->subDay()]);
        $this->get(route('admin.managers.index', ['state' => 'restricted']))->assertOk()->assertSee($record->subscription_no);
    }

    public function test_receiving_expired_used_apartment_preserves_history_and_shows_restriction_for_multi_portfolio(): void
    {
        $old = $this->member();$recipient = $this->member();$incoming = $this->building($old, 'Eski Plus');$existing = $this->building($recipient);
        $trial = app(ApartmentPlus::class)->startTrial($old, $incoming);
        $this->travelTo($trial->expires_at->copy()->addDay());
        $offer = $this->offer($old, $recipient, $incoming);
        $preview = $this->actingAs($recipient)->post(route('management-offers.accept', $offer));
        $preview->assertOk()->assertSee('Geçerli Plus hakkı yok');
        $this->post(route('management-offers.accept', $offer), ['commercial_confirmed' => 1, 'commercial_terms_token' => $preview->viewData('termsToken')])->assertRedirect();
        $this->assertFalse(app(ManagementCapacity::class)->allows($recipient, $incoming));
        $this->assertTrue(app(ManagementCapacity::class)->allows($recipient, $existing));
        $this->assertSame(1, $incoming->subscriptionItems()->where('plan', 'trial')->count());
    }

    public function test_six_valid_apartments_are_allowed_without_any_capacity_product(): void
    {
        $user = $this->member();$this->building($user);
        foreach (range(2, 6) as $number) $this->acquire($user, 'Apartman '.$number)->assertRedirect();
        $this->assertSame(6, app(UserApartmentQuota::class)->currentCount($user));
        $this->assertTrue(app(UserApartmentQuota::class)->canCreate($user));
        $this->assertDatabaseCount('user_subscriptions', 0);
    }

    public function test_setup_replacement_does_not_restore_consumed_trial_or_start_transition(): void
    {
        $user = $this->member();$first = $this->building($user);
        $trial = app(ApartmentPlus::class)->startTrial($user, $first);
        $this->travelTo($trial->expires_at->copy()->addDay());
        $replacement = app(\App\Support\ApartmentReset\ApartmentReset::class)->renew($user, $first->fresh(), 3,
            ['decision' => \App\Support\ApartmentReset\ResetPolicy::NEW_FREE_APARTMENT], \Illuminate\Http\Request::create('/'));
        $this->assertInstanceOf(Apartment::class, $replacement);
        $this->assertTrue(app(ApartmentPlus::class)->hasUsed($replacement));
        $this->assertNull(app(ApartmentPlus::class)->current($replacement));
        $this->assertSame(0, SubscriptionItem::where('plan', 'transition')->count());
        $this->actingAs($user)->post(route('subscriber.apartments.plus-trial', $replacement), ['confirm_trial' => 1])->assertSessionHasErrors('apartment');
    }

    public function test_recipient_with_expired_portfolio_cannot_accept_even_a_valid_incoming_apartment(): void
    {
        $recipient = $this->member();$first = $this->building($recipient);$this->acquire($recipient)->assertRedirect();
        $first->subscriptionItems()->where('plan', 'trial')->update(['expires_at' => now()->subDay()]);
        $sender = $this->member();$incoming = $this->building($sender);$offer = $this->offer($sender, $recipient, $incoming);
        $this->actingAs($recipient)->post(route('management-offers.accept', $offer))->assertSessionHasErrors('accept');
        $this->assertSame('blocked', $offer->fresh()->status);
        $this->assertTrue($incoming->members()->whereKey($sender->id)->wherePivot('role', 'owner')->exists());
        $this->assertFalse(app(ApartmentPlus::class)->hasUsed($incoming));
    }

    public function test_customer_detail_preserves_trial_history_after_paid_restart(): void
    {
        $user = $this->member();$first = $this->building($user);$trial = app(ApartmentPlus::class)->startTrial($user, $first);
        $record = $trial->apartmentSubscription;
        $details = route('subscriber.apartments.show', $first);
        $this->actingAs($user)->get(route('subscriber.subscriptions.detail', $record))->assertRedirect($details);
        $this->get($details)->assertOk()->assertSee('Plus deneme');
        $this->travelTo($trial->expires_at->copy()->addDay());
        $paid = $this->buy($user, $first);
        $this->get($details)->assertOk()->assertSee('Plus deneme')->assertSee('Ücretli Plus')->assertDontSee($paid->order_number);
        $this->get(route('subscriber.subscriptions.index'))->assertOk()->assertSee($paid->order_number);
    }

    public function test_soft_deleted_order_never_grants_plus_when_loaded_for_historical_admin_views(): void
    {
        $user = $this->member();$apartment = $this->building($user);$order = $this->buy($user, $apartment);
        $item = $order->items()->sole();$order->delete();
        $item->load(['subscription' => fn ($query) => $query->withTrashed()]);
        $this->assertFalse($item->isCovering());
        $this->assertFalse($apartment->subscriptionItems()->covering()->exists());
        $this->assertFalse(FeatureGate::allows($apartment, 'auto_dues', $user));
    }

}
