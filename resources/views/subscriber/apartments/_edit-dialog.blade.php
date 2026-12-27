<dialog id="edit-apartment-dialog" aria-labelledby="edit-apartment-title" class="m-auto max-h-[calc(100dvh-1rem)] w-[calc(100%-1rem)] max-w-lg overflow-y-auto rounded-2xl bg-white p-0 shadow-xl backdrop:bg-slate-950/50">
    <form method="POST" action="{{ route('subscriber.apartments.update', $apartment) }}">
        @csrf
        @method('PUT')
        <h2 id="edit-apartment-title" tabindex="-1" autofocus class="border-b border-slate-100 px-4 py-4 text-lg font-bold text-slate-950 md:px-6">Bilgileri Düzenle</h2>
        @include('apartments._edit-fields')
        <div class="flex flex-wrap justify-end gap-2 border-t border-slate-100 px-4 py-4 md:px-6">
            <button type="button" onclick="this.closest('dialog').close()" class="min-h-11 rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">Vazgeç</button>
            <button type="submit" class="min-h-11 rounded-xl bg-zinc-700 px-4 text-sm font-semibold text-white hover:bg-zinc-800">Kaydet</button>
        </div>
    </form>
</dialog>
@if ($errors->hasAny(['name', 'province', 'district', 'address']) || request()->boolean('edit'))
    <script>document.getElementById('edit-apartment-dialog').showModal();</script>
@endif
