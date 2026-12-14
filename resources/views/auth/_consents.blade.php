@php
    $documentUser = array_key_exists('consentUser', get_defined_vars()) ? $consentUser : auth()->user();
    $documents = app(\App\Support\LegalConsent::class)->membershipDocuments(request(), $documentUser);
@endphp
<div data-membership-consents class="space-y-3">
@foreach ($documents as $document => $snapshot)
    @php
        $field = 'accept_'.$document;
        $dialogId = $document.'-dialog';
        $privacy = $document === \App\Support\LegalConsent::PRIVACY;
        $title = $privacy ? 'Gizlilik ve KVKK Aydınlatma Metni' : 'Üyelik Sözleşmesi';
        $label = $privacy ? 'Gizlilik ve KVKK Aydınlatma Metni’ni okudum.' : 'Üyelik Sözleşmesi’ni okudum ve kabul ediyorum.';
    @endphp
    <input type="hidden" name="membership_documents[{{ $document }}]" value="{{ $snapshot['token'] }}">
    <div data-consent-document="{{ $dialogId }}">
    <label class="flex cursor-pointer items-start gap-2 text-sm leading-snug text-slate-600">
        <input type="checkbox" name="{{ $field }}" value="1" class="mt-0.5" aria-controls="{{ $dialogId }}" aria-haspopup="dialog" required>
        <span>{{ $label }}</span>
    </label>
    <button type="button" data-consent-review aria-controls="{{ $dialogId }}" aria-haspopup="dialog" aria-label="{{ $title }}: Metni incele" class="ml-6 mt-1 text-xs font-semibold text-emerald-700 underline underline-offset-2">Metni incele</button>
    </div>
    @error($field)<div class="text-sm text-red-600">{{ $message }}</div>@enderror
    @error('membership_documents.'.$document)<div class="text-sm text-red-600">{{ $message }}</div>@enderror
    <dialog id="{{ $dialogId }}" aria-labelledby="{{ $dialogId }}-title" class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%_-_2rem)] max-w-2xl overflow-hidden rounded-2xl bg-white p-0 shadow-xl backdrop:bg-black/50">
      <div class="flex max-h-[calc(100dvh-2rem)] flex-col">
        <h2 id="{{ $dialogId }}-title" class="shrink-0 border-b border-slate-200 px-5 py-4 text-base font-bold text-slate-950">{{ $title }}</h2>
        <div data-consent-body class="min-h-0 overflow-y-auto overscroll-contain break-words px-5 py-4 text-sm leading-relaxed text-slate-600" tabindex="0" aria-label="{{ $title }} metni">
            @include('legal.content.'.$document, ['legalDocumentSnapshot' => $snapshot])
        </div>
        <div class="flex shrink-0 flex-wrap justify-end gap-2 border-t border-slate-200 px-5 py-4">
            <button type="button" data-consent-close class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700">Kapat</button>
            <button type="button" data-consent-accept class="rounded-lg bg-slate-950 px-3 py-2 text-sm font-semibold text-white">{{ $privacy ? 'Okudum' : 'Okudum, kabul ediyorum' }}</button>
        </div>
      </div>
    </dialog>
@endforeach
</div>
<script>
(() => {
    const root = document.currentScript.previousElementSibling;
    root.querySelectorAll('[data-consent-document]').forEach(row => {
        const dialog = root.querySelector('#' + row.dataset.consentDocument);
        const checkbox = row.querySelector('input');
        const review = row.querySelector('[data-consent-review]');
        const close = dialog.querySelector('[data-consent-close]');
        let returnFocus = checkbox;
        const open = trigger => {
            returnFocus = trigger;
            dialog.showModal();
            dialog.querySelector('[data-consent-body]').scrollTop = 0;
            close.focus();
        };
        checkbox.addEventListener('change', () => {
            if (checkbox.checked) {
                checkbox.checked = false;
                open(checkbox);
            }
        });
        review.addEventListener('click', () => open(review));
        close.addEventListener('click', () => dialog.close());
        dialog.querySelector('[data-consent-accept]').addEventListener('click', () => { checkbox.checked = true; dialog.close(); });
        dialog.addEventListener('close', () => returnFocus.focus());
        dialog.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const {left, right, top, bottom} = dialog.getBoundingClientRect();
            if (event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom) dialog.close();
        });
    });
})();
</script>
