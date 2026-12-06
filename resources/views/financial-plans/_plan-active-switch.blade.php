<label for="is_active" class="flex cursor-pointer items-center justify-between gap-3 rounded-xl bg-slate-50 px-3 py-2.5">
    <span>
        <span class="block text-sm font-medium text-slate-800">Plan aktif</span>
        <span id="active-help" class="block text-xs text-slate-600">{{ $inactivePlanHelp }}</span>
    </span>
    <span class="relative inline-flex shrink-0 items-center">
        <input type="hidden" name="is_active" value="0">
        <input id="is_active" name="is_active" type="checkbox" value="1" role="switch" aria-label="Plan aktif" aria-describedby="active-help" @checked(old('is_active', $plan->is_active ?? true)) class="peer sr-only">
        <span aria-hidden="true" class="h-6 w-11 rounded-full bg-slate-300 transition-colors peer-checked:bg-emerald-700 peer-focus-visible:ring-2 peer-focus-visible:ring-emerald-500 peer-focus-visible:ring-offset-2 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:transition-transform after:content-[''] peer-checked:after:translate-x-5"></span>
    </span>
</label>
@error('is_active')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
