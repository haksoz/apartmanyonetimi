<?php

namespace Tests\Feature\Admin;

use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserSubscription;
use App\Support\MultiApartmentManagement;
use App\Support\SubscriptionCheckout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManagementProductPricingTest extends TestCase
{
    use RefreshDatabase;

    private function prices(): array
    {
        return ['multi_management_monthly_price' => '600.00', 'multi_management_yearly_price' => '6000.00',
            'additional_apartment_monthly_price' => '120.50', 'additional_apartment_yearly_price' => '1200.50'];
    }

    public function test_management_prices_default_to_net_prices_and_additional_capacity_is_unset(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.commercial.index'))->assertOk()
            ->assertSee('AidatCep Çoklu Yönetim')->assertSee('+1 apartman yönetim hakkı')
            ->assertSee('Aylık net fiyat (TL, KDV hariç)')->assertSee('Henüz belirlenmedi');
        $this->assertEquals(500, MultiApartmentManagement::quote('monthly')['amount']);
        $this->assertEquals(5000, MultiApartmentManagement::quote('yearly')['amount']);
        $this->assertNull(SystemSetting::first()->additional_apartment_monthly_price);
        $this->assertNull(SystemSetting::first()->additional_apartment_yearly_price);
    }

    public function test_admin_prices_feed_new_quotes_and_checkout_without_repricing_previous_orders(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->withMembershipDocuments()->withBankTransfer()->create();
        $initialCapacity = app(\App\Support\UserApartmentQuota::class)->definedLimit($customer);
        $selection = $this->billingSelection($customer);
        $create = fn () => DB::transaction(function () use ($customer, $selection) {
            User::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            return app(SubscriptionCheckout::class)->openMultiApartmentPending($customer, 'monthly', 'havale',
                $customer->billingProfiles()->findOrFail($selection['billing_profile_id']));
        });
        $old = $create();
        $snapshot = $old->refresh()->getRawOriginal();
        $oldItem = $old->items()->sole()->getRawOriginal();
        $this->actingAs($admin)->patchJson(route('admin.commercial.management-prices.update'), $this->prices())
            ->assertOk()->assertJson(['message' => 'Kaydedildi']);
        $this->assertDatabaseHas('system_settings', $this->prices());
        $quote = MultiApartmentManagement::quote('monthly');
        $this->assertEquals(720, $quote['amount']);
        $this->assertEquals(600, $quote['net_amount']);
        $this->assertEquals(120, $quote['tax_amount']);
        $this->assertEquals(7200, MultiApartmentManagement::quote('yearly')['amount']);
        $this->assertSame($snapshot, $old->fresh()->getRawOriginal());
        $this->assertSame($oldItem, $old->items()->sole()->getRawOriginal());
        $another = User::factory()->withMembershipDocuments()->withBankTransfer()->create();
        $profile = $this->billingSelection($another);
        $new = DB::transaction(function () use ($another, $profile) {
            User::whereKey($another->id)->lockForUpdate()->firstOrFail();
            return app(SubscriptionCheckout::class)->openMultiApartmentPending($another, 'monthly', 'havale',
                $another->billingProfiles()->findOrFail($profile['billing_profile_id']));
        });
        $this->assertEquals(720, (float) $new->price);
        $this->assertEquals(720, (float) $new->items()->sole()->amount);
        $this->assertSame(5, MultiApartmentManagement::LIMIT);
        $this->assertSame($initialCapacity, app(\App\Support\UserApartmentQuota::class)->definedLimit($customer));
        $viewer = User::factory()->withMembershipDocuments()->withBankTransfer()->withApartmentQuota(1)->create();
        $this->actingAs($viewer)->get(route('subscriber.dashboard'))->assertOk()->assertSee('720 TL')->assertSee('7.200 TL');
    }

    public function test_prices_validate_money_and_allow_unset_additional_unit_prices(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (['-1', '100000000', '1.234', 'abc'] as $invalid) {
            $this->patchJson(route('admin.commercial.management-prices.update'),
                array_replace($this->prices(), ['additional_apartment_monthly_price' => $invalid]))
                ->assertUnprocessable()->assertJsonValidationErrors('additional_apartment_monthly_price');
        }
        $this->patchJson(route('admin.commercial.management-prices.update'),
            array_replace($this->prices(), ['multi_management_yearly_price' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('multi_management_yearly_price');
        $this->patch(route('admin.commercial.management-prices.update'), array_replace($this->prices(), [
            'additional_apartment_monthly_price' => '', 'additional_apartment_yearly_price' => '',
        ]))->assertRedirect(route('admin.commercial.index').'#commercial-management-prices');
        $this->assertNull(SystemSetting::first()->additional_apartment_monthly_price);
        $this->assertNull(SystemSetting::first()->additional_apartment_yearly_price);
    }

    public function test_customer_cannot_update_commercial_prices(): void
    {
        $customer = User::factory()->withMembershipDocuments()->create();
        $this->actingAs($customer)->patchJson(route('admin.commercial.management-prices.update'), $this->prices())->assertForbidden();
        $this->assertEquals(500, MultiApartmentManagement::quote('monthly')['amount']);
    }
    public function test_admin_can_suspend_sales_without_blocking_existing_orders_or_subscription_rights(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->withMembershipDocuments()->withBankTransfer()->create();
        $profile = $this->billingSelection($customer);
        $order = DB::transaction(function () use ($customer, $profile) {
            User::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            return app(SubscriptionCheckout::class)->openMultiApartmentPending($customer, 'monthly', 'havale',
                $customer->billingProfiles()->findOrFail($profile['billing_profile_id']));
        });
        $this->assertTrue(MultiApartmentManagement::availableTo($customer));
        $this->actingAs($admin)->patchJson(route('admin.commercial.management-sales.update'),
            ['multi_management_sales_enabled' => false])->assertOk();
        $this->assertFalse(MultiApartmentManagement::availableTo($customer));
        $this->assertContains('havale', MultiApartmentManagement::paymentMethods($customer));
        $this->actingAs($customer)->get(route('subscriber.subscriptions.create', ['product' => UserSubscription::PRODUCT_MULTI_APARTMENT]))
            ->assertOk()->assertSee('AidatCep Çoklu Yönetim şu anda satışa kapalı.');
        $this->postJson(route('subscriber.subscriptions.store'), ['product_code' => UserSubscription::PRODUCT_MULTI_APARTMENT])
            ->assertUnprocessable()->assertJsonValidationErrors('product_code');
        try {
            app(SubscriptionCheckout::class)->openMultiApartmentPending($customer, 'yearly', 'havale',
                $customer->billingProfiles()->findOrFail($profile['billing_profile_id']));
            $this->fail('Suspended product accepted a new order.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('product_code', $exception->errors());
        }
        $this->assertDatabaseCount('user_subscriptions', 1);
        app(\App\Support\FinalizeSubscriptionPayment::class)->manual($order, 'havale');
        $this->assertTrue($order->fresh()->isCovering());
        $this->assertEquals(5, app(\App\Support\UserApartmentQuota::class)->definedLimit($customer->fresh()));
        $this->actingAs($customer)->get(route('subscriber.dashboard'))->assertOk()->assertDontSee('Aboneliği Uzat');
        $this->actingAs($admin)->patchJson(route('admin.commercial.management-sales.update'),
            ['multi_management_sales_enabled' => true])->assertOk();
        $this->assertTrue(MultiApartmentManagement::availableTo($customer));
    }

    public function test_sales_toggle_is_validated_and_restricted_to_admin(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->patchJson(route('admin.commercial.management-sales.update'), ['multi_management_sales_enabled' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('multi_management_sales_enabled');
        $this->actingAs(User::factory()->withMembershipDocuments()->create())
            ->patchJson(route('admin.commercial.management-sales.update'), ['multi_management_sales_enabled' => false])
            ->assertForbidden();
        $this->assertTrue(MultiApartmentManagement::salesEnabled());
    }

    public function test_net_price_uses_current_tax_rate_and_keeps_gross_list_amount_consistent(): void
    {
        $settings = SystemSetting::firstOrCreate([], ['trial_duration_months' => 2]);
        $settings->update(['multi_management_monthly_price' => 500, 'subscription_tax_rate' => 18]);
        $quote = MultiApartmentManagement::quote('monthly');
        $this->assertEquals(500, $quote['net_amount']);
        $this->assertEquals(90, $quote['tax_amount']);
        $this->assertEquals(590, $quote['amount']);
        $this->assertEquals($quote['amount'], $quote['list_amount']);
        $settings->update(['subscription_tax_rate' => 0]);
        $this->assertEquals(500, MultiApartmentManagement::quote('monthly')['amount']);
    }

}
