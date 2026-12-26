@extends('layouts.app')
@section('title', 'Sözleşme düzenle')
@section('content')
<div class="max-w-6xl">
    <a href="{{ route('admin.contracts.index') }}" class="text-sm font-semibold text-emerald-700">← Sözleşmeler</a>
    <h1 class="mt-3 text-2xl font-bold text-slate-950">{{ \App\Support\LegalConsent::label($contract->document_key) }}</h1>
    <p class="mt-2 text-sm text-slate-500">Yayındaki sürüm: {{ $current?->version ?? 'Henüz yayınlanmadı' }}. Düzenlemeler önce taslağa kaydedilir.</p>
    @if ($errors->any())
        <div role="alert" class="mt-4 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
    @endif
    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <form id="contract-draft" method="POST" action="{{ route('admin.contracts.update', $contract) }}" class="rounded-xl border border-slate-200 bg-white p-6 lg:col-span-2">
            @csrf
            <input id="contract-method" type="hidden" name="_method" value="PUT">
            <input type="hidden" name="revision" value="{{ old('revision', $contract->revision) }}">
            <label for="contract-title" class="block text-sm font-semibold text-slate-700">Başlık</label>
            <input id="contract-title" name="title" required maxlength="255" value="{{ old('title', $contract->title) }}" class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2">
            <label for="contract-body" class="mt-5 block text-sm font-semibold text-slate-700">Sözleşme metni</label>
            <p class="mt-1 text-xs text-slate-500">Düz metin kullanın. Paragraflar ve satır sonları korunur.</p>
            <p class="mt-1 text-xs text-slate-500">Sürüm ve yayın tarihi sistem tarafından metnin üzerinde gösterilir; metne ayrıca yazmayın. Şirket bilgileri gibi köşeli parantezli örnek alanları kendiniz doldurun; bunlar otomatik değiştirilmez.</p>
            <textarea id="contract-body" name="body" required maxlength="200000" rows="22" class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm leading-relaxed">{{ old('body', $contract->body) }}</textarea>
            <label for="contract-note" class="mt-5 block text-sm font-semibold text-slate-700">Değişiklik notu</label>
            <textarea id="contract-note" name="change_note" maxlength="2000" rows="2" class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2">{{ old('change_note', $contract->change_note) }}</textarea>
            <div class="mt-4 flex flex-wrap gap-3">
                <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white">Taslağı kaydet</button>
                <button type="submit" formaction="{{ route('admin.contracts.preview', $contract) }}" data-preview class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Önizle</button>
            </div>
        </form>
        <aside class="space-y-6">
            <section class="rounded-xl border border-slate-200 bg-white p-6">
                <h2 class="font-semibold text-slate-900">Metne alan ekle</h2>
                <div class="max-h-80 overflow-y-auto pr-1">
                @forelse ($fields as $key => $label)
                    <button type="button" data-contract-field="{{ $key }}" class="mt-3 block w-full rounded-lg border border-slate-200 p-2 text-left text-xs hover:bg-emerald-50"><strong class="block text-emerald-700">{{ $key }}</strong><span class="text-slate-500">{{ $label }}</span></button>
                @empty
                    <p class="mt-3 text-sm text-slate-500">Bu belge ortak metindir; sipariş alanı içermez.</p>
                @endforelse
                </div>
            </section>
            <form method="POST" action="{{ route('admin.contracts.publish', $contract) }}" class="rounded-xl border border-emerald-200 bg-white p-6">
                @csrf
                <input type="hidden" name="revision" value="{{ $contract->revision }}">
                <h2 class="font-semibold text-slate-900">Yeni sürüm yayınla</h2>
                <p class="mt-2 text-sm text-slate-500">Son kaydedilen taslak yayınlanır. Yeni onaylar bu sürüme bağlanır.</p>
                <label for="contract-strategy" class="mt-4 block text-sm font-semibold text-slate-700">Sürüm artışı</label>
                <select id="contract-strategy" name="strategy" class="mt-2 w-full rounded-lg border border-slate-300 px-3 py-2"><option value="minor">Orta değişiklik (minor)</option><option value="major">Büyük değişiklik (major)</option><option value="patch">Düzeltme (patch)</option></select>
                <label class="mt-4 flex items-start gap-2 text-sm text-slate-700"><input type="checkbox" name="confirm" value="1" required class="mt-1">Kaydettiğim taslağın kullanıcılara sunulmasını onaylıyorum.</label>
                <button id="contract-publish" type="submit" class="mt-4 rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Kaydedilen taslağı yayınla</button>
                <p id="contract-unsaved" class="mt-3 hidden text-sm text-amber-700" role="status">Kaydedilmemiş değişiklikler var. Yayınlamak için önce taslağı kaydedin.</p>
            </form>
        </aside>
    </div>
    <section class="mt-6 rounded-xl border border-slate-200 bg-white p-6">
        <h2 class="text-lg font-semibold text-slate-900">Sürüm geçmişi</h2>
        <div class="mt-4 space-y-3">
        @forelse ($versions as $version)
            @php($record = $managementVersions->get($version->id))
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
                <div><strong>{{ $version->version }}</strong>@if ($current?->id === $version->id)<span class="ml-2 text-xs text-emerald-700">Yayında</span>@endif<p class="mt-1 text-xs text-slate-500">{{ $version->published_at->format('d.m.Y H:i') }} · {{ $record?->creator?->name ?? 'Önceki kayıt' }}</p><p class="mt-1 text-sm text-slate-600">{{ $record?->change_note }}</p></div>
                <a href="{{ route('admin.contracts.versions.show', [$contract, $version]) }}" class="text-sm font-semibold text-emerald-700">Metni görüntüle</a>
            </div>
        @empty
            <p class="text-sm text-slate-500">Henüz yayınlanmış sürüm yok.</p>
        @endforelse
        </div>
        <div class="mt-4">{{ $versions->links() }}</div>
    </section>
</div>
<script>
(() => {
    const form = document.getElementById('contract-draft');
    const body = document.getElementById('contract-body');
    const publish = document.getElementById('contract-publish');
    const dirty = () => { publish.disabled = true; publish.classList.add('opacity-50'); document.getElementById('contract-unsaved').classList.remove('hidden'); };
    const normalize = value => value.replace(/\r\n?/g, '\n');
    if (normalize(body.value) !== normalize(@json((string) $contract->body)) || document.getElementById('contract-title').value !== @json($contract->title) || normalize(document.getElementById('contract-note').value) !== normalize(@json((string) $contract->change_note))) dirty();
    form.addEventListener('input', dirty);
    document.querySelectorAll('[data-contract-field]').forEach(button => button.addEventListener('click', () => {
        const token = String.fromCharCode(123, 123) + button.dataset.contractField + String.fromCharCode(125, 125);
        body.setRangeText(token, body.selectionStart, body.selectionEnd, 'end');
        body.focus(); dirty();
    }));
    form.addEventListener('submit', event => {
        document.getElementById('contract-method').value = event.submitter?.hasAttribute('data-preview') ? 'POST' : 'PUT';
    });
})();
</script>
@endsection
