<?php

namespace App\Http\Controllers;

use App\Models\Apartment;
use App\Models\ConsumptionPeriod;
use App\Models\ConsumptionSetting;
use App\Support\CurrentApartment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConsumptionTypeController extends Controller
{
    public function index(Request $request, CurrentApartment $current)
    {
        $apartment = $current->getFor($request->user()) ?? abort(403);
        $types = ConsumptionSetting::customTypes($apartment->id)->orderBy('name')->get();
        $typesWithHistory = ConsumptionPeriod::where('apartment_id', $apartment->id)
            ->whereIn('consumption_type', $types->pluck('consumption_type'))->distinct()->pluck('consumption_type');

        return view('meters.types', compact('types', 'typesWithHistory'));
    }

    public function store(Request $request, CurrentApartment $current)
    {
        $apartment = $current->getFor($request->user()) ?? abort(403);
        if (is_string($request->input('name'))) {
            $request->merge(['name' => Str::squish($request->input('name'))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'measurement_unit' => ['required', 'string', 'max:30'],
            'method' => ['required', Rule::in(array_keys(ConsumptionSetting::methodsFor('custom')))],
        ]);

        $type = DB::transaction(function () use ($apartment, $data) {
            Apartment::whereKey($apartment->id)->lockForUpdate()->firstOrFail();
            $nameKey = $this->nameKey($data['name']);
            $reservedNames = array_diff_key(ConsumptionSetting::TYPES, ['electricity' => true]);
            if (in_array($nameKey, array_map($this->nameKey(...), $reservedNames), true)
                || ConsumptionSetting::customTypes($apartment->id)->where('name_key', $nameKey)->exists()) {
                throw ValidationException::withMessages(['name' => 'Bu apartmanda bu adla bir tüketim türü zaten var.']);
            }

            return ConsumptionSetting::create([
                ...$data,
                'apartment_id' => $apartment->id,
                'consumption_type' => 'c'.bin2hex(random_bytes(9)),
                'name_key' => $nameKey,
            ]);
        });

        return redirect()->route('meters.index', ['consumption_type' => $type->consumption_type])
            ->with('status', 'Tüketim türü eklendi.');
    }

    public function updateStatus(Request $request, CurrentApartment $current, string $type)
    {
        $apartment = $current->getFor($request->user()) ?? abort(403);
        $request->validate(['is_active' => ['required', 'boolean']]);

        DB::transaction(function () use ($apartment, $request, $type) {
            Apartment::whereKey($apartment->id)->lockForUpdate()->firstOrFail();
            ConsumptionSetting::customTypes($apartment->id)->where('consumption_type', $type)->firstOrFail()
                ->update(['is_active' => $request->boolean('is_active')]);
        });

        return redirect()->route('meters.types.index')->with('status', 'Tüketim türünün durumu güncellendi.');
    }

    public function destroy(Request $request, CurrentApartment $current, string $type)
    {
        $apartment = $current->getFor($request->user()) ?? abort(403);

        DB::transaction(function () use ($apartment, $type) {
            Apartment::whereKey($apartment->id)->lockForUpdate()->firstOrFail();
            $setting = ConsumptionSetting::customTypes($apartment->id)->where('consumption_type', $type)->firstOrFail();
            if (ConsumptionPeriod::where('apartment_id', $apartment->id)->where('consumption_type', $type)->exists()) {
                throw ValidationException::withMessages(['type' => 'Geçmiş kaydı olan tüketim türleri silinemez. Türü pasife alabilirsiniz.']);
            }

            $setting->delete();
        });

        return redirect()->route('meters.types.index')->with('status', 'Tüketim türü silindi.');
    }

    private function nameKey(string $name): string
    {
        return hash('sha256', str_replace("i\u{0307}", 'i', mb_convert_case($name, MB_CASE_FOLD, 'UTF-8')));
    }
}
