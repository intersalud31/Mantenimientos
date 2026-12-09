document.addEventListener('DOMContentLoaded', () => {
    const main = document.querySelector('[data-users-async]');
    if (!main) return;
    const actions = new Set(JSON.parse(main.dataset.usersAsync));
    let busy = false;

    const notify = (message, error = false) => {
        let notice = document.querySelector('[data-users-save-message]');
        if (!notice) {
            notice = document.createElement('div');
            notice.dataset.usersSaveMessage = '';
            notice.style.cssText = 'position:fixed;bottom:20px;right:20px;max-width:90vw;z-index:10000';
            document.body.appendChild(notice);
        }
        notice.className = error ? 'notice error' : 'notice';
        notice.setAttribute('role', error ? 'alert' : 'status');
        notice.textContent = message;
    };

    // Capture before modal handlers disable buttons. Never retry a mutation.
    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !actions.has(new URL(form.action).pathname)) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (busy) return;
        busy = true;
        const data = new FormData(form);
        const buttons = Array.from(form.querySelectorAll('[type="submit"]'));
        const previous = buttons.map(button => button.disabled);
        buttons.forEach(button => { button.disabled = true; });
        const position = { x: window.scrollX, y: window.scrollY };
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: data, credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (response.status === 422) {
                const result = await response.json();
                notify(Object.values(result.errors || {}).flat().join(' ') || 'Revisa los campos.', true);
                return;
            }
            if (!response.ok) {
                notify('No se pudo confirmar el guardado. Conservamos el formulario; verifica el estado antes de repetir. HTTP ' + response.status, true);
                return;
            }
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = doc.querySelector('#usuarios-listado');
            const current = document.querySelector('#usuarios-listado');
            if (!next || !current) {
                notify('La sesion pudo caducar o la respuesta no es valida. Verifica tu acceso antes de repetir.', true);
                return;
            }
            const error = doc.querySelector('main .notice.error');
            if (error) {
                notify(error.textContent.trim(), true);
                return;
            }
            const success = doc.querySelector('main .notice:not(.error)');
            if (!success) {
                notify('No se pudo confirmar el resultado. Verifica el listado antes de repetir.', true);
                return;
            }
            const groups = new Map(Array.from(current.querySelectorAll('[data-users-group-shell]')).map(shell => [
                shell.querySelector('.users-group-title')?.textContent.trim(), shell.dataset.open,
            ]));
            next.querySelectorAll('[data-users-group-shell]').forEach(shell => {
                const state = groups.get(shell.querySelector('.users-group-title')?.textContent.trim());
                if (state) shell.dataset.open = state;
            });
            current.replaceWith(next);
            document.dispatchEvent(new Event('panel:users-updated'));
            const modal = form.closest('.user-modal-shell');
            if (modal) {
                modal.hidden = true;
                modal.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('modal-open');
                form.reset();
            }
            const url = new URL(window.location.href);
            url.searchParams.delete('editar_usuario_id');
            url.searchParams.delete('nuevo_usuario');
            window.history.replaceState({}, '', url);
            notify(success.textContent.trim());
            window.requestAnimationFrame(() => window.scrollTo(position.x, position.y));
        } catch (error) {
            notify('Conexion interrumpida: no se puede confirmar si se guardo. Conservamos los datos; verifica antes de repetir.', true);
        } finally {
            busy = false;
            buttons.forEach((button, index) => { button.disabled = previous[index]; });
        }
    }, true);
});
