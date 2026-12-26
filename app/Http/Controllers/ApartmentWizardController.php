<?php

namespace App\Http\Controllers;

use App\Models\Apartment;
use App\Models\CashBox;
use App\Models\CashTransaction;
use App\Models\Category;
use App\Models\Unit;
use App\Support\CurrentApartment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApartmentWizardController extends Controller
{
    public function managerStep(Apartment $apartment): RedirectResponse|View
    {
        $this->authorizeApartment($apartment);
        if ($apartment->isSetupCompleted() || $apartment->setup_manager_completed_at !== null) {
            return redirect()->route($apartment->isSetupCompleted() ? 'dashboard' : 'apartments.wizard.'.$apartment->nextSetupStep(), $apartment);
        }

        return view('apartments.wizard.manager', [
            'apartment' => $apartment,
            'units' => $apartment->units()->orderBy('id')->get(),
            'openingDate' => $apartment->account_opening_date?->toDateString()
                ?? $apartment->accounts()->min('account_opening_date') ?? today()->toDateString(),
        ]);
    }

    public function storeManager(Request $request, Apartment $apartment, \App\Support\SetupManagerAccount $setup): RedirectResponse
    {
        $this->authorizeApartment($apartment);
        if ($apartment->isSetupCompleted() || $apartment->setup_manager_completed_at !== null) {
            return redirect()->route($apartment->isSetupCompleted() ? 'dashboard' : 'apartments.wizard.'.$apartment->nextSetupStep(), $apartment);
        }

        $openingDate = $apartment->account_opening_date?->toDateString()
            ?? $apartment->accounts()->min('account_opening_date') ?? today()->toDateString();
        $hasUnit = $request->input('manager_type') !== 'external';
        $validated = $request->validate([
            'manager_type' => ['required', Rule::in(['external', 'tenant', 'owner'])],
            'unit_id' => [Rule::excludeIf(! $hasUnit), 'required', 'integer', Rule::exists('units', 'id')->where('apartment_id', $apartment->id)],
            'started_at' => [Rule::excludeIf(! $hasUnit), 'required', 'date_format:Y-m-d', 'after_or_equal:'.$openingDate],
        ], [
            'started_at.after_or_equal' => 'Başlangıç tarihi apartmanın hesap açılış tarihinden önce olamaz.',
            'unit_id.exists' => 'Bu apartmana ait bir daire seçin.',
        ]);

        $setup->save($apartment, $request->user(), $validated);

        return redirect()->route('apartments.wizard.cash-box', $apartment)
            ->with('status', 'Apartmanla ilişkiniz kaydedildi.');
    }

    public function cashBoxStep(Apartment $apartment): RedirectResponse|View
    {
        $this->authorizeApartment($apartment);

        if (! $apartment->isSetupCompleted() && $apartment->setup_manager_completed_at === null) {
            return redirect()->route('apartments.wizard.manager', $apartment);
        }

        if ($next = $this->redirectForCompletedSteps($apartment)) {
            return $next;
        }

        return view('apartments.wizard.cash-box', [
            'apartment' => $apartment,
            'activeStep' => 3,
            'openingDate' => $apartment->account_opening_date ?? $apartment->created_at,
        ]);
    }

    public function storeCashBox(Request $request, Apartment $apartment): RedirectResponse
    {
        $this->authorizeApartment($apartment);

        if (! $apartment->isSetupCompleted() && $apartment->setup_manager_completed_at === null) {
            return redirect()->route('apartments.wizard.manager', $apartment);
        }

        $openingBalance = $request->input('opening_balance');
        $amount = is_numeric($openingBalance) ? round((float) $openingBalance, 2) : 0.0;
        $hasAmount = $amount >= 0.01;
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'iban' => ['nullable', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:255'],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
            'opening_side' => [Rule::excludeIf(! $hasAmount), 'required', Rule::in(['income', 'expense'])],
        ], [
            'opening_balance.min' => 'Açılış bakiyesi sıfır veya daha büyük olmalıdır.',
            'opening_side.required' => 'Açılış bakiyesi için giriş veya çıkış seçin.',
            'opening_side.in' => 'Açılış bakiyesi için giriş veya çıkış seçin.',
        ]);

        DB::transaction(function () use ($apartment, $validated, $amount, $hasAmount) {
            $cashBox = CashBox::create([
                'apartment_id' => $apartment->id,
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'bank_name' => $validated['bank_name'] ?? null,
                'iban' => $validated['iban'] ?? null,
                'account_number' => $validated['account_number'] ?? null,
                'is_active' => true,
            ]);

            if (! $hasAmount) {
                return;
            }

            CashTransaction::create([
                'apartment_id' => $apartment->id,
                'cash_box_id' => $cashBox->id,
                'type' => $validated['opening_side'],
                'description' => 'Açılış bakiyesi',
                'amount' => $amount,
                'transaction_date' => ($apartment->account_opening_date ?? $apartment->created_at)->toDateString(),
                'is_active' => true,
            ]);
        });

        return redirect()->route('apartments.wizard.units', $apartment)->with('status', 'Kasa oluşturuldu. Şimdi daire bilgilerini girin.');
    }

    public function unitsStep(Apartment $apartment): RedirectResponse|View
    {
        $this->authorizeApartment($apartment);

        if (! $apartment->isSetupCompleted() && $apartment->setup_manager_completed_at === null) {
            return redirect()->route('apartments.wizard.manager', $apartment);
        }

        if (! $apartment->cashBoxes()->exists()) {
            return redirect()->route('apartments.wizard.cash-box', $apartment);
        }

        if ($apartment->setup_units_completed_at !== null) {
            return redirect()->route('apartments.wizard.categories', $apartment);
        }

        if ($apartment->setup_completed_at !== null) {
            return redirect()->route('dashboard');
        }

        $units = $apartment->units()
            ->orderByRaw('CAST(unit_no AS UNSIGNED)')
            ->get();

        return view('apartments.wizard.units', [
            'apartment' => $apartment,
            'units' => $units,
            'activeStep' => 4,
        ]);
    }

    public function storeUnits(Request $request, Apartment $apartment): RedirectResponse
    {
        $this->authorizeApartment($apartment);

        if (! $apartment->isSetupCompleted() && $apartment->setup_manager_completed_at === null) {
            return redirect()->route('apartments.wizard.manager', $apartment);
        }

        if (! $apartment->cashBoxes()->exists()) {
            return redirect()->route('apartments.wizard.cash-box', $apartment);
        }

        $units = $request->input('units');
        if (is_array($units)) {
            foreach ($units as &$data) {
                if (! is_array($data)) {
                    continue;
                }
                foreach (['square_meters', 'share_coefficient'] as $field) {
                    if (is_string($data[$field] ?? null)) {
                        $data[$field] = str_replace(',', '.', $data[$field]);
                    }
                }
            }
            unset($data);
            $request->merge(['units' => $units]);
        }

        $validated = $request->validate([
            'units' => ['required', 'array'],
            'units.*' => ['array'],
            'units.*.square_meters' => ['nullable', 'numeric', 'min:0'],
            'units.*.share_coefficient' => ['nullable', 'numeric', 'min:0'],
        ]);

        foreach ($validated['units'] as $unitId => $data) {
            Unit::where('id', $unitId)
                ->where('apartment_id', $apartment->id)
                ->update([
                    'square_meters' => $data['square_meters'] ?? null,
                    'share_coefficient' => $data['share_coefficient'] ?? null,
                ]);
        }

        $apartment->update(['setup_units_completed_at' => now()]);

        return redirect()->route('apartments.wizard.categories', $apartment)->with('status', 'Daire bilgileri kaydedildi.');
    }

    public function skipUnits(Apartment $apartment): RedirectResponse
    {
        $this->authorizeApartment($apartment);

        if (! $apartment->isSetupCompleted() && $apartment->setup_manager_completed_at === null) {
            return redirect()->route('apartments.wizard.manager', $apartment);
        }

        if (! $apartment->cashBoxes()->exists()) {
            return redirect()->route('apartments.wizard.cash-box', $apartment);
        }

        $apartment->update(['setup_units_completed_at' => now()]);

        return redirect()->route('apartments.wizard.categories', $apartment)->with('status', 'Daire adımı atlandı.');
    }

    public function categoriesStep(Apartment $apartment): RedirectResponse|View
    {
        $this->authorizeApartment($apartment);

        if (! $apartment->isSetupCompleted() && $apartment->setup_manager_completed_at === null) {
            return redirect()->route('apartments.wizard.manager', $apartment);
        }

        if (! $apartment->cashBoxes()->exists()) {
            return redirect()->route('apartments.wizard.cash-box', $apartment);
        }

        if ($apartment->setup_units_completed_at === null) {
            return redirect()->route('apartments.wizard.units', $apartment);
        }

        if ($apartment->setup_completed_at !== null) {
            return redirect()->route('dashboard');
        }

        $categories = $apartment->categories()->orderedForDisplay()->get();

        return view('apartments.wizard.categories', [
            'apartment' => $apartment,
            'categories' => $categories,
            'activeStep' => 5,
        ]);
    }

    public function storeCategory(Request $request, Apartment $apartment): RedirectResponse
    {
        $this->authorizeApartment($apartment);

        if (! $apartment->isSetupCompleted() && $apartment->setup_manager_completed_at === null) {
            return redirect()->route('apartments.wizard.manager', $apartment);
        }

        if (! $apartment->cashBoxes()->exists()) {
            return redirect()->route('apartments.wizard.cash-box', $apartment);
        }

        if ($apartment->setup_units_completed_at === null) {
            return redirect()->route('apartments.wizard.units', $apartment);
        }

        if ($apartment->setup_completed_at !== null) {
            return redirect()->route('dashboard');
        }

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('categories')->where(fn ($query) => $query->where('apartment_id', $apartment->id)),
            ],
            ...collect(array_keys(Category::USAGE_PERMISSIONS))
                ->mapWithKeys(fn ($permission) => [$permission => ['nullable', 'boolean']])
                ->all(),
        ]);

        Category::create([
            'apartment_id' => $apartment->id,
            'name' => $validated['name'],
            'type' => Category::TYPE_ALL,
            'is_active' => true,
            'is_system' => false,
            ...\App\Support\CategoryUsage::attributes(collect(array_keys(Category::USAGE_PERMISSIONS))
                ->mapWithKeys(fn ($permission) => [$permission => $request->boolean($permission)])->all()),
        ]);

        return redirect()->route('apartments.wizard.categories', $apartment)->with('status', 'Kategori eklendi.');
    }

    public function finish(Request $request, Apartment $apartment, CurrentApartment $currentApartment): RedirectResponse
    {
        $this->authorizeApartment($apartment);

        if (! $apartment->isSetupCompleted() && $apartment->setup_manager_completed_at === null) {
            return redirect()->route('apartments.wizard.manager', $apartment);
        }

        if (! $apartment->cashBoxes()->exists()) {
            return redirect()->route('apartments.wizard.cash-box', $apartment);
        }

        if ($apartment->setup_units_completed_at === null) {
            return redirect()->route('apartments.wizard.units', $apartment);
        }

        $user = auth()->user();
        $apartment->update(['setup_completed_at' => now()]);
        $currentApartment->setFor($user, $apartment->id);

        if ($user->isAdmin()) {
            return redirect()->route('apartments.show', $apartment)->with('status', 'Kurulum tamamlandı.');
        }

        return redirect()->route('dashboard')->with('status', 'Kurulum tamamlandı.');
    }

    private function authorizeApartment(Apartment $apartment): void
    {
        $user = auth()->user();

        if ($user->isAdmin()) {
            return;
        }

        $member = $apartment->members()->withPivot('role')->wherePivot('is_active', true)->whereKey($user->id)->first();
        abort_unless($member && $member->pivot->role === 'owner', 403);
    }

    private function redirectForCompletedSteps(Apartment $apartment): ?RedirectResponse
    {
        if ($apartment->setup_completed_at !== null) {
            return redirect()->route('dashboard');
        }

        if ($apartment->cashBoxes()->exists()) {
            if ($apartment->setup_units_completed_at === null) {
                return redirect()->route('apartments.wizard.units', $apartment);
            }

            return redirect()->route('apartments.wizard.categories', $apartment);
        }

        return null;
    }
}
