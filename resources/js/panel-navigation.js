const storageKey = 'panel-navigation-pending';

function contextUrl(value, base) {
    const url = new URL(value, base);
    if (url.origin !== new URL(base).origin) return null;
    url.searchParams.delete('editar_usuario_id');
    url.searchParams.delete('nuevo_usuario');
    return url.pathname + url.search + url.hash;
}

function installNavigation(window, document) {
    if (!document.querySelector('[data-app-sidebar]')) return;
    const current = () => contextUrl(window.location.href, window.location.href);
    const remember = () => {
        try {
            window.sessionStorage.setItem(storageKey, JSON.stringify({
                url: current(), x: window.scrollX, y: window.scrollY, time: Date.now(),
            }));
        } catch (_) { /* Storage can be unavailable in private browsing. */ }
    };
    try {
        const saved = JSON.parse(window.sessionStorage.getItem(storageKey) || 'null');
        window.sessionStorage.removeItem(storageKey);
        if (saved && saved.url === current() && Date.now() - saved.time < 120000
            && Number.isFinite(saved.x) && Number.isFinite(saved.y)) {
            window.requestAnimationFrame(() => window.requestAnimationFrame(() => window.scrollTo(saved.x, saved.y)));
        }
    } catch (_) { /* Navigation must work without storage. */ }

    document.addEventListener('submit', event => {
        const form = event.target;
        if (form.method.toLowerCase() !== 'post') return;
        const action = new URL(form.action, window.location.href);
        if (action.origin !== window.location.origin || !action.pathname.includes('/panel/')) return;
        let field = form.querySelector('input[name="return_url"]');
        if (!field) {
            field = document.createElement('input');
            field.type = 'hidden';
            field.name = 'return_url';
            form.appendChild(field);
        }
        // The backend deliberately accepts only relative internal URLs.
        field.value = current();
        remember();
    }, true);
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const url = new URL(link.href, window.location.href);
        if (url.origin === window.location.origin && url.pathname === window.location.pathname
            && url.searchParams.has('editar_usuario_id')) {
            const destination = new URL(window.location.href);
            destination.searchParams.set('editar_usuario_id', url.searchParams.get('editar_usuario_id'));
            link.href = destination.href;
            remember();
        }
    }, true);
}

module.exports = { contextUrl, installNavigation };
