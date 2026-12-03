@php
    $labels = array_filter(\App\Models\Category::USAGE_PERMISSIONS, fn ($permission) => $category->{$permission}, ARRAY_FILTER_USE_KEY);
    if ($category->allow_expense) {
        foreach ([\App\Enums\ExpenseRelation::Aidat, \App\Enums\ExpenseRelation::MalikPayi] as $relation) {
            if (in_array($relation->value, $category->expense_relations ?? [], true)) {
                unset($labels['allow_expense']);
                $labels[$relation->value] = $relation->label();
            }
        }
    }
@endphp
<ul class="flex flex-wrap gap-1.5" aria-label="Kullanım alanları">
    @forelse ($labels as $usage => $label)
        @include('categories._usage-badge', ['usage' => $usage, 'label' => $label])
    @empty
        <li class="text-xs text-slate-500">Kullanım alanı seçilmedi</li>
    @endforelse
</ul>
