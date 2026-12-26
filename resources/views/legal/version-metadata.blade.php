<p class="mb-3 text-xs text-slate-500">
    Sürüm: {{ $documentVersion }}
    @if ($publicationDate)
        · Yayın tarihi: {{ $publicationDate->copy()->timezone(config('app.timezone'))->format('d.m.Y H:i') }}
    @endif
</p>
