const { test } = require('node:test');
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');

function setup(fetch) {
    const listeners = {};
    const notice = { setAttribute() {} };
    const button = { disabled: false };
    let replaced = false;
    let reset = false;
    const list = { querySelectorAll: () => [], replaceWith: () => { replaced = true; } };
    const modal = { hidden: false, setAttribute() {} };
    class Form {
        action = 'http://localhost/panel/usuarios/crear';
        querySelectorAll() { return [button]; }
        closest() { return modal; }
        reset() { reset = true; }
    }
    const document = {
        addEventListener: (name, fn) => { listeners[name] = fn; },
        dispatchEvent() {},
        querySelector: selector => selector === '[data-users-async]'
            ? { dataset: { usersAsync: '["/panel/usuarios/crear"]' } }
            : selector === '#usuarios-listado' ? list : notice,
        body: { classList: { remove() {} } },
    };
    vm.runInNewContext(fs.readFileSync('resources/js/usuarios-async.js', 'utf8'), {
        document, HTMLFormElement: Form, FormData: class {}, URL, Event: class {}, fetch,
        DOMParser: class { parseFromString() { return { querySelector: selector =>
            selector === '#usuarios-listado' ? list : selector.includes(':not') ? { textContent: 'Guardado' } : null }; } },
        window: { location: { href: 'http://localhost/panel/usuarios' }, scrollX: 0, scrollY: 500,
            history: { replaceState() {} }, requestAnimationFrame: fn => fn(), scrollTo() {} },
    });
    listeners.DOMContentLoaded();
    return { submit: () => listeners.submit({ target: new Form(), preventDefault() {}, stopImmediatePropagation() {} }),
        button, notice, modal, replaced: () => replaced, reset: () => reset };
}

test('success updates list and closes modal without navigation', async () => {
    const app = setup(async () => ({ ok: true, text: async () => '<html>' }));
    await app.submit();
    assert.equal(app.replaced(), true);
    assert.equal(app.modal.hidden, true);
    assert.equal(app.reset(), true);
    assert.equal(app.button.disabled, false);
});

test('validation errors preserve input and list', async () => {
    const app = setup(async () => ({ status: 422, json: async () => ({ errors: { nombre: ['Nombre requerido'] } }) }));
    await app.submit();
    assert.equal(app.notice.textContent, 'Nombre requerido');
    assert.equal(app.reset(), false);
    assert.equal(app.replaced(), false);
    assert.equal(app.button.disabled, false);
});

test('network failure does not retry or discard input', async () => {
    let calls = 0;
    const app = setup(async () => { calls++; throw new Error('offline'); });
    await app.submit();
    assert.equal(calls, 1);
    assert.equal(app.reset(), false);
    assert.match(app.notice.textContent, /no se puede confirmar/);
});

test('duplicate submissions are ignored while saving', async () => {
    let release;
    let calls = 0;
    const app = setup(() => { calls++; return new Promise(resolve => { release = resolve; }); });
    const first = app.submit();
    await app.submit();
    assert.equal(calls, 1);
    release({ ok: false, status: 403 });
    await first;
    assert.equal(app.reset(), false);
    assert.equal(app.button.disabled, false);
});
