<fieldset id="expense-type-field" class="md:col-span-2" aria-describedby="expense-relation-help">
    <legend class="mb-2 block text-sm font-medium text-slate-600">Gider Türü</legend>
    <div class="grid gap-3 sm:grid-cols-2">
        @foreach ([\App\Enums\ExpenseRelation::Aidat, \App\Enums\ExpenseRelation::MalikPayi] as $relation)
            <label class="cursor-pointer">
                <input type="radio" name="expense_relation" value="{{ $relation->value }}" class="peer sr-only" required @checked($selectedRelation === $relation->value)>
                <span class="block h-full rounded-xl border-2 border-slate-200 p-4 transition-all peer-checked:border-sky-500 peer-checked:bg-sky-50 peer-focus-visible:ring-2 peer-focus-visible:ring-sky-600 peer-focus-visible:ring-offset-2 hover:bg-sky-50">
                    <span class="block text-sm font-semibold text-slate-800">{{ $relation->label() }}</span>
                    <span class="mt-1 block text-xs text-slate-600">{{ $relation->description() }}</span>
                </span>
            </label>
        @endforeach
    </div>
    @if ($selectedRelation === 'unassigned')
    <label id="expense-relation-unassigned" class="mt-3 inline-flex cursor-pointer items-center gap-2 text-sm text-slate-600">
        <input type="radio" name="expense_relation" value="unassigned" checked class="border-slate-300 text-sky-600 focus:ring-sky-500">
        {{ \App\Enums\ExpenseRelation::Unassigned->label() }}
    </label>
    @endif
    <p id="expense-relation-help" class="mt-2 text-xs leading-relaxed text-slate-500">Raporlarda doğru sınıflandırma için gider türünü seçin. Kategori seçimi gider türünü değiştirmez. Bu seçim tek başına borçlandırma oluşturmaz.</p>
    @error('expense_relation')<div class="mt-2 text-sm text-red-600">{{ $message }}</div>@enderror
</fieldset>

<script>
    (() => {
        const init = () => {
            const category = document.getElementById('category_id');
            const field = document.getElementById('expense-type-field');
            const initialRelation = field.querySelector(':checked')?.value || 'unassigned';
            const initialCategory = category.value;
            const categoriesByRelation = new Map();
            let activeRelation = initialRelation;

            const syncCategories = (relation) => {
                const preferred = categoriesByRelation.get(relation) ?? category.value;
                let selected = '';

                for (const option of category.options) {
                    const compatible = !option.value || relation === 'unassigned'
                        || option.dataset.expenseRelations.split(',').includes(relation)
                        || (relation === initialRelation && option.value === initialCategory);
                    option.hidden = option.disabled = !compatible;
                    if (compatible && option.value === preferred) {
                        selected = option.value;
                    }
                }
                category.value = selected;
            };

            field.addEventListener('change', ({ target }) => {
                categoriesByRelation.set(activeRelation, category.value);
                activeRelation = target.value;
                document.getElementById('expense-relation-unassigned')?.remove();
                syncCategories(activeRelation);
            });

            syncCategories(initialRelation);
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', init, { once: true });
        } else {
            init();
        }
    })();
</script>
