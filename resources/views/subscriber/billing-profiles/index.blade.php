@extends('layouts.app')

@section('title', 'Fatura bilgileri')

@section('content')
    <header class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div class="min-w-0">
            <h1 class="text-xl font-bold text-slate-950 sm:text-2xl">Fatura bilgileri</h1>
            <p class="mt-1 text-sm text-slate-500">Sipariş verirken kayıtlı fatura profillerinizden birini seçebilirsiniz.</p>
        </div>
        <a href="{{ route('subscriber.billing-profiles.create') }}" class="inline-flex min-h-10 items-center justify-center rounded-xl bg-zinc-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-zinc-800">Yeni profil</a>
    </header>

    @if (session('status'))
        <p role="status" class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</p>
    @endif

    <div class="grid items-start gap-4 xl:grid-cols-2">
        @forelse ($profiles as $profile)
            @php
                $corporate = $profile->party_type === \App\Models\BillingProfile::TYPE_CORPORATE;
                $rows = [
                    ($corporate ? 'Unvan' : 'Ad soyad') => $profile->legal_name,
                    'Vergi dairesi' => $corporate ? $profile->tax_office : null,
                    ($corporate ? 'Vergi no' : 'Kimlik no') => $profile->identity_number,
                    'Adres' => $profile->address,
                ];
            @endphp
            <article aria-labelledby="billing-profile-{{ $profile->id }}" class="min-w-0 overflow-hidden rounded-2xl bg-white shadow-sm">
                <header class="flex items-start justify-between gap-4 border-b border-slate-100 px-4 py-4 md:px-6">
                    <div class="min-w-0">
                        <h2 id="billing-profile-{{ $profile->id }}" class="break-words text-lg font-bold text-slate-950">{{ $profile->label }}</h2>
                        <p class="mt-1 text-sm text-slate-500">{{ \App\Models\BillingProfile::partyLabel($profile->party_type) }}</p>
                    </div>
                    <span class="shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold {{ $profile->is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                        {{ $profile->is_active ? 'Aktif' : 'Pasif' }}
                    </span>
                </header>

                <dl class="divide-y divide-slate-100 px-4 text-sm md:px-6">
                    @foreach ($rows as $label => $value)
                        @if (filled($value))
                            <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,2fr)] gap-4 py-3">
                                <dt class="text-slate-500">{{ $label }}</dt>
                                <dd class="whitespace-pre-line break-words text-right font-semibold text-slate-900">{{ $value }}</dd>
                            </div>
                        @endif
                    @endforeach
                </dl>

                <footer class="flex flex-wrap items-center justify-end gap-2 border-t border-slate-100 px-4 py-4 md:px-6">
                    <a href="{{ route('subscriber.billing-profiles.edit', $profile) }}" class="inline-flex min-h-10 items-center rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Düzenle</a>
                    <form method="POST" action="{{ route('subscriber.billing-profiles.active', $profile) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="min-h-10 rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                            {{ $profile->is_active ? 'Pasife al' : 'Yeniden kullan' }}
                        </button>
                    </form>
                </footer>
            </article>
        @empty
            <p class="rounded-2xl bg-white p-6 text-sm text-slate-600 shadow-sm xl:col-span-2">Henüz kayıtlı fatura profiliniz yok.</p>
        @endforelse
    </div>
@endsection
