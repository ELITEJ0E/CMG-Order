//

// HTML editor for Settings → policy pages. Quill is loaded only on pages that
// have an editor, so it isn't in the bundle for every portal page.
const policyEditor = document.querySelector('[data-policy-editor]');
if (policyEditor) {
    Promise.all([import('quill'), import('quill/dist/quill.snow.css')]).then(([{ default: Quill }]) => {
        const input = document.getElementById(policyEditor.dataset.input);
        const quill = new Quill(policyEditor, {
            theme: 'snow',
            placeholder: 'Write your policy here…',
            modules: {
                toolbar: [
                    [{ header: [2, 3, false] }],
                    ['bold', 'italic', 'underline', 'strike'],
                    [{ list: 'ordered' }, { list: 'bullet' }],
                    ['blockquote', 'link'],
                    [{ align: [] }],
                    ['clean'],
                ],
            },
        });

        if (input.value) {
            quill.clipboard.dangerouslyPasteHTML(input.value);
        }

        // Keep the hidden input in sync; an empty editor saves as empty.
        // Uses Quill's own HTML (not getSemanticHTML, which turns spaces into
        // &nbsp; in 2.0.x). Its bullet lists are <ol><li data-list="bullet">;
        // the mini's .policy-content CSS renders those correctly.
        const sync = () => {
            input.value = quill.getText().trim() === '' ? '' : quill.root.innerHTML;
        };
        quill.on('text-change', sync);
        policyEditor.closest('form')?.addEventListener('submit', sync);
    });
}
