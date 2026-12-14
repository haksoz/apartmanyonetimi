<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Apartment;
use App\Models\CashTransaction;
use App\Models\Category;
use App\Models\Package;
use App\Models\Unit;
use App\Models\User;
use App\Support\CurrentApartment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApartmentWizardTest extends TestCase
{
    use RefreshDatabase;

    private function createOwnerWithApartment(): array
    {
        $package = Package::factory()->create(['apartment_limit' => 5]);
        $user = User::factory()->withMembershipDocuments()->withSubscription($package)->create();
        $apartment = Apartment::factory()->forUser($user)->create();
        $user->apartments()->attach($apartment->id, ['role' => 'owner', 'is_active' => true]);

        return [$user, $apartment];
    }

    public function test_wizard_creates_cash_box_and_redirects_to_units(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();

        $response = $this->actingAs($user)
            ->post(route('apartments.wizard.cash-box.store', $apartment), [
                'name' => 'Ana Kasa',
                'bank_name' => 'Ziraat Bankası',
                'iban' => 'TR000123456789',
            ]);

        $response->assertRedirect(route('apartments.wizard.units', $apartment));
        $this->assertDatabaseHas('cash_boxes', [
            'apartment_id' => $apartment->id,
            'name' => 'Ana Kasa',
        ]);
    }

    public function test_cash_box_step_suggests_nakit_kasa(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();
        $apartment->update(['account_opening_date' => '2026-01-01']);

        $this->actingAs($user)
            ->get(route('apartments.wizard.cash-box', $apartment))
            ->assertOk()
            ->assertSee('value="Nakit Kasa"', false)
            ->assertSee('01.01.2026')
            ->assertDontSee('name="opening_date"', false)
            ->assertSee('id="opening-balance-details" class="min-w-0"  hidden disabled', false);
    }

    public function test_zero_opening_balance_ignores_unused_direction_and_date(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();

        $this->actingAs($user)->post(route('apartments.wizard.cash-box.store', $apartment), [
            'name' => 'Nakit Kasa',
            'opening_balance' => '0',
            'opening_side' => 'expense',
            'opening_date' => 'geçersiz',
        ])->assertRedirect(route('apartments.wizard.units', $apartment))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cash_boxes', ['apartment_id' => $apartment->id, 'name' => 'Nakit Kasa']);
        $this->assertDatabaseMissing('cash_transactions', ['apartment_id' => $apartment->id]);
    }

    public function test_opening_balance_requires_direction_and_uses_the_apartment_opening_date(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();
        $apartment->update(['account_opening_date' => '2026-01-01']);
        $url = route('apartments.wizard.cash-box.store', $apartment);
        $payload = ['name' => 'Nakit Kasa', 'opening_balance' => '0.005'];

        $this->actingAs($user)->post($url, $payload)->assertSessionHasErrors('opening_side');
        $this->assertDatabaseMissing('cash_boxes', ['apartment_id' => $apartment->id]);

        $this->post($url, $payload + ['opening_side' => 'expense', 'opening_date' => '2026-06-01'])
            ->assertRedirect(route('apartments.wizard.units', $apartment));

        $this->assertDatabaseHas('cash_transactions', [
            'apartment_id' => $apartment->id,
            'type' => 'expense',
            'description' => 'Açılış bakiyesi',
            'amount' => '0.01',
        ]);
        $openingTransaction = CashTransaction::query()->where('apartment_id', $apartment->id)->sole();
        $this->assertSame('2026-01-01', $openingTransaction->transaction_date->toDateString());
    }

    public function test_cash_box_step_redirects_to_units_when_cash_box_exists(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();
        \App\Models\CashBox::create(['apartment_id' => $apartment->id, 'name' => 'Ana Kasa', 'is_active' => true]);

        $this->actingAs($user)
            ->get(route('apartments.wizard.cash-box', $apartment))
            ->assertRedirect(route('apartments.wizard.units', $apartment));
    }

    public function test_units_step_redirects_to_cash_box_when_no_cash_box(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();

        $this->actingAs($user)
            ->get(route('apartments.wizard.units', $apartment))
            ->assertRedirect(route('apartments.wizard.cash-box', $apartment));
    }

    public function test_skip_units_marks_step_completed_and_redirects_to_categories(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();
        \App\Models\CashBox::create(['apartment_id' => $apartment->id, 'name' => 'Ana Kasa', 'is_active' => true]);

        $response = $this->actingAs($user)
            ->post(route('apartments.wizard.units.skip', $apartment));

        $response->assertRedirect(route('apartments.wizard.categories', $apartment));
        $apartment->refresh();
        $this->assertNotNull($apartment->setup_units_completed_at);
    }

    public function test_store_units_updates_units_and_marks_step_completed(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();
        \App\Models\CashBox::create(['apartment_id' => $apartment->id, 'name' => 'Ana Kasa', 'is_active' => true]);

        $unitOne = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '01']);
        $unitTwo = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '02']);

        $response = $this->actingAs($user)
            ->post(route('apartments.wizard.units.store', $apartment), [
                'units' => [
                    $unitOne->id => ['square_meters' => 100, 'share_coefficient' => 0.5],
                    $unitTwo->id => ['square_meters' => 120, 'share_coefficient' => 0.6],
                ],
            ]);

        $response->assertRedirect(route('apartments.wizard.categories', $apartment));
        $apartment->refresh();
        $this->assertNotNull($apartment->setup_units_completed_at);

        $this->assertDatabaseHas('units', [
            'id' => $unitOne->id,
            'square_meters' => 100,
            'share_coefficient' => 0.5,
        ]);
    }

    public function test_units_accept_manual_comma_and_dot_decimals_and_preserve_optional_empty_values(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();
        \App\Models\CashBox::create(['apartment_id' => $apartment->id, 'name' => 'Ana Kasa', 'is_active' => true]);
        $payload = [];
        $expected = [];
        foreach ([['125,50', '0,1250', '125.50', '0.1250'], ['80.25', '1.2345', '80.25', '1.2345'], ['', '', null, null], ['0', '0', '0.00', '0.0000']] as $index => $values) {
            $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => (string) ($index + 1)]);
            $payload[$unit->id] = ['square_meters' => $values[0], 'share_coefficient' => $values[1]];
            $expected[$unit->id] = array_slice($values, 2);
        }
        $this->actingAs($user)->get(route('apartments.wizard.units', $apartment))->assertOk()
            ->assertSee('type="text" inputmode="decimal"', false)
            ->assertDontSee('type="number"', false);
        $this->post(route('apartments.wizard.units.store', $apartment), ['units' => $payload])
            ->assertSessionHasNoErrors()->assertRedirect(route('apartments.wizard.categories', $apartment));
        foreach ($expected as $id => [$squareMeters, $shareCoefficient]) {
            $unit = Unit::findOrFail($id);
            $this->assertSame($squareMeters, $unit->square_meters);
            $this->assertSame($shareCoefficient, $unit->share_coefficient);
        }
    }

    public function test_units_reject_invalid_decimal_values_without_changing_saved_values(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();
        \App\Models\CashBox::create(['apartment_id' => $apartment->id, 'name' => 'Ana Kasa', 'is_active' => true]);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1', 'square_meters' => 100, 'share_coefficient' => 1]);
        foreach (['1,2,3', '-0,5', 'abc', ['unexpected']] as $invalid) {
            $this->actingAs($user)->post(route('apartments.wizard.units.store', $apartment), [
                'units' => [$unit->id => ['square_meters' => $invalid, 'share_coefficient' => $invalid]],
            ])->assertSessionHasErrors(['units.'.$unit->id.'.square_meters', 'units.'.$unit->id.'.share_coefficient']);
            $this->assertSame('100.00', $unit->fresh()->square_meters);
            $this->assertSame('1.0000', $unit->fresh()->share_coefficient);
            $this->assertNull($apartment->fresh()->setup_units_completed_at);
        }
    }

    public function test_categories_step_redirects_to_units_when_units_not_completed(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();
        \App\Models\CashBox::create(['apartment_id' => $apartment->id, 'name' => 'Ana Kasa', 'is_active' => true]);

        $this->actingAs($user)
            ->get(route('apartments.wizard.categories', $apartment))
            ->assertRedirect(route('apartments.wizard.units', $apartment));
    }

    public function test_categories_step_lists_defaults_in_saved_order_before_unsorted_categories(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();
        \App\Models\CashBox::create(['apartment_id' => $apartment->id, 'name' => 'Ana Kasa', 'is_active' => true]);
        $apartment->update(['setup_units_completed_at' => now()]);
        \App\Models\Category::createDefaultsFor($apartment->id);
        \App\Models\Category::create([
            'apartment_id' => $apartment->id,
            'name' => 'Yakıt',
            'type' => \App\Models\Category::TYPE_EXPENSE,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get(route('apartments.wizard.categories', $apartment))
            ->assertOk()
            ->assertSeeInOrder([
                'Aidat',
                'Demirbaş',
                'Elektrik',
                'Temizlik',
                'Su',
                'Asansör',
                'Yönetim',
                'Bakım',
                'Diğer',
                'Yakıt',
            ]);
    }

    public function test_store_category_adds_category_and_redirects_back(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();
        \App\Models\CashBox::create(['apartment_id' => $apartment->id, 'name' => 'Ana Kasa', 'is_active' => true]);
        $apartment->update(['setup_units_completed_at' => now()]);

        $response = $this->actingAs($user)
            ->post(route('apartments.wizard.categories.store', $apartment), [
                'name' => 'Bakım Onarım',
                'allow_malik_payi' => '1',
                'allow_expense' => '1',
            ]);

        $response->assertRedirect(route('apartments.wizard.categories', $apartment));
        $this->assertDatabaseHas('categories', [
            'apartment_id' => $apartment->id,
            'name' => 'Bakım Onarım',
            'type' => 'all',
            'allow_aidat' => false,
            'allow_malik_payi' => true,
            'allow_expense' => true,
        ]);
    }

    public function test_categories_step_shows_all_three_usage_permissions_and_ignores_legacy_type(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();
        \App\Models\CashBox::create(['apartment_id' => $apartment->id, 'name' => 'Ana Kasa', 'is_active' => true]);
        $apartment->update(['setup_units_completed_at' => now()]);

        $this->actingAs($user)
            ->get(route('apartments.wizard.categories', $apartment))
            ->assertOk()
            ->assertSee('Aidatlar (Daire Sakini Borçlandırma)')
            ->assertSee('Aidatlar (Kat Maliki Borçlandırma)')
            ->assertDontSee('name="allow_masraf_yansitma"', false)
            ->assertDontSee('name="allow_ceza"', false)
            ->assertDontSee('name="allow_faiz"', false)
            ->assertSee('Gider')
            ->assertDontSee('name="type"', false);

        $this->actingAs($user)
            ->post(route('apartments.wizard.categories.store', $apartment), [
                'name' => 'Ortak Enerji',
                'type' => 'income',
                'allow_aidat' => '1',
                'allow_expense' => '1',
            ])
            ->assertRedirect(route('apartments.wizard.categories', $apartment));

        $this->assertDatabaseHas('categories', [
            'apartment_id' => $apartment->id,
            'name' => 'Ortak Enerji',
            'type' => \App\Models\Category::TYPE_ALL,
            'allow_aidat' => true,
            'allow_expense' => true,
            'allow_malik_payi' => false,
        ]);
        $this->assertSame(['aidat'], \App\Models\Category::where('apartment_id', $apartment->id)->where('name', 'Ortak Enerji')->firstOrFail()->expense_relations);
        $this->post(route('apartments.wizard.categories.store', $apartment), [
            'name' => 'Yalnız Gider', 'allow_expense' => '1',
        ])->assertSessionHasErrors('allow_expense');
        $this->assertDatabaseMissing('categories', ['apartment_id' => $apartment->id, 'name' => 'Yalnız Gider']);
    }

    public function test_finish_completes_setup_and_redirects_to_dashboard(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();
        \App\Models\CashBox::create(['apartment_id' => $apartment->id, 'name' => 'Ana Kasa', 'is_active' => true]);
        $apartment->update(['setup_units_completed_at' => now()]);

        $response = $this->actingAs($user)
            ->post(route('apartments.wizard.finish', $apartment));

        $response->assertRedirect(route('dashboard'));
        $apartment->refresh();
        $this->assertNotNull($apartment->setup_completed_at);
        $this->assertEquals($apartment->id, session(CurrentApartment::SESSION_KEY));
    }

    public function test_non_owner_cannot_access_wizard(): void
    {
        $package = Package::factory()->create(['apartment_limit' => 5]);
        $owner = User::factory()->withSubscription($package)->create();
        $apartment = Apartment::factory()->forUser($owner)->create();
        $owner->apartments()->attach($apartment->id, ['role' => 'owner', 'is_active' => true]);

        $otherUser = User::factory()->create();
        $otherUser->apartments()->attach($apartment->id, ['role' => 'manager', 'is_active' => true]);

        $this->actingAs($otherUser)
            ->get(route('apartments.wizard.cash-box', $apartment))
            ->assertForbidden();
    }

    public function test_dashboard_redirects_to_wizard_when_setup_incomplete(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();

        $this->withSession([CurrentApartment::SESSION_KEY => $apartment->id])
            ->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('apartments.wizard.cash-box', $apartment));
    }

    public function test_switch_apartment_redirects_to_wizard_when_setup_incomplete(): void
    {
        [$user, $apartment] = $this->createOwnerWithApartment();

        $this->actingAs($user)
            ->post(route('current-apartment.update'), ['apartment_id' => $apartment->id])
            ->assertRedirect(route('apartments.wizard.cash-box', $apartment));
    }
}
