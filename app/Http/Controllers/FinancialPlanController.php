<?php

namespace App\Http\Controllers;

use App\Models\AssessmentPlan;
use App\Models\DuePlan;
use App\Models\ExpensePlan;
use App\Support\CurrentApartment;
use App\Support\FeatureGate;
use Illuminate\Http\Request;

class FinancialPlanController extends Controller
{
    public function index(CurrentApartment $currentApartment)
    {
        $apartment = $this->resolveApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) {
            return $apartment;
        }

        $canAidat = FeatureGate::allows($apartment, 'auto_dues');
        $canExpense = FeatureGate::allows($apartment, 'expense_plans');
        $canAssessment = FeatureGate::allows($apartment, 'assessment_plans');

        if (! $canAidat && ! $canExpense && ! $canAssessment && ! auth()->user()?->isAdmin()) {
            abort(403, '“Aidat ve Gider Planla” özelliği bu apartman için aktif değil.');
        }

        $rows = collect();

        if ($canAidat || auth()->user()?->isAdmin()) {
            DuePlan::query()
                ->where('apartment_id', $apartment->id)
                ->orderByDesc('plan_year')
                ->get()
                ->each(function (DuePlan $plan) use ($rows) {
                    $rows->push([
                        'type' => 'aidat',
                        'type_label' => 'Aidat Planı',
                        'generation_mode' => $plan->generation_mode ?: 'on_schedule',
                        'name' => $plan->name.' ('.$plan->plan_year.')',
                        'period_label' => (string) $plan->plan_year,
                        'is_active' => (bool) $plan->is_active,
                        'is_expired' => $plan->is_active && $plan->end_date?->lt(today()),
                        'amount' => $plan->monthly_amount,
                        'url' => route('due-plans.index', $plan->pageParameters()),
                        'sort' => sprintf('%04d-aidat-%d', $plan->plan_year, $plan->id),
                    ]);
                });
        }

        if ($canExpense || auth()->user()?->isAdmin()) {
            ExpensePlan::query()
                ->where('apartment_id', $apartment->id)
                ->orderByDesc('id')
                ->get()
                ->each(function (ExpensePlan $plan) use ($rows) {
                    $rows->push([
                        'type' => 'expense',
                        'type_label' => 'Gider Planı',
                        'generation_mode' => $plan->generation_mode ?: 'on_schedule',
                        'name' => $plan->name,
                        'period_label' => $plan->start_date?->format('m.Y')
                            .($plan->end_date ? ' – '.$plan->end_date->format('m.Y') : ' – devam'),
                        'is_active' => (bool) $plan->is_active,
                        'amount' => $plan->amount,
                        'url' => route('expense-plans.show', $plan),
                        'sort' => sprintf('%s-expense-%d', $plan->start_date?->format('Y-m') ?? '0000', $plan->id),
                    ]);
                });
        }

        if ($canAssessment || auth()->user()?->isAdmin()) {
            AssessmentPlan::query()
                ->where('apartment_id', $apartment->id)
                ->orderByDesc('id')
                ->get()
                ->each(function (AssessmentPlan $plan) use ($rows) {
                    $rows->push([
                        'type' => 'assessment',
                        'type_label' => 'Taksitli Borç',
                        'generation_mode' => $plan->generation_mode ?: 'on_schedule',
                        'name' => $plan->name,
                        'period_label' => $plan->installment_count.' taksit',
                        'is_active' => (bool) $plan->is_active,
                        'amount' => $plan->total_amount,
                        'url' => route('assessment-plans.show', $plan),
                        'sort' => sprintf('%s-assessment-%d', $plan->created_at?->format('Y-m') ?? '0000', $plan->id),
                    ]);
                });
        }

        $plans = $rows->sortByDesc('sort')->values();

        return view('financial-plans.index', compact(
            'apartment',
            'plans',
            'canAidat',
            'canExpense',
            'canAssessment',
        ));
    }

    public function create(CurrentApartment $currentApartment, Request $request)
    {
        $apartment = $this->resolveApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) {
            return $apartment;
        }

        $canAidat = FeatureGate::allows($apartment, 'auto_dues');
        $canExpense = FeatureGate::allows($apartment, 'expense_plans');
        $canAssessment = FeatureGate::allows($apartment, 'assessment_plans');

        if (! $canAidat && ! $canExpense && ! $canAssessment && ! auth()->user()?->isAdmin()) {
            abort(403);
        }

        $hasAidatAccess = $canAidat || auth()->user()?->isAdmin();
        $canCreateAidatPlan = $hasAidatAccess
            && $this->availableAidatPlanYear($apartment->id) !== null;

        $view = $request->boolean('dialog') ? 'financial-plans._type-picker' : 'financial-plans.create';

        return view($view, compact(
            'apartment', 'canExpense', 'canAssessment', 'hasAidatAccess', 'canCreateAidatPlan',
        ) + ['inDialog' => $request->boolean('dialog')]);
    }

    public function selectType(Request $request, CurrentApartment $currentApartment)
    {
        $apartment = $this->resolveApartment($currentApartment);
        if ($apartment instanceof \Illuminate\Http\RedirectResponse) {
            return $apartment;
        }

        $validated = $request->validate([
            'type' => ['required', 'in:aidat,expense,assessment'],
        ]);

        if ($validated['type'] === 'aidat') {
            abort_unless(FeatureGate::allows($apartment, 'auto_dues') || auth()->user()?->isAdmin(), 403);
            $year = $this->availableAidatPlanYear($apartment->id);
            if ($year === null) {
                return redirect()->route('financial-plans.create')
                    ->withErrors(['type' => 'Şu anda yeni bir aidat planı oluşturulamıyor.']);
            }

            return redirect()->route('due-plans.index', ['year' => $year, 'new' => 1]);
        }

        return match ($validated['type']) {
            'expense' => redirect()->route('expense-plans.create'),
            'assessment' => redirect()->route('assessment-plans.create'),
        };
    }

    private function availableAidatPlanYear(int $apartmentId): ?int
    {
        $today = now('Europe/Istanbul');
        if (! $this->hasActiveAidatPlan($apartmentId, $today->year)) {
            return $today->year;
        }

        $nextYear = $today->year + 1;

        return $today->month === 12 && $nextYear <= 2100 && ! $this->hasActiveAidatPlan($apartmentId, $nextYear)
            ? $nextYear
            : null;
    }

    private function hasActiveAidatPlan(int $apartmentId, int $year): bool
    {
        return DuePlan::query()
            ->where('apartment_id', $apartmentId)
            ->where('plan_year', $year)
            ->where('is_active', true)
            ->exists();
    }

    private function resolveApartment(CurrentApartment $currentApartment)
    {
        $apartment = $currentApartment->getFor(auth()->user());

        if (! $apartment && $currentApartment->hasAvailableFor(auth()->user())) {
            return redirect()->route('subscriber.dashboard');
        }

        if (! $apartment) {
            return redirect()->route('apartments.create');
        }

        return $apartment;
    }
}
