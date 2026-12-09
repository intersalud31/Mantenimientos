const { test } = require('node:test');
const assert = require('node:assert/strict');
const { contextUrl, installNavigation } = require('../../resources/js/panel-navigation');

test('preserves module, filters, pagination and anchor, removes modal parameters only', () => {
    assert.equal(contextUrl('/panel/usuarios?page=3&q_usuarios=Ana&estado_usuario=1&editar_usuario_id=4#lista', 'http://localhost'),
        '/panel/usuarios?page=3&q_usuarios=Ana&estado_usuario=1#lista');
    assert.equal(contextUrl('https://external.test/panel', 'http://localhost'), null);
});

test('post return URL is relative and retains navigation context', () => {
    const listeners = {};
    const stored = new Map();
    const window = { location: { href: 'http://localhost/panel/programados?programados_pagina=3&q_programados=Ana', origin: 'http://localhost' },
        scrollX: 0, scrollY: 750, sessionStorage: { getItem: k => stored.get(k), removeItem: k => stored.delete(k), setItem: (k,v) => stored.set(k,v) } };
    const document = { querySelector: () => ({}), addEventListener: (event, fn) => { listeners[event] = fn; } };
    installNavigation(window, document);
    const field = { value: 'http://localhost/panel' };
    listeners.submit({ target: { method: 'post', action: 'http://localhost/panel/programados/hecho', querySelector: () => field } });
    assert.equal(field.value, '/panel/programados?programados_pagina=3&q_programados=Ana');
    assert.equal(JSON.parse([...stored.values()][0]).y, 750);
});

test('scroll restored only for matching context and recent operation', () => {
    let position;
    let removed = false;
    const window = { location: { href: 'http://localhost/panel/proximos', origin: 'http://localhost' },
        sessionStorage: { getItem: () => JSON.stringify({url:'/panel/proximos',x:0,y:900,time:Date.now()}), removeItem: () => { removed = true; } },
        requestAnimationFrame: fn => fn(), scrollTo: (x,y) => { position = [x,y]; } };
    installNavigation(window, { querySelector: () => ({}), addEventListener() {} });
    assert.deepEqual(position, [0,900]);
    assert.equal(removed, true);
});
