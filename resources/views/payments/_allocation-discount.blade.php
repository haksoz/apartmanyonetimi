@if ($allocation->due_id && $discountByDue->has($allocation->due_id))
    <div class="text-xs text-slate-600">Tazminat indirimi {{ number_format($discountByDue->get($allocation->due_id), 2, ',', '.') }} TL</div>
@endif
