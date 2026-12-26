<?php

namespace Tests\Feature\Admin;

use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManagementNetPricingMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh')->assertExitCode(0);
        $this->beforeApplicationDestroyed(function () {
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_net_conversion_and_rollback_preserve_catalog_totals_and_historical_orders(): void
    {
        $migration = require database_path('migrations/2026_12_15_170000_convert_management_prices_to_net.php');
        $migration->down();
        $settings = SystemSetting::query()->firstOrCreate([], ['trial_duration_months' => 2]);
        $settings->update(['subscription_tax_rate' => 18, 'multi_management_monthly_price' => 590,
            'multi_management_yearly_price' => 5900, 'additional_apartment_monthly_price' => 118,
            'additional_apartment_yearly_price' => null, 'multi_management_sales_enabled' => false]);
        $order = UserSubscription::factory()->create(['user_id' => User::factory()->create()->id,
            'product_code' => UserSubscription::PRODUCT_MULTI_APARTMENT, 'price' => 590, 'net_amount' => 500, 'tax_rate' => 18, 'tax_amount' => 90]);
        $snapshot = $order->refresh()->getRawOriginal();
        $migration->up();
        $settings->refresh();
        $this->assertEquals(500, (float) $settings->multi_management_monthly_price);
        $this->assertEquals(5000, (float) $settings->multi_management_yearly_price);
        $this->assertEquals(100, (float) $settings->additional_apartment_monthly_price);
        $this->assertNull($settings->additional_apartment_yearly_price);
        $this->assertFalse($settings->multi_management_sales_enabled);
        $quote = \App\Support\MultiApartmentManagement::quote('monthly');
        $this->assertEquals(590, $quote['amount']);
        $this->assertEquals(500, $quote['net_amount']);
        $this->assertSame($snapshot, $order->fresh()->getRawOriginal());
        $migration->down();
        $settings->refresh();
        $this->assertEquals(590, (float) $settings->multi_management_monthly_price);
        $this->assertEquals(5900, (float) $settings->multi_management_yearly_price);
        $this->assertEquals(118, (float) $settings->additional_apartment_monthly_price);
        $this->assertNull($settings->additional_apartment_yearly_price);
        $this->assertSame($snapshot, $order->fresh()->getRawOriginal());
        $migration->up();
    }
}
