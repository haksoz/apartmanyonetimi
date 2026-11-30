<details class="group relative shrink-0 [&_summary::-webkit-details-marker]:hidden" data-header-notifications>
    <summary aria-label="Bildirimler{{ $headerNotifications ? ', '.count($headerNotifications).' bildirim' : '' }}"
        class="relative grid size-10 cursor-pointer list-none place-items-center rounded-lg text-slate-700 hover:bg-slate-100">
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>
        </svg>
        @if ($headerNotifications)
            <span aria-hidden="true" class="absolute -right-0.5 -top-0.5 min-w-5 rounded-full bg-amber-200 px-1 text-center text-xs font-bold leading-5 text-amber-950">
                {{ count($headerNotifications) }}
            </span>
        @endif
    </summary>
    <section aria-label="Bildirim akışı" class="absolute -right-12 top-full z-50 mt-2 w-80 max-w-[calc(100vw-1rem)] overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg sm:right-0">
        <h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold text-slate-900">Bildirimler</h2>
        <ul class="max-h-[65vh] divide-y divide-slate-100 overflow-y-auto">
            @forelse ($headerNotifications as $notification)
                <li class="space-y-2 px-4 py-3">
                    <p class="break-words text-sm font-semibold text-slate-900">{{ $notification['title'] }}</p>
                    <p class="text-xs text-slate-600">{{ $notification['message'] }}</p>
                    <div class="flex flex-wrap items-center gap-4 text-xs">
                        <a href="{{ $notification['url'] }}" class="font-semibold text-slate-900 underline">{{ $notification['action'] }}</a>
                        @if ($dismissal = $notification['dismissal'] ?? null)
                            <form method="POST" action="{{ $dismissal['url'] }}">
                                @csrf
                                @foreach ($dismissal['fields'] as $name => $value)
                                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                @endforeach
                                <button class="text-slate-600 hover:text-slate-900">{{ $dismissal['label'] }}</button>
                            </form>
                        @endif
                    </div>
                </li>
            @empty
                <li class="px-4 py-5 text-sm text-slate-600">Şu anda bildiriminiz yok.</li>
            @endforelse
        </ul>
    </section>
</details>
<script>
    (() => {
        const notifications = document.currentScript.previousElementSibling;
        document.addEventListener('click', event => {
            if (notifications.open && !notifications.contains(event.target)) {
                notifications.open = false;
            }
        });
        notifications.addEventListener('keydown', event => {
            if (event.key === 'Escape' && notifications.open) {
                notifications.open = false;
                notifications.querySelector('summary').focus();
            }
        });
    })();
</script>
