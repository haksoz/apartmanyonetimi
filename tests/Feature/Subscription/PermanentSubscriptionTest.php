<?php

namespace Tests\Feature\Subscription;

use App\Models\Apartment;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Models\User;
use App\Models\UserSubscription;
use App\Support\FinalizeSubscriptionPayment;
use App\Support\ManagementCapacity;
use App\Support\PermanentSubscriptionOverview;
use App\Support\SubscriptionCheckout;
use App\Support\UserApartmentQuota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PermanentSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private function order(User $user): UserSubscription
    {
        $selection = $this->billingSelection($user);
        return DB::transaction(function () use ($user, $selection) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            return app(SubscriptionCheckout::class)->openMultiApartmentPending($user, 'monthly', 'havale', $user->billingProfiles()->findOrFail($selection['billing_profile_id']));
        });
    }

    private function apartment(User $user, string $name): Apartment
    {
        $apartment = Apartment::factory()->forUser($user)->create(['name' => $name, 'setup_completed_at' => now()]);
        $apartment->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
        return $apartment;
    }

    public function test_first_purchase_renewal_and_restart_keep_one_permanent_identity(): void
    {
        $user = User::factory()->withMembershipDocuments()->withBankTransfer()->create();
        $first = $this->order($user);
        $number = $first->subscription->subscription_no;
        $this->assertMatchesRegularExpression('/^ABN-\d{2}-\d{6}$/', $number);
        $this->assertFalse($first->isCovering());
        app(FinalizeSubscriptionPayment::class)->manual($first, 'havale');
        $end = $first->fresh()->expires_at;
        $renewal = $this->order($user);
        app(FinalizeSubscriptionPayment::class)->manual($renewal, 'havale');
        $this->assertTrue($renewal->fresh()->started_at->equalTo($end));
        $this->assertTrue($first->fresh()->expires_at->equalTo($end));
        $this->travelTo($renewal->fresh()->expires_at->addDay());
        $restart = $this->order($user);
        app(FinalizeSubscriptionPayment::class)->manual($restart, 'havale');
        $this->assertSame($number, $restart->subscription->subscription_no);
        $this->assertSame($first->subscription_id, $renewal->subscription_id);
        $this->assertSame($first->subscription_id, $restart->subscription_id);
        $this->assertSame($restart->subscription_id, $restart->items()->sole()->apartment_subscription_id);
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('user_subscriptions', 3);
    }

    public function test_expiry_restricts_only_the_purchaser_and_selection_cannot_rotate(): void
    {
        $user = User::factory()->withMembershipDocuments()->withBankTransfer()->create();
        $user->quotaOverride()->create(['max_apartments' => 10]);
        $first = $this->apartment($user, 'Ilk Apartman');
        $second = $this->apartment($user, 'Ikinci Apartman');
        $other = User::factory()->create();
        $second->members()->attach($other->id, ['role' => 'owner', 'is_active' => true]);
        $order = $this->order($user);
        app(FinalizeSubscriptionPayment::class)->manual($order, 'havale');
        $buildingRecord = app(SubscriptionCheckout::class)->openFree($user, $second);
        $buildingOrder = UserSubscription::factory()->create(['user_id' => $user->id, 'subscription_id' => $buildingRecord->id,
            'product_code' => UserSubscription::PRODUCT_APARTMENT, 'status' => 'active', 'is_active' => true]);
        $buildingPeriod = $buildingOrder->items()->create(['apartment_subscription_id' => $buildingRecord->id, 'apartment_id' => $second->id,
            'apartment_name' => $second->name, 'unit_count' => 10, 'band_label' => '1–14', 'band_min_units' => 1,
            'amount' => 150, 'currency' => 'TRY', 'plan' => 'paid', 'status' => 'active', 'started_at' => now()->subDay(), 'expires_at' => now()->addYear()]);
        $this->travelTo($order->fresh()->expires_at->addSecond());
        $capacity = app(ManagementCapacity::class);
        $this->assertSame(1, app(UserApartmentQuota::class)->definedLimit($user));
        $this->assertFalse($capacity->allows($user, $first));
        $this->assertFalse($capacity->allows($user, $second));
        $this->assertTrue($capacity->allows($other, $second));
        $this->assertTrue($buildingPeriod->fresh()->isCovering());
        $capacity->choose($user, $first->id);
        $user->refresh();
        $this->assertTrue($capacity->allows($user, $first));
        $this->assertFalse($capacity->allows($user, $second));
        try {
            $capacity->choose($user, $second->id);
            $this->fail('Selection must remain locked.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('apartment_id', $e->errors());
        }
        $this->actingAs($user)->get(route('subscriber.apartments.show', $second))->assertForbidden();
        $this->withSession(['current_apartment_id' => $second->id])->get(route('residence.home'))->assertOk();
        $this->withSession(['current_apartment_id' => $second->id])->get(route('dashboard'))->assertRedirect(route('subscriber.dashboard'));
        $this->post(route('subscriber.apartment.update'), ['apartment_id' => $second->id])->assertForbidden();
        $second->members()->updateExistingPivot($user->id, ['role' => 'member']);
        $this->assertTrue($capacity->allows($user, $second));
        $first->members()->updateExistingPivot($user->id, ['role' => 'member']);
        $second->members()->updateExistingPivot($user->id, ['role' => 'owner']);
        $capacity->choose($user, $second->id);
        $this->assertSame($second->id, $user->fresh()->free_management_apartment_id);
        $renewal = $this->order($user);
        app(FinalizeSubscriptionPayment::class)->manual($renewal, 'havale');
        $first->members()->updateExistingPivot($user->id, ['role' => 'owner']);
        $this->assertTrue($capacity->allows($user->fresh(), $first));
        $this->assertDatabaseCount('apartments', 2);
        $this->assertTrue($second->fresh()->is_active);
    }

    public function test_admin_shows_both_products_and_distinguishes_future_expired_and_pending_periods(): void
    {
        $user = User::factory()->withMembershipDocuments()->withBankTransfer()->create(['name' => 'Abonelik Alicisi']);
        $building = $this->apartment($user, 'Ortak Liste Apartmani');
        $apartmentRecord = app(SubscriptionCheckout::class)->openFree($user, $building);
        $first = $this->order($user);
        app(FinalizeSubscriptionPayment::class)->manual($first, 'havale');
        $next = $this->order($user);
        app(FinalizeSubscriptionPayment::class)->manual($next, 'havale');
        $record = $first->subscription->load('items.subscription');
        $summary = app(PermanentSubscriptionOverview::class)->describe($record);
        $this->assertSame('active', $summary['state']);
        $this->assertCount(1, $summary['future']);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.managers.index'))->assertOk()->assertSee($record->subscription_no)
            ->assertSee($apartmentRecord->subscription_no)->assertDontSee('Eski kayıtlar');
        $this->get(route('admin.managers.index', ['product' => UserSubscription::PRODUCT_MULTI_APARTMENT, 'state' => 'active', 'search' => 'Abonelik Alicisi']))
            ->assertOk()->assertSee($record->subscription_no)->assertDontSee($apartmentRecord->subscription_no);
        $this->get(route('admin.subscriptions.show', $record))->assertOk()->assertSee('Başlangıç bekleniyor')->assertSee($first->order_number)->assertSee($next->order_number);
        $this->get(route('admin.rules'))->assertOk()->assertSee('Yönetim Devri');
        $this->travelTo($next->fresh()->expires_at->addDay());
        $this->assertSame('expired', app(PermanentSubscriptionOverview::class)->describe($record)['state']);
        $this->get(route('admin.managers.index', ['state' => 'expired']))->assertOk()->assertSee($record->subscription_no)->assertDontSee($apartmentRecord->subscription_no);
    }

    public function test_account_identity_has_database_uniqueness(): void
    {
        $user = User::factory()->withMembershipDocuments()->withBankTransfer()->create();
        $order = $this->order($user);
        $this->expectException(\Illuminate\Database\QueryException::class);
        Subscription::create(['user_id' => $user->id, 'product_code' => UserSubscription::PRODUCT_MULTI_APARTMENT]);
    }
}
