@php
    $documents = ($includeMembership ?? true) ? [
        'membership' => ['Üyelik Sözleşmesi', 'Üyelik sözleşmesini okudum, kabul ediyorum.'],
    ] : [];
    $documents['privacy'] = ['Gizlilik ve KVKK', 'Gizlilik ve KVKK aydınlatmasını okudum, kabul ediyorum.'];
@endphp

@foreach ($documents as $document => [$title, $acceptLabel])
    @php
        $field = 'accept_'.$document;
        $dialogId = $document.'-dialog';
    @endphp
    <label class="flex cursor-pointer items-start gap-2 text-xs leading-snug text-slate-600" data-consent-open="{{ $dialogId }}">
        <input type="checkbox" name="{{ $field }}" value="1" class="mt-0.5" @checked(in_array(old($field), ['yes', 'on', 1, '1', true, 'true'], true)) required>
        <span>{{ $acceptLabel }}</span>
    </label>
    @error($field)<div class="text-sm text-red-600">{{ $message }}</div>@enderror

    <dialog id="{{ $dialogId }}" aria-labelledby="{{ $dialogId }}-title" class="m-auto w-[calc(100%_-_2rem)] max-w-md rounded-2xl bg-white p-4 shadow-xl backdrop:bg-black/50">
        <h2 id="{{ $dialogId }}-title" class="text-base font-bold text-slate-950">{{ $title }}</h2>
        <div class="mt-3 max-h-64 overflow-y-auto text-sm leading-relaxed text-slate-600" tabindex="0">
            @include('legal.content.'.$document)
        </div>
        <div class="mt-4 flex flex-wrap justify-end gap-2">
            <button type="button" data-consent-close class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700">Kapat</button>
            <button type="button" data-consent-accept="{{ $field }}" class="rounded-lg bg-slate-950 px-3 py-2 text-sm font-semibold text-white">Okudum, kabul ediyorum</button>
        </div>
    </dialog>
@endforeach

<script>
    document.querySelectorAll('[data-consent-open]').forEach(function (label) {
        const dialog = document.getElementById(label.dataset.consentOpen);
        const checkbox = label.querySelector('input');
        const close = dialog.querySelector('[data-consent-close]');

        label.addEventListener('click', function (event) {
            event.preventDefault();
            dialog.showModal();
            close.focus();
        });
        close.addEventListener('click', () => dialog.close());
        dialog.querySelector('[data-consent-accept]').addEventListener('click', function () {
            checkbox.checked = true;
            dialog.close();
        });
        dialog.addEventListener('close', () => checkbox.focus());
        dialog.addEventListener('click', function (event) {
            if (event.target !== dialog) return;
            const { left, right, top, bottom } = dialog.getBoundingClientRect();
            if (event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom) {
                dialog.close();
            }
        });
    });
</script>
