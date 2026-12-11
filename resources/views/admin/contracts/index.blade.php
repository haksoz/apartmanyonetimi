@extends('layouts.app')
@section('title', 'Sözleşmeler')
@section('content')
<div class="max-w-6xl">
    <h1 class="text-2xl font-bold text-slate-950">Sözleşmeler</h1>
    <p class="mt-2 text-sm text-slate-500">Metinleri taslak olarak hazırlayın, önizleyin ve yeni sürüm olarak yayınlayın. Önceki kabul kayıtları kendi sürümlerini korur.</p>
    <div class="mt-6 overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-slate-500"><tr><th class="p-4">Sözleşme</th><th class="p-4">Yayındaki sürüm</th><th class="p-4">Yayın tarihi</th><th class="p-4">İşlem</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
            @foreach ($contracts as $contract)
                @php($published = $publications->get($contract->document_key))
                <tr>
                    <td class="p-4 font-semibold text-slate-900">{{ $contract->title }}<span class="mt-1 block text-xs font-normal text-slate-500">{{ \App\Support\LegalConsent::label($contract->document_key) }}</span></td>
                    <td class="p-4">{{ $published?->version ?? 'Henüz yayınlanmadı' }}</td>
                    <td class="p-4">{{ $published?->published_at->format('d.m.Y H:i') ?? '—' }}</td>
                    <td class="p-4"><a class="font-semibold text-emerald-700 hover:underline" href="{{ route('admin.contracts.edit', $contract) }}">Düzenle ve sürümleri gör</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
