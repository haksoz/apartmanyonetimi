@if (($needsMembershipConsent ?? false) || ($needsPrivacyConsent ?? false))
<div id="legal-consent-prompt" class="fixed inset-0 z-[80] flex items-center justify-center bg-slate-950/70 p-4" role="dialog" aria-modal="true" aria-labelledby="legal-consent-prompt-title">
    <div class="w-full max-w-md rounded-2xl bg-white p-5 shadow-xl">
        <h2 id="legal-consent-prompt-title" class="text-lg font-bold text-slate-950">Üyelik belgeleriniz eksik</h2>
        <p class="mt-1 text-sm text-slate-500">Devam etmek için yalnız eksik belge işlemlerini tamamlayın.</p>
        <form method="POST" action="{{ route('legal.membership.accept.store') }}" class="mt-4 space-y-3">
            @csrf
            @include('auth._consents')
            <button type="submit" class="w-full rounded-xl bg-slate-950 px-4 py-2.5 text-sm font-semibold text-white">Tamamla ve devam et</button>
        </form>
        <form method="POST" action="{{ route('logout') }}" class="mt-3">
            @csrf
            <button type="submit" class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700">Çıkış yap</button>
        </form>
    </div>
</div>
@endif
