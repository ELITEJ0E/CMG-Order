<script>
    (function () {
        document.querySelectorAll('[data-pg-form]').forEach((form) => {
            const showFields = () => {
                const chosen = form.querySelector('[data-pg-provider]:checked');
                form.querySelectorAll('[data-pg-fields]').forEach((el) => { el.hidden = !chosen || el.dataset.pgFields !== chosen.value; });
            };
            const envNote = () => {
                const live = form.querySelector('[data-pg-env]:checked')?.value === 'production';
                const note = form.querySelector('[data-pg-env-note]');
                if (!note) return;
                note.textContent = live
                    ? 'Live: real payments will be charged. Use your production details.'
                    : 'Testing: use the provider\'s sandbox / test details. No real money moves.';
                note.classList.toggle('live', live);
            };
            const mode = () => {
                const own = form.querySelector('[data-pg-mode]:checked')?.value !== 'inherit';
                const box = form.querySelector('[data-pg-own]');
                if (box) {
                    box.hidden = !own;
                    box.querySelectorAll('input, textarea').forEach((el) => { el.disabled = !own; });
                }
            };
            form.addEventListener('change', () => { showFields(); envNote(); mode(); });
            showFields(); envNote(); mode();
        });
    })();
</script>
