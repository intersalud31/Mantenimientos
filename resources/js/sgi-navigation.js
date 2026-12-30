function editUrl(href, current) {
    const url = new URL(href, current);
    const here = new URL(current);
    if (url.origin !== here.origin || url.pathname !== here.pathname || url.pathname.replace(/\/$/, '') !== '/sgi') return null;
    if (!url.searchParams.has('element_edit') && !url.searchParams.has('plan_edit')) return null;
    return url;
}

function installSgiNavigation(window, document) {
    let requestNumber = 0;
    const modal = () => document.querySelector('[data-user-create-modal]');
    const isPlainClick = event => !event.defaultPrevented && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey;

    async function openEdit(url, push) {
        const request = ++requestNumber;
        const initialUrl = window.location.href;
        try {
            const response = await window.fetch(url.href, {credentials:'same-origin', headers:{'X-Requested-With':'XMLHttpRequest'}});
            if (response.redirected && new URL(response.url).pathname === '/login') {
                window.location.assign(response.url);
                return;
            }
            if (!response.ok) throw new Error('No se pudo abrir el formulario.');
            const html = await response.text();
            if (request !== requestNumber || window.location.href !== initialUrl) return;
            const page = new window.DOMParser().parseFromString(html, 'text/html');
            const next = page.querySelector('[data-user-create-modal]');
            const current = modal();
            if (!next || !current || next.hidden) throw new Error('Formulario no disponible.');
            current.replaceWith(next);
            if (push) window.history.pushState({sgiEditModal:true}, '', url.href);
            document.dispatchEvent(new window.Event('panel:users-updated'));
        } catch (_) {
            if (request === requestNumber && window.location.href === initialUrl) window.location.assign(url.href);
        }
    }

    document.addEventListener('click', event => {
        const close = event.target.closest('[data-user-create-close]');
        if (close && window.history.state?.sgiEditModal && modal()?.contains(close)) {
            window.history.back();
            return;
        }
        const cancel = event.target.closest('[data-user-create-modal] a[href$="#elements"]');
        if (cancel && isPlainClick(event) && window.history.state?.sgiEditModal) {
            event.preventDefault();
            modal().querySelector('[data-user-create-close]').click();
            return;
        }
        const link = event.target.closest('a[href]');
        if (!link || !isPlainClick(event) || link.target || link.hasAttribute('download') || !modal()) return;
        const url = editUrl(link.href, window.location.href);
        if (!url) return;
        event.preventDefault();
        openEdit(url, true);
    }, true);

    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || !window.history.state?.sgiEditModal || modal()?.hidden) return;
        const suggestions = event.target.closest?.('.sgi-name-field')?.querySelector('[data-name-options]');
        if (suggestions && !suggestions.hidden) return;
        window.history.back();
    }, true);

    window.addEventListener('popstate', () => {
        requestNumber++;
        const url = editUrl(window.location.href, window.location.href);
        if (window.history.state?.sgiEditModal && url) openEdit(url, false);
        else if (modal() && !modal().hidden) modal().querySelector('[data-user-create-close]').click();
    });

    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        const restoredUrl=window.location.href;
        const search=document.querySelector('[data-panel-live-search-input]');
        const searchValue=search?.value;
        window.fetch(restoredUrl, {credentials:'same-origin', cache:'no-store'})
            .then(async response => {
                if (window.location.href !== restoredUrl || search?.value !== searchValue) return;
                if (response.redirected && new URL(response.url).pathname === '/login') {
                    window.location.assign(response.url);
                } else if (response.ok && (!modal() || modal().hidden)) {
                    const form=document.querySelector('[data-panel-live-search="true"]');
                    const selector=form?.dataset.panelLiveSearchTarget;
                    const current=selector && document.querySelector(selector);
                    if (!current) return;
                    const page=new window.DOMParser().parseFromString(await response.text(), 'text/html');
                    if (window.location.href !== restoredUrl || search?.value !== searchValue || (modal() && !modal().hidden)) return;
                    const fresh=page.querySelector(selector);
                    if (fresh) {
                        current.replaceWith(fresh);
                        document.dispatchEvent(new window.Event('panel:users-updated'));
                    }
                }
            })
            .catch(error => window.console.warn('No se pudo verificar la sesión al volver a SGI.', error));
    });
}

module.exports = { editUrl, installSgiNavigation };
