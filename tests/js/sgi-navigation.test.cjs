const { test } = require('node:test');
const assert = require('node:assert/strict');
const { editUrl, installSgiNavigation } = require('../../resources/js/sgi-navigation');

test('only same-origin SGI edit links are intercepted', () => {
    const base = 'http://localhost:8082/sgi?q=bomsai';
    assert.equal(editUrl('/sgi?q=bomsai&plan_edit=12#element-form', base).searchParams.get('plan_edit'), '12');
    assert.equal(editUrl('/sgi?q=bomsai', base), null);
    assert.equal(editUrl('https://example.test/sgi?plan_edit=12', base), null);
    assert.equal(editUrl('/sgi/spaces?plan_edit=12', base), null);
});

function fixture() {
    const listeners = {}, windowListeners = {}, transitions = [];
    let currentModal = {hidden:true, contains:() => true};
    const nextModal = {hidden:false, contains:() => true};
    const close = {click() { currentModal.hidden=true; }};
    nextModal.querySelector = () => close;
    currentModal.querySelector = () => close;
    currentModal.replaceWith = replacement => {currentModal = replacement;};
    const document = {
        addEventListener(type, callback) {listeners[type]=callback;},
        querySelector(selector) {
            if (selector === '[data-user-create-modal]') return currentModal;
            if (selector === '[data-panel-live-search="true"]') return {dataset:{panelLiveSearchTarget:'#elements'}};
            if (selector === '#elements') return {replaceWith:()=>transitions.push('refresh')};
            return null;
        },
        dispatchEvent(event) {transitions.push(event.type);},
    };
    const window = {
        location:{href:'http://localhost:8082/sgi?q=bomsai', pathname:'/sgi', assign(url){transitions.push(url);}},
        history:{state:null,pushState(state,unused,url){this.state=state;window.location.href=url;transitions.push('push');},back(){transitions.push('back');}},
        fetch:async () => ({ok:true,redirected:false,text:async()=>'<html></html>'}),
        DOMParser:class {parseFromString(){return {querySelector:selector=>selector==='#elements' ? {} : nextModal};}},
        Event:class {constructor(type){this.type=type;}},
        console,
        addEventListener(type,callback){windowListeners[type]=callback;},
    };
    installSgiNavigation(window, document);
    return {window,document,listeners,windowListeners,transitions,getModal:()=>currentModal,close};
}

test('edit opens without navigation and browser back closes the modal', async () => {
    const f=fixture();
    const link={href:'http://localhost:8082/sgi?q=bomsai&element_edit=12#element-form',target:'',hasAttribute:()=>false};
    const target={closest:selector=>selector==='a[href]' ? link : null};
    let prevented=false;
    f.listeners.click({target,button:0,preventDefault(){prevented=true;}});
    await new Promise(resolve=>setImmediate(resolve));
    assert.equal(prevented,true);
    assert.equal(f.window.history.state.sgiEditModal,true);
    assert.equal(f.getModal().hidden,false);
    assert.deepEqual(f.transitions,['push','panel:users-updated']);
    f.window.history.state=null;
    f.window.location.href='http://localhost:8082/sgi?q=bomsai';
    f.windowListeners.popstate();
    assert.equal(f.getModal().hidden,true);
});

test('closing a history-backed modal goes back and restored pages refresh without reloading', async () => {
    const f=fixture();
    f.window.history.state={sgiEditModal:true};
    f.listeners.click({target:{closest:selector=>selector==='[data-user-create-close]' ? f.close : null},button:0});
    assert.deepEqual(f.transitions,['back']);
    f.window.history.state=null;
    f.windowListeners.pageshow({persisted:true});
    await new Promise(resolve=>setImmediate(resolve));
    assert.deepEqual(f.transitions,['back','refresh','panel:users-updated']);
});
