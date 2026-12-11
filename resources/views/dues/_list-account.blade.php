@if ($due->unit || $due->account)
    <div class="mt-1.5 flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm">
        @if ($due->unit)
            <span class="whitespace-nowrap rounded-md bg-emerald-100 px-1.5 py-0.5 text-xs font-semibold text-emerald-800">Daire {{ str_pad($due->unit->unit_no, 2, '0', STR_PAD_LEFT) }}</span>
        @endif
        @if ($due->account)
            <span class="min-w-0 break-words font-medium text-slate-700">{{ $due->account->name }}</span>
            @if ($due->account->type_label !== '')
                <span class="whitespace-nowrap text-xs text-slate-500">({{ $due->account->type_label }})</span>
            @endif
        @endif
    </div>
@endif
