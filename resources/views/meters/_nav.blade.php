<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
    <h1 class="text-2xl font-bold text-slate-950">Sayaç ve Pay Ölçer</h1>
    <nav class="grid w-full grid-cols-3 gap-2 sm:ml-auto sm:flex sm:w-auto sm:flex-wrap sm:justify-end" aria-label="Sayaç modülü">
        @foreach(['index' => 'Tüketim Girişi', 'history' => 'Tüketim Geçmişi', 'settings' => 'Ölçüm Ayarları'] as $page => $label)
            @php($isCurrent = request()->routeIs('meters.'.$page))
            <a href="{{ route('meters.'.$page, isset($navigationType) && $page !== 'history' ? ['consumption_type' => $navigationType] : []) }}" @if($isCurrent) aria-current="page" @endif class="flex min-h-11 items-center justify-center rounded-xl border px-1 py-2 text-center text-xs font-semibold sm:px-4 sm:py-2.5 sm:text-sm {{ $isCurrent ? 'border-transparent bg-slate-950 text-white hover:bg-slate-800' : 'border-slate-300 text-slate-700 hover:bg-slate-50' }}">{{ $label }}</a>
        @endforeach
    </nav>
</div>
@if($errors->any())
    <div role="alert" class="mb-4 rounded-xl bg-red-50 p-4 text-sm text-red-700"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
