<script>
    (() => {
        const form = document.getElementById(@json($previewFormId));
        const refresh = document.querySelector('[data-preview-refresh]');
        const progress = document.querySelector('[data-preview-progress]');
        if (!refresh || typeof form.requestSubmit !== 'function') return;

        refresh.hidden = true;
        form.querySelectorAll(@json($previewDecisionSelector)).forEach(input => {
            input.addEventListener('change', () => form.requestSubmit(refresh));
        });

        form.addEventListener('submit', event => {
            if (event.submitter !== refresh) return;

            form.inert = true;
            progress.hidden = false;
            progress.textContent = 'İşlem özeti güncelleniyor…';
        });

        window.addEventListener('pageshow', () => {
            form.inert = false;
            progress.hidden = true;
            progress.textContent = '';
        });
    })();
</script>
