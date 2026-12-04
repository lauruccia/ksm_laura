(() => {
    const page = document.querySelector('[data-company-page]');
    if (!page) return;

    page.querySelectorAll('[data-company-tabs]').forEach((group, groupIndex) => {
        const nav = group.querySelector('nav');
        const tabs = [...group.querySelectorAll('[data-company-tab]')];
        const panels = [...group.querySelectorAll('[data-company-panel]')];
        if (tabs.length !== panels.length || !tabs.length) return;
        nav.setAttribute('role', 'tablist');
        const select = (index, focus = false) => {
            tabs.forEach((tab, i) => {
                tab.setAttribute('aria-selected', String(i === index));
                tab.tabIndex = i === index ? 0 : -1;
                panels[i].hidden = i !== index;
            });
            if (focus) tabs[index].focus();
        };
        tabs.forEach((tab, i) => {
            tab.id = `cp-tab-${groupIndex}-${i}`;
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-controls', panels[i].id);
            panels[i].setAttribute('role', 'tabpanel');
            panels[i].setAttribute('aria-labelledby', tab.id);
            tab.addEventListener('click', (event) => { event.preventDefault(); select(i); });
            tab.addEventListener('keydown', (event) => {
                let next;
                if (['ArrowDown', 'ArrowRight'].includes(event.key)) next = (i + 1) % tabs.length;
                if (['ArrowUp', 'ArrowLeft'].includes(event.key)) next = (i + tabs.length - 1) % tabs.length;
                if (event.key === 'Home') next = 0;
                if (event.key === 'End') next = tabs.length - 1;
                if (next !== undefined) { event.preventDefault(); select(next, true); }
            });
        });
        const linked = panels.findIndex((panel) => `#${panel.id}` === location.hash);
        select(linked >= 0 ? linked : 0);
    });

    page.addEventListener('click', (event) => {
        const link = event.target.closest('[data-contact-subject]');
        if (!link || link.getAttribute('href') !== '#contatti') return;
        const subject = page.querySelector('[data-company-contact] [name=subject]');
        if (subject) subject.value = link.dataset.contactSubject.slice(0, 255);
    });
    if (page.hasAttribute('data-preview')) {
        page.addEventListener('submit', (event) => event.preventDefault());
        page.addEventListener('click', (event) => {
            const link = event.target.closest('a[href]');
            if (link && !link.getAttribute('href').startsWith('#') && !link.closest('[data-gallery]')) event.preventDefault();
        });
    }
})();
