// Editor delle descrizioni: titoli, elenchi, tabelle, collegamenti, codice HTML.
// Usa Jodit (public/vendor/jodit, licenza MIT) sulle caselle con data-richtext.
// Senza script resta la casella di testo, e in ogni caso il server ripulisce
// l'HTML prima di salvarlo: l'editor e' comodita', non sicurezza.
(() => {
    if (typeof window.Jodit === 'undefined') {
        return;
    }

    const TAG = /<\/?[a-z][a-z0-9]*(\s[^>]*)?\/?>/i;
    const escape = (text) => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    // Solo cio' che il server tiene: niente colori, immagini o allineamenti
    // che verrebbero tolti al salvataggio.
    const BUTTONS = [
        'undo', 'redo', '|',
        'paragraph', '|',
        'bold', 'italic', 'underline', 'strikethrough', 'superscript', 'subscript', '|',
        'ul', 'ol', 'outdent', 'indent', '|',
        'link', 'table', 'hr', '|',
        'eraser', 'selectall', '|',
        'fullsize', 'source',
    ];

    const instances = new Map();
    const init = (root = document) => root.querySelectorAll('textarea[data-richtext]').forEach((textarea) => {
        if (instances.has(textarea)) return;
        // Le descrizioni vecchie sono testo semplice: gli a capo diventano paragrafi.
        if (textarea.value.trim() !== '' && !TAG.test(textarea.value)) {
            textarea.value = textarea.value
                .split(/\r?\n{2,}/)
                .map((block) => `<p>${escape(block.trim()).replace(/\r?\n/g, '<br>')}</p>`)
                .join('');
        }

        const editor = Jodit.make(textarea, {
            language: 'it',
            height: Number(textarea.dataset.richtextHeight) || 440,
            minHeight: 260,
            buttons: BUTTONS,
            buttonsMD: BUTTONS,
            buttonsSM: BUTTONS,
            buttonsXS: BUTTONS,
            toolbarAdaptive: true,
            toolbarSticky: false,
            enter: 'p',
            spellcheck: true,
            statusbar: true,
            showCharsCounter: true,
            showWordsCounter: true,
            showXPathInStatusbar: false,
            // Incollare da Word o da una pagina: resta la struttura, non gli stili.
            askBeforePasteHTML: false,
            askBeforePasteFromWord: false,
            defaultActionOnPaste: 'insert_clear_html',
            link: { openInNewTabCheckbox: false, noFollowCheckbox: false, modeClassName: false },
            controls: {
                paragraph: {
                    list: {
                        p: 'Paragrafo',
                        h2: 'Titolo',
                        h3: 'Sottotitolo',
                        h4: 'Titoletto',
                        blockquote: 'Citazione',
                    },
                },
            },
            cleanHTML: { fillEmptyParagraph: false },
            // Niente immagini caricate qui: le foto stanno nella galleria.
            uploader: { insertImageAsBase64URI: false },
            placeholder: 'Racconta l\'azienda: chi siete, cosa offrite, cosa vi distingue…',
        });

        const sync = () => {
            if (typeof editor.synchronizeValues === 'function') {
                editor.synchronizeValues();
            }
        };

        if (editor.editor) {
            editor.editor.setAttribute('role', 'textbox');
            editor.editor.setAttribute('aria-multiline', 'true');
            editor.editor.setAttribute('aria-label', textarea.labels?.[0]?.textContent.trim() || 'Testo formattato');
        }
        const form = textarea.form;
        form?.addEventListener('submit', sync);
        instances.set(textarea, { editor, sync, form });
    });
    window.KsmRichText = {
        init,
        sync(root = document) { instances.forEach((instance, textarea) => { if (root.contains(textarea)) instance.sync(); }); },
        destroy(root) { instances.forEach((instance, textarea) => { if (root.contains(textarea)) { instance.form?.removeEventListener('submit', instance.sync); instance.editor.destruct(); instances.delete(textarea); } }); },
    };
    init();
})();
