@extends('layouts.app')

@section('content_width', 'max-w-none')

@section('content')
    @if (! \App\Support\FeatureGate::allows($apartment, 'assessment_plans'))
        <p class="mb-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">Görüntüleme modu: mevcut kayıtları inceleyebilirsiniz. Plan değişikliği ve yeni üretim için AidatCep Apartman Plus gerekir.</p>
    @endif
    @php
        $canEdit = $plan->hasPendingInstallments();
        $editing = $canEdit && (request()->boolean('edit') || $errors->any());
        $planComplete = ! $canEdit && $plan->installments->isNotEmpty()
            && $plan->installments->every(fn ($installment) => $installment->status === \App\Models\AssessmentInstallment::STATUS_GENERATED
                && ! $installment->has_missing_dues);
    @endphp
    @include('assessment-plans._header')

    @if ($editing)
        @include('assessment-plans._edit')
    @else
        @if ($planComplete)
            <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">Bu planın tüm taksitlerine ait borçlar oluşturuldu. Taksit ayrıntılarını aşağıdan inceleyebilirsiniz.</p>
        @elseif (! $canEdit)
            <p class="mb-4 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700">Oluşturulmayı bekleyen taksit kalmadı. Eksik bir borç varsa ilgili taksidin <strong>İncele</strong> ekranından tamamlayabilirsiniz.</p>
        @endif
        @include('assessment-plans._details')
    @endif

    @php
        $currentPeriod = now()->format('Y-m');
        $scheduledDates = $plan->is_active && $plan->createsOnSchedule()
            ? $plan->installments->filter(fn ($installment) => $installment->status === \App\Models\AssessmentInstallment::STATUS_PENDING
                && $installment->period >= $currentPeriod && ! in_array($installment->period, $plan->skipped_periods ?? [], true))
                ->mapWithKeys(fn ($installment) => [$installment->id => $installment->due_date->copy()->startOfMonth()->day($plan->generate_day)])
            : collect();
    @endphp

    @if ($editing)
        <details class="rounded-2xl border border-slate-200 bg-white p-4">
            <summary class="mb-3 cursor-pointer text-sm font-semibold text-slate-800">Taksitleri İncele</summary>
    @else
        <h2 class="mb-3 text-base font-semibold text-slate-900">Taksitler</h2>
    @endif
    <div class="hidden overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm md:block">
        <table class="min-w-full text-sm">
            @include('financial-plans._schedule-table-head', ['rowLabel' => 'Taksit', 'showInstallmentColumns' => true])
            <tbody class="divide-y divide-slate-100">
                @foreach ($plan->installments as $inst)
                    @php $scheduledFor = $scheduledDates->get($inst->id); @endphp
                    <tr class="hover:bg-slate-50">
                        <th scope="row" class="whitespace-nowrap px-5 py-3 text-left font-medium text-slate-900">{{ $inst->sequence }}. Taksit</th>
                        <td class="px-5 py-3">@include('assessment-plans._installment-status')</td>
                        <td class="px-5 py-3">@include('financial-plans._scheduled-date')</td>
                        <td class="whitespace-nowrap px-5 py-3 tabular-nums text-slate-700">{{ $inst->due_date->format('d.m.Y') }}</td>
                        <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums text-slate-600">{{ $inst->lines->isNotEmpty() ? $inst->live_due_count.' / '.$inst->lines->count() : '—' }}</td>
                        <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums">{{ number_format((float) $inst->lines->sum('amount'), 2, ',', '.') }} ₺</td>
                        <td class="px-5 py-3">
                            <div class="flex flex-wrap justify-end gap-2">@include('assessment-plans._installment-actions')</div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="space-y-2 md:hidden">
        @foreach ($plan->installments as $inst)
            @php $scheduledFor = $scheduledDates->get($inst->id); @endphp
            <article class="min-w-0 rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <h3 class="text-sm font-medium text-slate-900">{{ $inst->sequence }}. Taksit</h3>
                    @include('assessment-plans._installment-status')
                </div>
                <dl class="mt-3 grid grid-cols-2 gap-2 text-xs text-slate-600">
                    @if ($scheduledFor)
                        <div><dt>Planlanan Oluşturma</dt><dd class="mt-0.5">@include('financial-plans._scheduled-date')</dd></div>
                    @endif
                    <div><dt>Son Ödeme</dt><dd class="mt-0.5 font-medium tabular-nums">{{ $inst->due_date->format('d.m.Y') }}</dd></div>
                    <div><dt>Borç / Daire</dt><dd class="mt-0.5 font-medium tabular-nums">{{ $inst->lines->isNotEmpty() ? $inst->live_due_count.' / '.$inst->lines->count() : '—' }}</dd></div>
                    <div><dt>Taksit Tutarı</dt><dd class="mt-0.5 font-semibold tabular-nums text-slate-900">{{ number_format((float) $inst->lines->sum('amount'), 2, ',', '.') }} ₺</dd></div>
                </dl>
                <div class="mt-2 flex flex-wrap justify-end gap-2">@include('assessment-plans._installment-actions')</div>
            </article>
        @endforeach
    </div>
    @if ($editing)
        </details>
    @endif
@endsection
