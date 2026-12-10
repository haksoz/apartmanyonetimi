<?php

namespace Tests\Feature;

use App\Models\Apartment;
use App\Models\ConsumptionPeriod;
use App\Models\ConsumptionSetting;
use App\Models\Unit;
use App\Models\UnitConsumption;
use App\Models\User;
use App\Support\CurrentApartment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MeterModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setupApartment(string $role = 'owner'): array
    {
        config(['meters.heating_enabled' => true]);
        $user = User::factory()->create();
        $apartment = Apartment::create(['user_id' => $user->id, 'name' => 'Tüketim Test', 'unit_count' => 3]);
        $apartment->members()->attach($user->id, ['role' => $role]);
        $unit = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '1']);
        $this->actingAs($user)->withSession([CurrentApartment::SESSION_KEY => $apartment->id]);

        return [$apartment, $unit];
    }

    protected function read(array $values, array $initials = [], int $month = 2, string $type = 'cold_water')
    {
        $apartmentId = session(CurrentApartment::SESSION_KEY);
        $start = sprintf('2026-%02d-01', $month);
        $end = sprintf('2026-%02d-01', $month + 1);
        $setting = ConsumptionSetting::forType($apartmentId, $type);

        return $this->post(route('meters.readings.store'), ['start_date' => $start, 'end_date' => $end, 'consumption_type' => $type,
            'values' => $values, 'initials' => $initials, 'method' => $setting->method, 'measurement_unit' => $setting->measurement_unit]);
    }

    public function test_all_units_are_available_with_defaults_without_meter_setup(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '2']);
        foreach (array_diff_key(ConsumptionSetting::TYPES, ['electricity' => true]) as $type => $label) {
            $response = $this->get(route('meters.index', ['consumption_type' => $type]));
            $response->assertOk()->assertSee($label)->assertSee('Daire 1')->assertSee('Daire 2')->assertDontSee('Sayaç Ekle');
            $this->assertSame($type === 'heating' ? 'TL' : ConsumptionSetting::UNITS[$type], $response->viewData('setting')->measurement_unit);
        }
        $this->assertDatabaseCount('consumption_settings', 0);
        $this->get('/meters/create')->assertNotFound();
        $this->get('/meters/1/edit')->assertNotFound();
    }

    public function test_measurement_settings_have_a_dedicated_page(): void
    {
        $this->setupApartment();
        $type = ['consumption_type' => 'hot_water'];
        $settingsUrl = route('meters.settings', $type);

        $this->get(route('meters.index', $type))->assertOk()
            ->assertSee($settingsUrl)
            ->assertDontSee('Ayarları Kaydet');

        $this->get($settingsUrl)->assertOk()->assertSee('Ayarları Kaydet');

        $this->put(route('meters.settings.update'), $type + [
            'method' => 'direct',
            'measurement_unit' => 'litre',
        ])->assertRedirect($settingsUrl);

        $this->get($settingsUrl)->assertOk()->assertSee('value="litre"', false);
    }

    public function test_custom_types_are_scoped_and_keep_their_history_when_deactivated(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        $data = ['name' => 'Ofis Elektrik Tüketimi', 'measurement_unit' => 'kWh', 'method' => 'index'];
        $this->get(route('meters.index'))->assertOk()->assertSee('Yeni Tüketim Türü Ekle')->assertDontSee('consumption_type=electricity', false);
        $this->get(route('meters.types.index'))->assertOk()->assertDontSee('Hazır Gider Paylaşım');
        $this->post(route('meters.types.store'), [...$data, 'method' => 'amount'])->assertSessionHasErrors('method');
        $this->post(route('meters.types.store'), $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('meters.types.store'), [...$data, 'name' => ' ofis   elektrik tüketimi '])->assertSessionHasErrors('name');
        $this->post(route('meters.types.store'), [...$data, 'name' => 'Soğuk Su'])->assertSessionHasErrors('name');
        $this->post(route('meters.types.store'), [...$data, 'name' => 'Araç Şarj Tüketimi', 'method' => 'direct'])->assertSessionHasNoErrors();
        $custom = ConsumptionSetting::customTypes($apartment->id)->where('name', $data['name'])->sole();
        $otherType = ConsumptionSetting::customTypes($apartment->id)->where('name', 'Araç Şarj Tüketimi')->sole();
        $type = $custom->consumption_type;
        $this->get(route('meters.index', ['consumption_type' => $type]))->assertOk()->assertSee($data['name'])->assertSee('Araç Şarj Tüketimi')
            ->assertDontSee('Hazır Gider Paylaşım');
        $this->delete(route('meters.types.destroy', $otherType->consumption_type))->assertSessionHasNoErrors();
        $this->assertModelMissing($otherType);

        $this->read([$unit->id => '11.2500'], [$unit->id => '10.0000'], 2, $type)->assertSessionHasNoErrors();
        $this->read([$unit->id => '14.0000'], [], 3, $type)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('unit_consumptions', ['consumption_type' => $type, 'previous_value' => '11.2500', 'consumption' => '2.7500']);
        $this->put(route('meters.settings.update'), ['consumption_type' => $type, 'measurement_unit' => 'Wh', 'method' => 'direct'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('consumption_periods', ['consumption_type' => $type, 'measurement_unit' => 'kWh', 'method' => 'index']);
        $this->delete(route('meters.types.destroy', $type))->assertSessionHasErrors('type');
        $this->patch(route('meters.types.status', $type), ['is_active' => 0])->assertSessionHasNoErrors();
        $this->get(route('meters.index'))->assertOk()->assertDontSee($data['name']);
        $this->get(route('meters.history', ['consumption_type' => $type]))->assertOk()->assertSee($data['name']);
        $period = ConsumptionPeriod::where('consumption_type', $type)->orderBy('id')->firstOrFail();
        $this->get(route('meters.history.detail', $period))->assertOk()->assertSee($data['name'])->assertSee('1.2500');
        $this->read([$unit->id => '20'], [], 4, $type)->assertForbidden();
        $this->put(route('meters.settings.update'), ['consumption_type' => $type, 'measurement_unit' => 'kWh', 'method' => 'index'])->assertForbidden();
        $this->patch(route('meters.types.status', $type), ['is_active' => 1])->assertSessionHasNoErrors();

        [$secondApartment] = $this->setupApartment();
        $this->get(route('meters.types.index'))->assertOk()->assertDontSee($data['name']);
        $this->patch(route('meters.types.status', $type), ['is_active' => 0])->assertNotFound();
        $this->delete(route('meters.types.destroy', $type))->assertNotFound();
        $this->get(route('meters.history.detail', $period))->assertNotFound();
        $this->post(route('meters.types.store'), $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('consumption_settings', ['apartment_id' => $secondApartment->id, 'name' => $data['name']]);
        $this->setupApartment('member');
        $this->get(route('meters.types.index'))->assertForbidden();
        $this->post(route('meters.types.store'), $data)->assertForbidden();
    }

    public function test_initial_index_auto_previous_zero_missing_and_duplicates(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        $second = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '2']);
        $this->read([$unit->id => '100'])->assertSessionHasErrors('initials.'.$unit->id);
        $this->read([$unit->id => '100.1235', $second->id => ''], [$unit->id => '100.1234'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('unit_consumptions', ['unit_id' => $unit->id, 'consumption' => '0.0001']);
        $this->assertDatabaseMissing('unit_consumptions', ['unit_id' => $second->id]);
        $response = $this->get(route('meters.index'));
        $response->assertOk()->assertSee('100.1235');
        $this->read([$unit->id => '100.1235'], [$unit->id => '0'], 3)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('unit_consumptions', ['unit_id' => $unit->id, 'consumption_period_id' => ConsumptionPeriod::where('start_date', '2026-03-01')->value('id'), 'previous_value' => '100.1235', 'consumption' => 0]);
        $this->read([$unit->id => '110'])->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('unit_consumptions', 2);
    }

    public function test_disabled_heating_tab_rejects_writes_and_keeps_history_readable(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        $this->read([$unit->id => '5.01'], [], 2, 'heating')->assertSessionHasNoErrors();
        config(['meters.heating_enabled' => false]);

        $this->get(route('meters.index', ['consumption_type' => 'heating']))->assertOk()
            ->assertSee('Bu özellik geliştirme aşamasındadır.')->assertDontSee('Ayarları Kaydet')->assertDontSee('Tutarları Kaydet');
        $this->put(route('meters.settings.update'), ['consumption_type' => 'heating', 'method' => 'direct', 'measurement_unit' => 'Pay birimi'])->assertForbidden();
        $this->read([$unit->id => '9.00'], [], 3, 'heating')->assertForbidden();
        $this->assertDatabaseCount('unit_consumptions', 1);
        $this->get(route('meters.history.detail', ConsumptionPeriod::sole()->id))->assertOk()->assertSee('5,01 TL');
    }

    public function test_heating_defaults_to_amount_and_saves_exact_cents_without_financial_records(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        $this->read([$unit->id => ''], [], 2, 'heating')->assertSessionHasErrors('values');
        $this->read([$unit->id => '1.001'], [], 2, 'heating')->assertSessionHasErrors('values.'.$unit->id);
        $second = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '2']);
        $this->get(route('meters.index', ['consumption_type' => 'heating']))->assertOk()
            ->assertSee('Hazır Gider Paylaşım Tutarı (TL)')->assertSee('Tutarları Kaydet');
        $this->read([$unit->id => '0', $second->id => '105.19'], [], 2, 'heating')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('unit_consumptions', ['unit_id' => $unit->id, 'method' => 'amount', 'expense_amount' => '0.00', 'consumption' => 0]);
        $this->assertDatabaseHas('unit_consumptions', ['unit_id' => $second->id, 'expense_amount' => '105.19', 'consumption' => 0]);
        $this->get(route('meters.history.detail', ConsumptionPeriod::sole()->id))->assertOk()->assertSee('105,19 TL');
        $this->get(route('meters.history'))->assertOk()->assertSee('105,19 TL');
        foreach (['dues', 'due_batches', 'account_transactions', 'expenses'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->put(route('meters.settings.update'), ['consumption_type' => 'cold_water', 'method' => 'amount'])->assertSessionHasErrors('method');
    }

    public function test_existing_heating_setting_and_measurements_are_preserved(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        ConsumptionSetting::create(['apartment_id' => $apartment->id, 'consumption_type' => 'heating', 'method' => 'direct', 'measurement_unit' => 'Pay birimi']);
        $this->read([$unit->id => '1.2345'], [], 2, 'heating')->assertSessionHasNoErrors();
        $this->put(route('meters.settings.update'), ['consumption_type' => 'heating', 'method' => 'amount'])->assertSessionHasNoErrors();
        $this->read([$unit->id => '30.12'], [], 3, 'heating')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('unit_consumptions', ['method' => 'direct', 'consumption' => '1.2345', 'expense_amount' => null]);
        $this->assertDatabaseHas('unit_consumptions', ['method' => 'amount', 'expense_amount' => '30.12']);
    }

    public function test_shared_settings_change_without_rewriting_history_and_stale_forms_fail(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        $this->read([$unit->id => '120'], [$unit->id => '100'])->assertSessionHasNoErrors();
        $this->put(route('meters.settings.update'), ['consumption_type' => 'cold_water', 'method' => 'direct', 'measurement_unit' => 'litre'])->assertSessionHasNoErrors();
        $this->read([$unit->id => '40'], [], 3)->assertSessionHasNoErrors();
        $this->post(route('meters.readings.store'), ['period_id' => ConsumptionPeriod::where('start_date', '2026-03-01')->value('id'), 'consumption_type' => 'cold_water', 'method' => 'index', 'measurement_unit' => 'm³', 'values' => [$unit->id => '130']])->assertSessionHasErrors('period_id');
        $this->assertDatabaseHas('unit_consumptions', ['consumption_period_id' => ConsumptionPeriod::where('start_date', '2026-02-01')->value('id'), 'measurement_unit' => 'm³', 'method' => 'index', 'consumption' => 20]);
        $this->assertDatabaseHas('unit_consumptions', ['consumption_period_id' => ConsumptionPeriod::where('start_date', '2026-03-01')->value('id'), 'measurement_unit' => 'litre', 'method' => 'direct', 'consumption' => 40]);
        $response = $this->get(route('meters.history'));
        $response->assertOk();
        $this->assertCount(2, $response->viewData('periodSummaries'));
    }

    public function test_previous_periods_and_gaps_in_history_cannot_be_filled_from_entry_screen(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        $this->read([$unit->id => '150'], [$unit->id => '100'], 3)->assertSessionHasNoErrors();
        $this->read([$unit->id => '120'], [$unit->id => '100'], 2)->assertSessionHasErrors('start_date');
        $this->read([$unit->id => '121'], [$unit->id => '100'], 1)->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('consumption_periods', 1);
        $this->assertDatabaseCount('unit_consumptions', 1);
        $this->read([$unit->id => '160.00001'], [], 4)->assertSessionHasErrors();
        $this->read([$unit->id => '-1'], [], 4)->assertSessionHasErrors();
        $this->read([$unit->id => '160'], [], 4)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('unit_consumptions', ['consumption' => 10]);
    }

    private function useLegacyHeating(Apartment $apartment): void
    {
        ConsumptionSetting::create(['apartment_id' => $apartment->id, 'consumption_type' => 'heating',
            'method' => 'direct', 'measurement_unit' => 'Pay birimi']);
    }

    public function test_apartment_isolation_history_filters_and_member_authorization(): void
    {
        [$other, $foreign] = $this->setupApartment();
        $this->useLegacyHeating($other);
        $this->read([$foreign->id => '4'], [], 2, 'heating')->assertSessionHasNoErrors();
        [$apartment, $unit] = $this->setupApartment();
        $this->useLegacyHeating($apartment);
        $this->read([$foreign->id => '10'], [], 2, 'heating')->assertSessionHasErrors('values.'.$foreign->id);
        $this->read([$unit->id => '5'], [], 2, 'heating')->assertSessionHasNoErrors();
        $this->get(route('meters.history'))->assertOk();
        $response = $this->get(route('meters.history', ['consumption_type' => 'heating']));
        $response->assertOk();
        $this->assertCount(1, $response->viewData('periodSummaries'));
        $this->assertEquals(5, $response->viewData('periodSummaries')->first()->total);
        $this->get(route('meters.history', ['consumption_type' => 'electricity']))->assertOk()->assertSee('Seçili filtrelerde ölçüm bulunamadı.');
        $this->setupApartment('member');
        $this->get(route('meters.index'))->assertForbidden();
        $this->get(route('meters.history'))->assertForbidden();
        $this->read([1 => '0'])->assertForbidden();
        $this->put(route('meters.settings.update'))->assertForbidden();
    }

    public function test_database_prevents_duplicate_unit_type_period_records(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        $this->useLegacyHeating($apartment);
        $this->read([$unit->id => '10'], [], 2, 'heating')->assertSessionHasNoErrors();
        $record = UnitConsumption::first()->replicate();
        $this->expectException(UniqueConstraintViolationException::class);
        $record->save();
    }

    public function test_consumption_belongs_to_unit_and_no_financial_records_are_created(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        $this->useLegacyHeating($apartment);
        $before = [];
        foreach (['dues', 'expenses', 'payments'] as $table) {
            $before[$table] = DB::table($table)->count();
        }
        $this->read([$unit->id => '3.125'], [], 2, 'heating')->assertSessionHasNoErrors();
        $unit->update(['resident_name' => 'Yeni Sakin', 'owner_account_id' => null, 'occupant_account_id' => null]);
        $this->assertSame($unit->id, UnitConsumption::first()->unit_id);
        $this->get(route('meters.history.detail', UnitConsumption::first()->consumption_period_id))->assertOk()->assertSee('3.1250');
        foreach ($before as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
    }

    public function test_single_save_creates_period_and_blocks_reusing_it_even_for_missing_units(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        $second = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '2']);
        $data = ['consumption_type' => 'cold_water', 'start_date' => '2026-01-18', 'end_date' => '2026-02-23', 'method' => 'index', 'measurement_unit' => 'm³'];
        $this->get(route('meters.index'))->assertOk()->assertSee('Daire 1')->assertSee('Daire 2')->assertDontSee('Dönem Oluştur');
        $this->post(route('meters.readings.store'), [...$data, 'values' => [$unit->id => '135'], 'initials' => [$unit->id => '120']])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('consumption_periods', 1);
        $this->assertDatabaseHas('unit_consumptions', ['unit_id' => $unit->id, 'consumption' => 15]);
        $period = ConsumptionPeriod::first();
        $this->get(route('meters.index', ['period_id' => $period->id]))->assertRedirect(route('meters.history.detail', $period->id));
        $this->get(route('meters.index'))->assertOk()->assertDontSee('Dönemi Göster')->assertDontSee('name="period_id"', false)->assertSee('name="start_date"', false)->assertSee('Daire 1');
        $this->post(route('meters.readings.store'), [...$data, 'values' => [$second->id => '0'], 'initials' => [$second->id => '0']])->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('consumption_periods', 1);
        $this->assertDatabaseCount('unit_consumptions', 1);
        $this->post(route('meters.readings.store'), [...$data, 'values' => [$unit->id => '140']])->assertSessionHasErrors('start_date');
        $this->get(route('meters.index'))->assertViewHas('suggestedStart', '2026-02-23')->assertSee('135.0000');
    }

    public function test_failed_or_empty_submission_does_not_create_period(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        $data = ['consumption_type' => 'cold_water', 'start_date' => '2026-01-18', 'end_date' => '2026-02-23', 'method' => 'index', 'measurement_unit' => 'm³'];
        $this->post(route('meters.readings.store'), [...$data, 'values' => [$unit->id => '']])->assertSessionHasErrors();
        $this->assertDatabaseCount('consumption_periods', 0);
        $this->post(route('meters.readings.store'), [...$data, 'values' => [$unit->id => '10'], 'initials' => [$unit->id => '20']])->assertSessionHasErrors();
        $this->assertDatabaseCount('consumption_periods', 0);
        $this->assertDatabaseCount('unit_consumptions', 0);
        $this->post(route('meters.readings.store'), [...$data, 'values' => [$unit->id => '20'], 'initials' => [$unit->id => '10']])->assertSessionHasNoErrors();
        $this->post(route('meters.readings.store'), [...$data, 'start_date' => '2026-02-01', 'end_date' => '2026-03-10', 'values' => [$unit->id => '30']])->assertSessionHasErrors('start_date');
        $this->assertDatabaseCount('consumption_periods', 1);
    }

    public function test_date_validation_shared_boundary_and_stale_settings(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        $this->useLegacyHeating($apartment);
        $data = ['consumption_type' => 'heating', 'method' => 'direct', 'measurement_unit' => 'Pay birimi', 'values' => [$unit->id => '2']];
        foreach ([['2026-02-23', '2026-02-23'], ['2026-03-01', '2026-02-01'], ['invalid', '2026-02-01']] as [$start, $end]) {
            $this->post(route('meters.readings.store'), [...$data, 'start_date' => $start, 'end_date' => $end])->assertSessionHasErrors();
        }
        $this->post(route('meters.readings.store'), [...$data, 'start_date' => '2026-01-18', 'end_date' => '2026-02-23'])->assertSessionHasNoErrors();
        $this->post(route('meters.readings.store'), [...$data, 'start_date' => '2026-02-23', 'end_date' => '2026-03-27'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('consumption_periods', 2);
        $this->put(route('meters.settings.update'), ['consumption_type' => 'heating', 'method' => 'direct', 'measurement_unit' => 'kWh'])->assertSessionHasNoErrors();
        $this->post(route('meters.readings.store'), [...$data, 'start_date' => '2026-03-27', 'end_date' => '2026-04-30'])->assertSessionHasErrors('settings');
        $this->assertDatabaseCount('consumption_periods', 2);
    }

    public function test_period_from_another_apartment_or_type_cannot_be_used(): void
    {
        [$other, $foreign] = $this->setupApartment();
        $this->useLegacyHeating($other);
        $this->read([$foreign->id => '4'], [], 2, 'heating')->assertSessionHasNoErrors();
        $period = ConsumptionPeriod::first();
        [$apartment, $unit] = $this->setupApartment();
        $this->get(route('meters.index', ['consumption_type' => 'heating', 'period_id' => $period->id]))->assertNotFound();
        $this->post(route('meters.readings.store'), ['consumption_type' => 'heating', 'period_id' => $period->id, 'method' => 'direct', 'measurement_unit' => 'Pay birimi', 'values' => [$unit->id => '5']])->assertSessionHasErrors('period_id');
        $this->assertDatabaseCount('unit_consumptions', 1);
    }

    public function test_history_groups_units_into_one_period_row_and_opens_details(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        $this->useLegacyHeating($apartment);
        $second = Unit::create(['apartment_id' => $apartment->id, 'unit_no' => '2']);
        $this->read([$unit->id => '3', $second->id => '7'], [], 2, 'heating')->assertSessionHasNoErrors();
        $response = $this->get(route('meters.history'));
        $response->assertOk();
        $summaries = $response->viewData('periodSummaries');
        $this->assertCount(1, $summaries);
        $this->assertEquals(2, $summaries->first()->reading_count);
        $this->assertEquals(10, $summaries->first()->total);
        $periodId = $summaries->first()->id;
        $response->assertSee(route('meters.history.detail', $periodId), false);
        $detail = $this->get(route('meters.history.detail', $periodId));
        $detail->assertOk()->assertSee('3.0000')->assertSee('7.0000');
        $this->assertCount(2, $detail->viewData('readings'));
        $filtered = $this->get(route('meters.history', ['unit_id' => $unit->id]));
        $filtered->assertOk();
        $this->assertEquals(10, $filtered->viewData('periodSummaries')->first()->total);
        $this->setupApartment();
        $this->get(route('meters.history.detail', $periodId))->assertNotFound();
        $this->setupApartment('member');
        $this->get(route('meters.history.detail', $periodId))->assertForbidden();
    }

    public function test_history_only_filters_by_consumption_type(): void
    {
        [$apartment, $unit] = $this->setupApartment();
        $this->useLegacyHeating($apartment);
        $this->read([$unit->id => '5'], [], 2, 'heating')->assertSessionHasNoErrors();
        $this->read([$unit->id => '120'], [$unit->id => '100'], 3)->assertSessionHasNoErrors();
        $all = $this->get(route('meters.history'));
        $all->assertOk()->assertDontSee('Apartman Toplam Tüketimi')->assertSee('name="consumption_type"', false)->assertDontSee('name="year"', false)->assertDontSee('name="month"', false)->assertDontSee('name="unit_id"', false)->assertDontSee('name="period_id"', false);
        $this->assertCount(2, $all->viewData('periodSummaries'));
        $filtered = $this->get(route('meters.history', ['consumption_type' => 'heating', 'year' => 1900, 'month' => 12, 'unit_id' => 999999, 'period_id' => 999999]));
        $filtered->assertOk();
        $this->assertCount(1, $filtered->viewData('periodSummaries'));
        $this->assertEquals(5, $filtered->viewData('periodSummaries')->first()->total);
        $this->get(route('meters.history', ['consumption_type' => 'invalid']))->assertSessionHasErrors('consumption_type');
    }
}
