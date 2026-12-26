<?php

namespace Tests\Feature\Admin;

use App\Models\Apartment;
use App\Models\Category;
use App\Models\DuePlan;
use App\Models\ExpensePlan;
use App\Models\Feature;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserSubscription;
use App\Support\CurrentApartment;
use App\Support\FeatureCatalog;
use App\Support\FeatureGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeatureAccessCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function building(): array
    {
        $user = User::factory()->withMembershipDocuments()->withPaymentContact()->create();
        $apartment = Apartment::factory()->forUser($user)->create(['unit_count' => 2, 'setup_completed_at' => now()]);
        $apartment->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
        Category::createDefaultsFor($apartment->id);
        $apartment->refresh();
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);
        return [$user, $apartment];
    }

    public function test_admin_groups_working_features_and_rejects_unconnected_settings(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.commercial.index'))->assertOk()
            ->assertSee('Otomasyon ve planlama')->assertSee('Borçlandırma ve dağıtım')->assertSee('Gider belgesi yükleme')
            ->assertSee('Temel ve Apartman Plus')->assertSee('Yalnız Apartman Plus')->assertSee('Ayrıca değerlendirilecek özellikler (6)');
        $unused = Feature::where('key', 'late_fee')->firstOrFail();
        $before = $unused->access;
        $this->patchJson(route('admin.commercial.features.update', $unused), ['access' => 'free'])->assertUnprocessable();
        $this->assertSame($before, $unused->fresh()->access);
        $feature = Feature::where('key', 'documents')->firstOrFail();
        $this->patchJson(route('admin.commercial.features.update', $feature), ['access' => 'free'])->assertOk();
        $this->assertSame('free', $feature->fresh()->access);
    }

    public function test_default_policy_separates_basic_reports_from_plus_features_and_account_capacity(): void
    {
        [$user, $apartment] = $this->building();
        foreach (FeatureCatalog::DEFINITIONS as $key => $definition) {
            $this->assertSame($definition[3], Feature::where('key', $key)->value('access'));
            $this->assertSame($definition[3] === 'free', FeatureGate::allows($apartment, $key, $user));
        }
        UserSubscription::factory()->create(['user_id' => $user->id, 'product_code' => UserSubscription::PRODUCT_MULTI_APARTMENT]);
        $this->assertFalse(FeatureGate::allows($apartment, 'auto_dues', $user));
        $this->grantPaidFeatures($apartment);
        foreach (array_keys(FeatureCatalog::DEFINITIONS) as $key) $this->assertTrue(FeatureGate::allows($apartment, $key, $user));
        $apartment->subscriptionItems()->update(['expires_at' => now()->subDay()]);
        $this->assertFalse(FeatureGate::allows($apartment, 'documents', $user));
        $this->assertTrue(FeatureGate::allows($apartment, 'report_overdue', $user));
    }

    public function test_basic_customer_can_read_existing_plans_but_cannot_modify_or_generate(): void
    {
        [$user, $apartment] = $this->building();
        $plan = DuePlan::create(['apartment_id' => $apartment->id, 'category_id' => $apartment->default_aidat_category_id,
            'name' => 'Geçmiş Aidat Planı', 'plan_year' => now()->year, 'amount_type' => 'monthly', 'monthly_amount' => 100,
            'distribution_type' => 'equal', 'due_day' => 20, 'generate_day' => 1, 'is_active' => true]);
        $this->get(route('financial-plans.index'))->assertOk()
            ->assertSee($plan->name)
            ->assertSee('Plus’ı incele ve satın al')
            ->assertSee(route('subscriber.apartments.show', $apartment), false)
            ->assertDontSee('id="open-plan-type-picker"', false);
        $this->get(route('due-plans.index', $plan->pageParameters()))->assertOk()->assertSee('Görüntüleme modu')->assertDontSee('>Düzenle</a>', false);
        $this->post(route('due-plans.generate-month', $plan), ['period' => now()->format('Y-m')])->assertForbidden();
        $this->get(route('financial-plans.create'))->assertForbidden();
        $category = Category::where('apartment_id', $apartment->id)->where('allow_expense', true)->firstOrFail();
        $supplier = $apartment->accounts()->create(['type' => 'supplier', 'name' => 'Tedarikçi', 'is_active' => true]);
        $expense = ExpensePlan::create(['apartment_id' => $apartment->id, 'name' => 'Geçmiş Gider Planı',
            'category_id' => $category->id, 'account_id' => $supplier->id, 'amount' => 100, 'start_date' => now()->startOfMonth(),
            'generate_day' => 1, 'generation_mode' => 'on_schedule', 'is_active' => true]);
        $this->get(route('expense-plans.show', $expense))->assertOk()->assertSee('Görüntüleme modu')->assertDontSee('>Düzenle</a>', false);
        $this->put(route('expense-plans.update', $expense), [])->assertForbidden();
        $this->get(route('expense-plans.show', ['expensePlan' => $expense, 'edit' => 1]))->assertForbidden();
        $other = Apartment::factory()->create();
        $expense->update(['apartment_id' => $other->id]);
        $this->get(route('expense-plans.show', $expense))->assertNotFound();
        $this->assertDatabaseCount('dues', 0);
    }

    public function test_public_and_purchase_benefits_follow_actual_access_and_sales_status(): void
    {
        $this->get(route('pricing'))->assertOk()->assertSee('Gider belgesi yükleme')->assertSee('416,67 ₺')
            ->assertDontSee('Fiyat henüz belirlenmedi')->assertDontSee('Henüz satışa açılmadı.');
        Feature::where('key', 'documents')->update(['access' => 'free']);
        SystemSetting::firstOrCreate([], ['trial_duration_months' => 2])->update(['multi_management_sales_enabled' => false]);
        $this->get(route('pricing'))->assertOk()->assertDontSee('Gider belgesi yükleme')->assertSee('AidatCep Çoklu Yönetim şu anda satışa kapalı.');
        [$user, $apartment] = $this->building();
        $this->assertTrue(FeatureGate::allows($apartment, 'documents', $user));
        $this->get(route('reports.overdue'))->assertOk();
        $this->get(route('reports.overdue.export', ['type' => 'excel']))->assertForbidden();
    }
}
