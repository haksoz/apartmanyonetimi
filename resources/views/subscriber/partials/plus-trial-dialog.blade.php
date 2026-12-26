@php($trialStart = now())
<dialog id="plus-trial-{{ $apartment->id }}" aria-labelledby="plus-trial-title-{{ $apartment->id }}" aria-describedby="plus-trial-description-{{ $apartment->id }}" class="m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-md overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 shadow-xl backdrop:bg-slate-950/50 sm:p-6">
    <div class="flex h-11 w-11 items-center justify-center rounded-full bg-emerald-50 text-emerald-700" aria-hidden="true"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5L12 3Zm8-1v4m-2-2h4"/></svg></div>
    <h2 id="plus-trial-title-{{ $apartment->id }}" class="mt-4 text-lg font-bold text-slate-950">Plus’ı ücretsiz deneyin</h2>
    <p id="plus-trial-description-{{ $apartment->id }}" class="mt-3 text-sm leading-relaxed text-slate-600"><strong class="font-semibold text-slate-900">{{ $apartment->name }}</strong> için bir aylık ücretsiz Plus denemenizi başlatmak üzeresiniz.</p>
    <dl class="mt-4 space-y-3 rounded-xl bg-slate-50 p-4 text-sm">
        <div class="flex justify-between gap-3"><dt class="text-slate-500">Başlangıç</dt><dd data-trial-start class="font-semibold text-slate-900">{{ $trialStart->format('d.m.Y') }}</dd></div>
        <div class="flex justify-between gap-3"><dt class="text-slate-500">Bitiş</dt><dd data-trial-end class="font-semibold text-slate-900">{{ $trialStart->copy()->addMonth()->format('d.m.Y') }}</dd></div>
        <div class="flex justify-between gap-3 border-t border-slate-200 pt-3"><dt class="text-slate-700">Bugün ödenecek</dt><dd class="font-bold text-emerald-700">0 TL</dd></div>
    </dl>
    <p class="mt-4 text-sm leading-relaxed text-slate-700">Deneme hakkınız bu apartman için bir defalıktır. Denemeyi başlattığınızda süreniz işlemeye başlar. Satın alma zorunluluğu yoktur; tek apartman yönetiyorsanız süre sonunda ücretsiz Temel kullanıma dönebilirsiniz.</p>
    <form method="POST" action="{{ route('subscriber.apartments.plus-trial', $apartment) }}" class="mt-4 flex gap-2" data-trial-form>
        @csrf
        <input type="hidden" name="confirm_trial" value="1">
        <button type="button" data-trial-close class="min-h-12 rounded-xl border border-slate-300 px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50" autofocus>Vazgeç</button>
        <button type="submit" class="min-h-12 flex-1 rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white hover:bg-emerald-800">Denemeyi Başlat</button>
    </form>
</dialog>
@once
<script>
(() => {
    const setup = () => {
    const serverNow = {{ now()->getTimestampMs() }};
    const loadedAt = performance.now();
    const timeZone = @json(config('app.timezone'));
    const dateParts = new Intl.DateTimeFormat('en-CA', {timeZone, year: 'numeric', month: '2-digit', day: '2-digit'});
    const displayDate = date => new Intl.DateTimeFormat('tr-TR', {timeZone: 'UTC', year: 'numeric', month: '2-digit', day: '2-digit'}).format(date);
    document.querySelectorAll('[data-trial-open]').forEach(button => {
        button.addEventListener('click', () => {
            const dialog = document.getElementById(button.dataset.trialOpen);
            if (!dialog || dialog.open) return;
            const parts = Object.fromEntries(dateParts.formatToParts(new Date(serverNow + performance.now() - loadedAt)).map(part => [part.type, part.value]));
            const start = new Date(Date.UTC(Number(parts.year), Number(parts.month) - 1, Number(parts.day)));
            const end = new Date(start);
            end.setUTCMonth(end.getUTCMonth() + 1);
            dialog.querySelector('[data-trial-start]').textContent = displayDate(start);
            dialog.querySelector('[data-trial-end]').textContent = displayDate(end);
            dialog.showModal();
        });
    });
    document.querySelectorAll('[data-trial-form]').forEach(form => {
        const dialog = form.closest('dialog');
        form.querySelector('[data-trial-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const bounds = dialog.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
        });
        form.addEventListener('submit', () => {
            const submit = form.querySelector('[type="submit"]');
            submit.disabled = true;
            submit.textContent = 'Başlatılıyor…';
        });
    });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', setup, {once: true});
    else setup();
})();
</script>
@endonce
