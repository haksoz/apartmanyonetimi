@extends('layouts.app')

@section('content_width', 'max-w-none')

@section('content')
    @if (! \App\Support\FeatureGate::allows($apartment, 'auto_dues'))
        <p class="mb-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">Görüntüleme modu: mevcut kayıtları inceleyebilirsiniz. Plan değişikliği ve yeni üretim için AidatCep Apartman Plus gerekir.</p>
    @endif
    <div class="mb-6 flex min-w-0 flex-row items-start justify-between gap-3 sm:items-center">
        <div class="min-w-0 flex-1">
            <h1 class="text-2xl font-bold text-slate-950">
                <span class="inline-block"><a href="{{ route('financial-plans.index') }}" class="hover:text-slate-600">Aidat ve Gider Planla</a><span class="font-normal text-slate-400"> / </span></span>
                <span class="block text-lg font-semibold text-slate-800 sm:inline">{{ $plan->exists ? 'Aidat Planı · '.$selectedYear : 'Aidat Planı Oluştur' }}</span>
            </h1>
            @if ($editing)
                <p class="mt-1 text-sm text-slate-600">{{ $plan->exists ? 'Değişiklikler bundan sonra oluşturulacak aidatlara uygulanır. Mevcut borçların tutarı ve vadesi korunur.' : 'Aylık aidat tutarını, dağıtım yöntemini ve ödeme takvimini belirleyin.' }}</p>
            @endif
        </div>
        <div class="flex flex-wrap items-center justify-end gap-2 shrink-0">
            @if (\App\Support\FeatureGate::allows($apartment, 'auto_dues') && ! $editing && ! $planLocked)
                <a href="{{ route('due-plans.index', [...$plan->pageParameters(), 'edit' => 1]) }}" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Düzenle</a>
            @endif
            <a href="{{ route('financial-plans.index') }}" aria-label="“Aidat ve Gider Planla” sayfasına geri dön" class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap rounded-xl border border-slate-300 px-3 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 sm:px-4 sm:text-sm">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h14" />
                </svg>
                <span class="hidden sm:inline">Geri</span>
            </a>
        </div>
    </div>

    @if ($planComplete)
        <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">Bu planın tüm aylarına ait aidatlar oluşturuldu. Dönem ayrıntılarını aşağıdan inceleyebilirsiniz.</p>
    @elseif ($planLocked)
        <p class="mb-4 rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-700">Planın düzenlemeye açık dönemi kalmadı. Eksik bir aidat varsa ilgili ayın <strong>İncele</strong> ekranından tamamlayabilirsiniz.</p>
    @endif

    @if ($editing)
        <form method="POST" action="{{ route('due-plans.store') }}" class="space-y-4">
            @csrf
            @include('due-plans._form', ['plan' => $plan, 'selectedYear' => $selectedYear ?? now()->year])

            <div class="flex flex-wrap items-center justify-end gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3">
                <p class="mr-auto text-xs text-slate-500">Son onayınıza kadar kayıt yapılmaz.</p>
                @if ($plan->exists)
                    <a href="{{ route('due-plans.index', $plan->pageParameters()) }}" class="rounded-xl border border-slate-300 px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">İptal</a>
                @else
                    <a href="{{ route('financial-plans.index') }}" class="rounded-xl border border-slate-300 px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">İptal</a>
                @endif
                <button type="submit" class="rounded-xl bg-slate-950 px-5 py-3 text-sm font-semibold text-white hover:bg-slate-800 transition-colors">
                    Kayıt Öncesi Özeti İncele
                </button>
            </div>
        </form>

    @else
        @include('due-plans._details')
    @endif

    @if (\App\Support\FeatureGate::allows($apartment, 'auto_dues') && ($shouldPromptGenerate ?? false))
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
                <h2 class="text-lg font-bold text-slate-900 mb-2">Aidat Oluştur</h2>
                <p class="text-sm text-slate-600 mb-5">
                    {{ \Carbon\Carbon::parse($currentPeriod . '-01')->locale('tr')->isoFormat('MMMM YYYY') }} dönemi için henüz aidat oluşturulmamış. Şimdi oluşturmak istiyor musunuz?
                </p>
                <form method="POST" action="{{ route('due-plans.generate-month', $plan) }}">
                    @csrf
                    <input type="hidden" name="period" value="{{ $currentPeriod }}">
                    <div class="flex gap-3 justify-end">
                        <a href="{{ route('due-plans.index', $plan->pageParameters()) }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50 transition-colors">
                            Hayır
                        </a>
                        <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 transition-colors">
                            Evet, Oluştur
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($plan->exists && ! empty($periods))
        @if ($editing)
            <details class="mt-5 rounded-2xl border border-slate-200 bg-white p-4">
                <summary class="cursor-pointer text-sm font-semibold text-slate-800">{{ $plan->plan_year }} Dönemlerini İncele</summary>
        @endif
        <div class="{{ $editing ? 'mt-4' : 'mt-6' }}">
            @unless ($editing)
                <h2 class="mb-3 text-base font-semibold text-slate-900">Plan Ayları — {{ $plan->plan_year }}</h2>
            @endunless

            <div class="hidden overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm md:block">
                <table class="min-w-full text-sm">
                    @include('financial-plans._schedule-table-head', ['rowLabel' => 'Dönem'])
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($periods as $p)
                            <tr class="hover:bg-slate-50">
                                <th scope="row" class="whitespace-nowrap px-5 py-3 text-left font-medium text-slate-900">{{ $p['label'] }}</th>
                                <td class="px-5 py-3">@include('due-plans._period-status')</td>
                                <td class="px-5 py-3">@include('financial-plans._scheduled-date', ['scheduledFor' => $p['scheduled_for']])</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums text-slate-600">{{ $p['expected_count'] ? $p['active_count'].' / '.$p['expected_count'] : '—' }}</td>
                                <td class="px-5 py-3 text-right">@include('due-plans._period-actions')</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="space-y-2 md:hidden">
                @foreach ($periods as $p)
                    <article class="min-w-0 rounded-xl border border-slate-200 bg-white p-3 shadow-sm">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <h3 class="text-sm font-medium text-slate-900">{{ $p['label'] }}</h3>
                            @include('due-plans._period-status')
                        </div>
                        <dl class="mt-3 grid grid-cols-2 gap-2 text-xs text-slate-600">
                            @if ($p['scheduled_for'])
                                <div><dt>Planlanan Oluşturma</dt><dd class="mt-0.5">@include('financial-plans._scheduled-date', ['scheduledFor' => $p['scheduled_for']])</dd></div>
                            @endif
                            <div><dt>Borç / Daire</dt><dd class="mt-0.5 font-medium tabular-nums">{{ $p['expected_count'] ? $p['active_count'].' / '.$p['expected_count'] : '—' }}</dd></div>
                        </dl>
                        <div class="mt-2 flex justify-end">@include('due-plans._period-actions')</div>
                    </article>
                @endforeach
            </div>
        </div>
        @if ($editing)
            </details>
        @endif
    @endif
@endsection
