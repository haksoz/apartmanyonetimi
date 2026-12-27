<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('setup_title', 'Apartman Kurulumu') — AidatCep</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    <style>
        #apartment-setup-dialog { width: min(@yield('setup_width', '44rem'), calc(100% - 2rem)); max-width: none; max-height: calc(100dvh - 2rem); margin: auto; padding: 0; border: 0; overflow-y: auto; overscroll-behavior: contain; }
        #apartment-setup-dialog::backdrop { background: rgb(15 23 42 / .18); -webkit-backdrop-filter: blur(6px); backdrop-filter: blur(6px); }
        #apartment-setup-title:focus { outline: none; }
        @media (max-width: 640px) {
            #apartment-setup-dialog { width: calc(100% - 1rem); max-height: calc(100dvh - 1rem); border-radius: 1rem; }
            .apartment-setup-wizard > header { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 0.25rem 0.75rem; }
            .apartment-setup-wizard .setup-header-copy { display: contents; }
            .apartment-setup-wizard .setup-header-brand { grid-area: 1 / 1; margin-bottom: 0; }
            .apartment-setup-wizard .setup-header-actions { grid-area: 1 / 2; }
            .apartment-setup-wizard #apartment-setup-title { grid-area: 2 / 1 / 3 / -1; }
            .apartment-setup-wizard #apartment-setup-description { grid-area: 3 / 1 / 4 / -1; margin-top: 0; overflow-wrap: anywhere; }
            .apartment-setup-wizard main :is(input:not([type="hidden"], [type="radio"], [type="checkbox"]), select, textarea) { min-height: 44px; font-size: 1rem; }
            .apartment-setup-wizard :is(#apartment-setup-close, main button[type="submit"]) { min-height: 44px; }
            .apartment-setup-wizard #apartment-setup-close { display: inline-flex; align-items: center; }
        }
    </style>
    @stack('setup_styles')
</head>
<body class="min-h-screen bg-slate-100 text-slate-900">
    <dialog id="apartment-setup-dialog" aria-labelledby="apartment-setup-title" aria-describedby="apartment-setup-description" class="rounded-2xl bg-slate-50 shadow-xl @hasSection('wizard_steps') apartment-setup-wizard @endif">
        <header class="sticky top-0 z-10 flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 bg-white p-4 sm:px-6">
            <div class="setup-header-copy min-w-0">
                <div class="setup-header-brand mb-2 flex items-center gap-2">
                    <img src="{{ asset('images/logo.png') }}" alt="" class="h-8 w-auto">
                    <span class="text-xl font-bold"><span style="color:#336633">Aidat</span><span class="text-slate-400">Cep</span></span>
                </div>
                <h1 id="apartment-setup-title" tabindex="-1" class="text-lg font-bold text-slate-950">@yield('setup_title', 'Apartman Kurulumu')</h1>
                <p id="apartment-setup-description" class="mt-1 text-xs text-slate-500">@hasSection('setup_description') @yield('setup_description') @else {{ $apartment->name ?? 'Yeni apartman' }} · Kaydettiğiniz adımlara daha sonra devam edebilirsiniz. @endif</p>
            </div>
            <div class="setup-header-actions ml-auto flex shrink-0 items-center gap-2">
                @yield('setup_actions')
                <a id="apartment-setup-close" href="@yield('setup_close_url', route('subscriber.dashboard'))" aria-label="Pencereyi kapat" class="shrink-0 rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100">Kapat</a>
            </div>
        </header>
        <main class="p-4 sm:p-6">
            @yield('wizard_steps')
            @if (session('status'))
                <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
            @endif
            @if (session('error'))
                <p class="mb-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ session('error') }}</p>
            @endif
            @if ($errors->any())
                <ul role="alert" class="mb-4 list-inside list-disc rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            @endif
            @yield('content')
        </main>
    </dialog>
    <script>
        (() => {
            const dialog = document.getElementById('apartment-setup-dialog');
            const confirmClose = @json($__env->hasSection('setup_confirm_close'));
            const closeMessage = @json(trim($__env->yieldContent('setup_close_message', 'İşlemi tamamlamadan çıkmak istiyor musunuz?')));
            let exitBusy = false;
            const finishClose = async (reason = null) => {
                if (exitBusy) return false;
                const form = document.getElementById('payment-exit-form');
                if (!form) { window.location.assign(document.getElementById('apartment-setup-close').href); return; }
                exitBusy = true;
                try {
                    const data = new FormData(form);
                    if (reason) data.set('reason', reason);
                    const response = await fetch(form.action, {method: 'POST', body: data, headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
                    if (!response.ok) throw new Error('exit_failed');
                    const result = await response.json();
                    form.dataset.exitSent = '1';
                    window.dispatchEvent(new Event('payment-screen-exited'));
                    window.location.assign(result.redirect);
                    return true;
                } catch (_) {
                    const error = document.getElementById('payment-exit-error');
                    error.textContent = 'Çıkış kaydedilemedi. Lütfen tekrar deneyin.';
                    error.hidden = false;
                    exitBusy = false;
                    return false;
                }
            };
            if (document.getElementById('payment-exit-form')) window.payCardExit = finishClose;
            document.getElementById('apartment-setup-close').addEventListener('click', event => {
                if (confirmClose) {
                    event.preventDefault();
                    if (!exitBusy && window.confirm(closeMessage)) finishClose();
                }
            });
            dialog.showModal();
            if (confirmClose) {
                dialog.addEventListener('click', event => {
                    if (event.target !== dialog) return;
                    const bounds = dialog.getBoundingClientRect();
                    const outside = event.clientX < bounds.left || event.clientX > bounds.right
                        || event.clientY < bounds.top || event.clientY > bounds.bottom;
                    if (outside && !exitBusy && window.confirm(closeMessage)) finishClose();
                });
            }
            document.getElementById('apartment-setup-title').focus();
            dialog.addEventListener('cancel', event => {
                event.preventDefault();
                if (confirmClose) {
                    if (!exitBusy && window.confirm(closeMessage)) finishClose();
                    return;
                }
                // Escape first dismisses an open consent text within the setup dialog.
                const openConsent = Array.from(dialog.querySelectorAll('[role="dialog"]')).find(node => !node.classList.contains('hidden'));
                if (openConsent) {
                    openConsent.querySelector('[data-consent-close]')?.click();
                    return;
                }
                window.location.assign(document.getElementById('apartment-setup-close').href);
            });
        })();
    </script>
</body>
</html>
