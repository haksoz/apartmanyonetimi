@extends('layouts.app')

@section('title', 'Apartman Hakkı Talepleri')

@section('content')
    <h1 class="text-2xl font-bold text-slate-950">Apartman Hakkı Talepleri</h1>
    <div class="mt-5 space-y-3">
        @forelse ($requests as $request)
            <article class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h2 class="font-semibold text-slate-950">{{ $request->user->name }}</h2>
                        <p class="mt-0.5 break-all text-sm text-slate-600">{{ $request->user->email }}</p>
                    </div>
                    <span @class([
                        'rounded-md px-2 py-1 text-xs font-semibold',
                        'bg-amber-50 text-amber-800' => ! $request->resolved_at,
                        'bg-slate-100 text-slate-700' => $request->resolved_at,
                    ])>{{ $request->resolved_at ? 'Sonuçlandırıldı' : 'İnceleniyor' }}</span>
                </div>
                <p class="mt-3 text-sm text-slate-700">{{ $request->additional_apartments }} ek apartman · {{ $request->created_at->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</p>
                <p class="mt-2 whitespace-pre-wrap break-words rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-800">{{ $request->message }}</p>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <a href="{{ route('admin.customers.show', $request->user) }}#customer-quota-form" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-800 hover:bg-slate-50">Müşteri ve limit bilgileri</a>
                    @unless ($request->resolved_at)
                        <form method="POST" action="{{ route('admin.apartment-quota-requests.resolve', $request) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="rounded-lg px-3 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-50">Sonuçlandır</button>
                        </form>
                    @endunless
                </div>
            </article>
        @empty
            <p class="rounded-xl border border-slate-200 bg-white px-4 py-5 text-sm text-slate-600">Henüz apartman hakkı talebi yok.</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $requests->links() }}</div>
@endsection
