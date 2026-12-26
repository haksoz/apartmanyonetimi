@php
    $warning = 'Giderler seçiliyse en az bir borçlandırma seçeneğini de işaretleyin.';
    $displayRelations = $fixedRelations ?? (! $usageValues['allow_expense'] ? [] : array_values(array_filter([
        $usageValues['allow_aidat'] ? 'aidat' : null,
        $usageValues['allow_malik_payi'] ? 'malik_payi' : null,
    ])));
    $invalidExpenseUsage = ($fixedRelations ?? null) === null && $usageValues['allow_expense'] && ! $usageValues['allow_aidat'] && ! $usageValues['allow_malik_payi'];
    $hasUsage = $usageValues['allow_aidat'] || $usageValues['allow_malik_payi'] || $displayRelations !== [];
@endphp
<div id="category-expense-relation-field">
    <p class="mb-2 text-sm font-semibold text-slate-700">Kullanım Alanları</p>
    <div role="status">
        <ul data-expense-type-info class="flex flex-wrap gap-1.5" @if (! $hasUsage) hidden @endif>
            @foreach (['allow_aidat', 'allow_malik_payi'] as $permission)
                @include('categories._usage-badge', ['usage' => $permission, 'label' => \App\Models\Category::USAGE_PERMISSIONS[$permission], 'visible' => $usageValues[$permission]])
            @endforeach
            @foreach ([\App\Enums\ExpenseRelation::Aidat, \App\Enums\ExpenseRelation::MalikPayi] as $relation)
                @include('categories._usage-badge', ['usage' => $relation->value, 'label' => $relation->label(), 'visible' => in_array($relation->value, $displayRelations, true)])
            @endforeach
        </ul>
        <p data-usage-empty class="text-xs text-slate-500" @if ($hasUsage || $invalidExpenseUsage) hidden @endif>Kullanım alanı seçilmedi</p>
        <p data-usage-note class="mt-2 rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm font-semibold text-sky-900" @if ($invalidExpenseUsage) hidden @endif>{{ ($fixedRelations ?? null) === null
            ? 'Giderler seçildiğinde, gider türleri seçili borçlandırma seçeneklerine göre otomatik belirlenir.'
            : 'Bu kategorinin gider türü sabittir.' }}</p>
        <p data-usage-warning class="mt-2 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm font-semibold text-amber-900" @if (! $invalidExpenseUsage) hidden @endif>{{ $warning }}</p>
    </div>
    @unless ($invalidExpenseUsage)
        @error('allow_expense')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
    @endunless
</div>
<script>
(() => {
    const field = document.getElementById('category-expense-relation-field');
    const form = field.closest('form');
    const aidat = form.querySelector('[name="allow_aidat"]');
    const owner = form.querySelector('[name="allow_malik_payi"]');
    const expense = form.querySelector('[name="allow_expense"]');
    const fixed = @json($fixedRelations ?? null);
    const warning = field.querySelector('[data-usage-warning]');
    const note = field.querySelector('[data-usage-note]');
    const empty = field.querySelector('[data-usage-empty]');
    const list = field.querySelector('[data-expense-type-info]');
    const badges = list.querySelectorAll('[data-usage-badge]');
    const refresh = () => {
        const invalid = fixed === null && expense.checked && !aidat.checked && !owner.checked;
        const active = {
            allow_aidat: aidat.checked,
            allow_malik_payi: owner.checked,
            aidat: fixed?.includes('aidat') ?? (expense.checked && aidat.checked),
            malik_payi: fixed?.includes('malik_payi') ?? (expense.checked && owner.checked),
        };
        const hasUsage = Object.values(active).some(Boolean);
        badges.forEach(badge => { badge.hidden = !active[badge.dataset.usageBadge]; });
        list.hidden = !hasUsage;
        empty.hidden = hasUsage || invalid;
        note.hidden = invalid;
        warning.hidden = !invalid;
        expense.setCustomValidity(invalid ? warning.textContent.trim() : '');
    };
    [aidat, owner, expense].forEach(input => input.addEventListener('change', refresh));
    refresh();
})();
</script>
