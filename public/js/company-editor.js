(() => {
    document.querySelectorAll('form[data-company-editor]').forEach((form) => {
        form.classList.add('ce-form');
        const labels = { identita: 'Identità', contenuti: 'Contenuti', modello: 'Modello', immagini: 'Immagini', contatti: 'Contatti', orari: 'Orari', domini: 'Domini', gestione: 'Gestione' };
        const inferred = { 'azienda e accesso': 'identita', 'contatti e spedizioni': 'contatti', 'kmoney': 'gestione', 'dominio proprio': 'domini', 'indirizzo e descrizione': 'contatti', 'indirizzo e posizione': 'contatti', 'orari di apertura': 'orari', 'immagini': 'immagini' };
        const sections = [...form.querySelectorAll(':scope > section.ksm-box')];
        sections.forEach((section) => { section.dataset.editorSection ||= inferred[section.querySelector('h2')?.textContent.trim().toLowerCase()] || 'gestione'; });
        const nav = document.createElement('nav');
        nav.className = 'ce-tabs';
        nav.setAttribute('aria-label', 'Modifica pagina azienda');
        const show = (key) => {
            sections.forEach((section) => { section.hidden = section.dataset.editorSection !== key; });
            nav.querySelectorAll('button').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.group === key)));
        };
        Object.entries(labels).forEach(([key, label]) => {
            if (!sections.some((section) => section.dataset.editorSection === key)) return;
            const button = document.createElement('button');
            button.type = 'button'; button.textContent = label; button.dataset.group = key;
            button.addEventListener('click', () => show(key)); nav.append(button);
        });
        form.prepend(nav);
        const initialError = form.querySelector('.ksm-error')?.closest('[data-editor-section]');
        show(initialError?.dataset.editorSection || 'contenuti');
        form.addEventListener('invalid', (event) => { const section = event.target.closest('[data-editor-section]'); if (section) show(section.dataset.editorSection); }, true);

        let status = form.querySelector('[data-editor-status]');
        if (!status) { status = document.createElement('span'); status.setAttribute('role', 'status'); status.setAttribute('aria-live', 'polite'); form.querySelector('.ksm-savebar')?.append(status); }
        const dirty = () => { status.textContent = 'Modifiche da salvare'; };
        form.addEventListener('input', dirty); form.addEventListener('change', dirty);
        const blocks = form.querySelector('[data-company-blocks]');
        const template = form.querySelector('[data-company-block-template]');
        let blockIndex = Math.max(0, ...[...form.querySelectorAll('[data-company-block] input')].map((input) => Number(input.name.match(/\[(\d+)\]/)?.[1]) || 0)) + 1;
        const addBlock = () => {
            if (!blocks || !template || blocks.children.length >= Number(blocks.dataset.max)) return;
            const holder = document.createElement('div'); holder.innerHTML = template.innerHTML.replaceAll('__INDEX__', String(blockIndex++));
            const block = holder.firstElementChild; blocks.append(block); window.KsmRichText?.init(block); dirty();
        };
        form.querySelector('[data-add-company-block]')?.addEventListener('click', addBlock);
        form.addEventListener('click', (event) => {
            const remove = event.target.closest('[data-remove-company-block]');
            if (remove) { const block = remove.closest('[data-company-block]'); window.KsmRichText?.destroy(block); block.remove(); if (!blocks.children.length) addBlock(); dirty(); }
            const move = event.target.closest('[data-move-block]');
            if (move) { const block = move.closest('[data-company-block]'); if (move.dataset.moveBlock === 'up' && block.previousElementSibling) block.previousElementSibling.before(block); else if (move.dataset.moveBlock === 'down' && block.nextElementSibling) block.nextElementSibling.after(block); dirty(); }
            const model = event.target.closest('[data-choose-company-model]');
            if (model) { const select = form.elements.site_template; select.value = model.dataset.chooseCompanyModel; select.dispatchEvent(new Event('change', { bubbles: true })); }
        });
        const markModel = () => form.querySelectorAll('[data-choose-company-model]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.chooseCompanyModel === form.elements.site_template?.value)));
        form.elements.site_template?.addEventListener('change', markModel); markModel();
        form.elements.site_color?.addEventListener('input', () => { form.elements.site_color_default.checked = false; });
        const sync = () => {
            window.KsmRichText?.sync(form);
            blocks?.querySelectorAll('[data-company-block]').forEach((block, index) => block.querySelectorAll('input[name^="site_sections"],textarea[name^="site_sections"]').forEach((input) => { input.name = input.name.replace(/\[\d+\]/, `[${index}]`); }));
        };
        form.addEventListener('submit', sync);

        if (!form.dataset.previewUrl) return;
        const toolbar = document.createElement('div'); toolbar.className = 'ce-toolbar';
        toolbar.innerHTML = '<div><strong>La tua presenza online</strong><span>Contenuti, modello e anteprima della pagina</span></div><div class="ce-toolbar__actions"><label>Contesto <select data-preview-context><option value="company">Dominio azienda</option><option value="platform">Dentro KSM</option></select></label><button class="ksm-btn ksm-btn--ghost" type="button" data-load-preview>Anteprima delle modifiche</button></div>';
        form.prepend(toolbar);
        const preview = document.createElement('aside'); preview.className = 'ce-preview'; preview.hidden = true;
        preview.innerHTML = '<header><strong>Anteprima non salvata</strong><div><button type="button" data-expand-preview>Amplia</button><button type="button" data-close-preview>Chiudi</button></div></header><iframe title="Anteprima della pagina azienda" sandbox="allow-scripts allow-same-origin"></iframe><p data-preview-status role="status" aria-live="polite"></p>';
        form.append(preview);
        const load = toolbar.querySelector('[data-load-preview]');
        let pending = false;
        load.addEventListener('click', async () => {
            if (pending) return;
            pending = true; load.disabled = true; sync();
            const data = new FormData(form); data.delete('_method');
            [...data.entries()].forEach(([name, value]) => { if (value instanceof File) data.delete(name); });
            data.set('preview_context', toolbar.querySelector('[data-preview-context]').value);
            preview.hidden = false; form.classList.add('ce-preview-open');
            const note = preview.querySelector('[data-preview-status]'); note.textContent = 'Preparazione anteprima…';
            try {
                const response = await fetch(form.dataset.previewUrl, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: data });
                if (!response.ok) {
                    const error = await response.json().catch(() => ({}));
                    throw new Error(Object.values(error.errors || {}).flat()[0] || 'Non è stato possibile caricare l’anteprima.');
                }
                preview.querySelector('iframe').srcdoc = await response.text();
                note.textContent = 'Questa anteprima usa i testi e il modello del modulo. Salva per pubblicare le modifiche; le nuove immagini si vedranno dopo il salvataggio.';
                load.textContent = 'Aggiorna anteprima';
            } catch (error) { note.textContent = error.message; }
            finally { pending = false; load.disabled = false; }
        });
        preview.querySelector('[data-close-preview]').addEventListener('click', () => { preview.hidden = true; form.classList.remove('ce-preview-open', 'ce-preview-expanded'); });
        preview.querySelector('[data-expand-preview]').addEventListener('click', (event) => { const expanded = form.classList.toggle('ce-preview-expanded'); event.currentTarget.textContent = expanded ? 'Affianca' : 'Amplia'; });
    });
})();
