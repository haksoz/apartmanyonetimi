<div class="flex items-center gap-0.5 whitespace-nowrap">
    <span aria-hidden="true" title="Sürükleyerek sırala" class="hidden cursor-grab px-1 md:inline text-slate-400 active:cursor-grabbing">⠿</span>
    <div class="flex items-center gap-0.5">
        <button type="button" data-move="up" title="Yukarı taşı" aria-label="{{ $category->name }} yukarı taşı" class="inline-flex size-11 items-center justify-center rounded-lg bg-slate-100 text-lg md:size-7 md:bg-transparent md:text-sm leading-none text-slate-500 hover:bg-slate-100 hover:text-slate-900 disabled:opacity-25 disabled:cursor-default">↑</button>
        <button type="button" data-move="down" title="Aşağı taşı" aria-label="{{ $category->name }} aşağı taşı" class="inline-flex size-11 items-center justify-center rounded-lg bg-slate-100 text-lg md:size-7 md:bg-transparent md:text-sm leading-none text-slate-500 hover:bg-slate-100 hover:text-slate-900 disabled:opacity-25 disabled:cursor-default">↓</button>
    </div>
</div>
