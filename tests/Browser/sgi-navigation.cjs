// Browser regression for the isolated synthetic server on 127.0.0.1:18083 only.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawn} = require('node:child_process');

async function main() {
    const origin='http://127.0.0.1:18083';
    const executable=['C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
        'C:/Program Files/Google/Chrome/Application/chrome.exe'].find(fs.existsSync);
    assert(executable,'Se requiere un navegador Chromium instalado.');
    const directory=fs.mkdtempSync(path.join(os.tmpdir(),'sgi-navigation-test-'));
    const browser=spawn(executable,['--headless=new','--disable-gpu','--no-first-run',
        '--remote-debugging-port=0',`--user-data-dir=${directory}`,'about:blank'],{stdio:'ignore',windowsHide:true});
    let socket;
    const pause=()=>new Promise(resolve=>setTimeout(resolve,100));
    async function waitFor(fn, description) {
        const deadline=Date.now()+20000;
        while(Date.now()<deadline) {if(await fn()) return;await pause();}
        throw new Error('Timeout: '+description);
    }
    try {
        const portFile=path.join(directory,'DevToolsActivePort');
        await waitFor(()=>fs.existsSync(portFile),'browser');
        const port=fs.readFileSync(portFile,'utf8').split('\n')[0];
        const tab=await (await fetch(`http://127.0.0.1:${port}/json/new?about:blank`,{method:'PUT'})).json();
        socket=new WebSocket(tab.webSocketDebuggerUrl);
        await new Promise((resolve,reject)=>{socket.onopen=resolve;socket.onerror=reject;});
        let sequence=0, navigations=0;const pending=new Map(), errors=[];
        socket.onmessage=({data})=>{const message=JSON.parse(data);
            if(message.method==='Page.frameNavigated' && !message.params.frame.parentId)navigations++;
            if(message.method==='Runtime.exceptionThrown')errors.push(message.params.exceptionDetails.text);
            const task=pending.get(message.id);if(task){pending.delete(message.id);message.error?task.reject(new Error(JSON.stringify(message.error))):task.resolve(message.result);}
        };
        const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++sequence;pending.set(id,{resolve,reject});socket.send(JSON.stringify({id,method,params}));});
        async function evaluate(expression) {const result=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(result.exceptionDetails)throw new Error(JSON.stringify(result.exceptionDetails));return result.result.value;}
        await send('Page.enable');await send('Runtime.enable');
        await send('Page.navigate',{url:origin+'/login'});
        await waitFor(()=>evaluate('!!document.querySelector("input[name=correo]")'),'login');
        await evaluate(`(()=>{const f=document.querySelector('form');f.elements.correo.value='navigation@example.test';f.elements.password.value='synthetic-navigation-only';f.requestSubmit();})()`);
        await waitFor(()=>evaluate(`location.pathname==='/panel/reportes'`),'synthetic login');
        await send('Page.navigate',{url:origin+'/sgi?q=Bomsai'});
        await waitFor(()=>evaluate(`document.body.textContent.includes('Bomsai') && !!document.querySelector('a[href*="element_edit="]')`),'synthetic inventory');
        const before=navigations;
        await evaluate(`document.querySelector('a[href*="element_edit="]').click()`);
        await waitFor(()=>evaluate(`!!history.state?.sgiEditModal && !document.querySelector('[data-user-create-modal]').hidden`),'edit modal');
        assert.equal(navigations,before,'Abrir la edición no debe navegar ni recargar.');
        await evaluate('history.back()');
        await waitFor(()=>evaluate(`!location.search.includes('element_edit=') && document.querySelector('[data-user-create-modal]').hidden`),'back closes modal');
        assert.equal(navigations,before,'Retroceder desde el modal no debe recargar.');
        await evaluate('history.forward()');
        await waitFor(()=>evaluate(`!!history.state?.sgiEditModal && !document.querySelector('[data-user-create-modal]').hidden`),'forward restores modal');
        assert.equal(navigations,before,'Avanzar al modal no debe recargar.');
        await evaluate(`(()=>{const f=document.querySelector('[data-user-create-modal] form');f.elements.name.value='Dato sintético conservado';f.elements.version.value='no-valido';f.requestSubmit();})()`);
        await waitFor(()=>evaluate(`!!document.querySelector('[data-user-create-modal] [data-sgi-errors]')`),'validation error');
        assert(await evaluate(`!document.querySelector('[data-user-create-modal]').hidden && document.querySelector('[data-user-create-modal] [name=name]').value==='Dato sintético conservado'`),'El error debe conservar el formulario.');
        await evaluate(`document.querySelector('[data-user-create-modal] button[data-user-create-close]').click()`);
        await waitFor(()=>evaluate(`!location.search.includes('element_edit=') && document.querySelector('[data-user-create-modal]').hidden`),'close returns to list');
        assert.equal(navigations,before,'Cerrar el modal no debe recargar.');
        await evaluate(`(()=>{const input=document.querySelector('[data-panel-live-search-input]');input.value='Bomsai';input.dispatchEvent(new Event('input',{bubbles:true}));})()`);
        await waitFor(()=>evaluate(`location.search.toLowerCase().includes('bomsai') && !!document.querySelector('a[href*="element_edit="]')`),'live search');
        assert.equal(navigations,before,'La búsqueda no debe recargar.');
        await evaluate(`(()=>{const original=window.fetch;let delayed=true;window.fetch=(input,options)=>{const url=new URL(input,location.href),result=original(input,options);if(delayed && url.pathname==='/sgi' && url.searchParams.has('q') && !url.searchParams.has('element_edit')){delayed=false;return result.then(response=>new Promise(resolve=>setTimeout(()=>resolve(response),1000)));}return result;};const input=document.querySelector('[data-panel-live-search-input]');input.dispatchEvent(new Event('input',{bubbles:true}));})()`);
        await waitFor(()=>evaluate(`!document.querySelector('[data-panel-live-search-loading]').hidden`),'pending search');
        await evaluate(`document.querySelector('a[href*="element_edit="]').click()`);
        await waitFor(()=>evaluate(`!!history.state?.sgiEditModal && !document.querySelector('[data-user-create-modal]').hidden`),'edit again');
        await new Promise(resolve=>setTimeout(resolve,1200));
        assert(await evaluate(`!!history.state?.sgiEditModal && location.search.includes('element_edit=')`),'La búsqueda pendiente debe conservar la edición abierta.');
        await evaluate(`(()=>{const f=document.querySelector('[data-user-create-modal] form');f.elements.name.value='Equipo Bomsai actualizado';f.requestSubmit();})()`);
        await waitFor(()=>evaluate(`!location.search.includes('element_edit=') && document.querySelector('[data-user-create-modal]').hidden && document.querySelector('#elements').textContent.includes('Equipo Bomsai actualizado')`),'save and return');
        assert.equal(navigations,before,'Guardar no debe recargar.');
        await send('Page.navigate',{url:origin+'/sgi/proximos'});
        await waitFor(()=>evaluate(`location.pathname==='/sgi/proximos'`),'previous page');
        await send('Page.navigate',{url:origin+'/sgi?q=Bomsai#element-form'});
        await waitFor(()=>evaluate(`location.pathname==='/sgi' && location.hash==='#element-form'`),'direct schedule URL');
        const beforeBack=navigations;
        await evaluate('history.back()');
        await waitFor(()=>evaluate(`location.pathname==='/sgi/proximos'`),'back from direct URL');
        await new Promise(resolve=>setTimeout(resolve,800));
        assert(navigations<=beforeBack+1,'Retroceder no debe provocar una recarga adicional.');
        const beforeForward=navigations;
        await evaluate('history.forward()');
        await waitFor(()=>evaluate(`location.pathname==='/sgi' && location.search.toLowerCase().includes('bomsai')`),'forward restores list');
        await new Promise(resolve=>setTimeout(resolve,800));
        assert(navigations<=beforeForward+1,'Restaurar la página no debe provocar una recarga adicional.');
        await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});
        await send('Page.navigate',{url:origin+'/sgi?q=Bomsai'});
        await waitFor(()=>evaluate(`!!document.querySelector('a[href*="element_edit="]')`),'mobile inventory');
        await evaluate(`document.querySelector('a[href*="element_edit="]').click()`);
        await waitFor(()=>evaluate(`!!history.state?.sgiEditModal && !document.querySelector('[data-user-create-modal]').hidden`),'mobile edit');
        assert(await evaluate(`document.querySelector('[data-user-create-modal] [role=dialog]').getBoundingClientRect().width <= innerWidth`),'El modal debe caber en móvil.');
        await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
        await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
        await waitFor(()=>evaluate(`!location.search.includes('element_edit=') && document.querySelector('[data-user-create-modal]').hidden`),'escape closes mobile modal');
        await send('Page.navigate',{url:origin+'/sgi?q=prueba%20masiva'});
        await waitFor(()=>evaluate(`!!document.querySelector('[data-sgi-bulk-open]')`),'bulk plan action');
        await evaluate(`document.querySelector('[data-sgi-bulk-open]').closest('[data-panel-action-menu]').querySelector('[data-panel-action-menu-trigger]').click()`);
        assert(await evaluate(`!document.querySelector('[data-sgi-bulk-open]').closest('[data-panel-action-menu-panel]').hidden`),'El menu debe mostrar las acciones.');
        await evaluate(`document.querySelector('[data-sgi-bulk-open]').click()`);
        assert(await evaluate(`!document.querySelector('[data-bulk-modal]').hidden && document.querySelector('[data-bulk-modal] [role=dialog]').getBoundingClientRect().width <= innerWidth`),'La asignacion debe caber en movil.');
        assert(await evaluate(`(()=>{const m=document.querySelector('[data-bulk-modal]'),all=m.querySelector('[data-bulk-all]'),unit=m.querySelector('[name="element_ids[]"]'),label=all.nextElementSibling,count=m.querySelector('[data-bulk-count]');const a=all.getBoundingClientRect(),u=unit.getBoundingClientRect(),l=label.getBoundingClientRect(),c=count.getBoundingClientRect();return all.checked && !all.indeterminate && Math.abs(a.width-u.width)<1 && Math.abs(a.height-u.height)<1 && l.left>=a.right && Math.abs((l.top+l.height/2)-(a.top+a.height/2))<2 && c.left>=l.right})()`),'La cabecera debe alinear casillas y contador.');
        await evaluate(`document.querySelector('[data-bulk-all]').click()`);
        assert(await evaluate(`!document.querySelector('[data-bulk-all]').checked && !document.querySelector('[data-bulk-all]').indeterminate && document.querySelector('[data-bulk-next]').disabled && document.querySelector('[data-bulk-count]').textContent.includes('0 de 3')`),'Continuar requiere equipos.');
        await evaluate(`document.querySelector('[data-bulk-all]').click();document.querySelectorAll('[name="element_ids[]"]')[2].click()`);
        assert(await evaluate(`document.querySelector('[data-bulk-all]').indeterminate && document.querySelector('[data-bulk-count]').textContent.includes('2 de 3')`),'La seleccion parcial debe indicarse en la cabecera.');
        await evaluate(`document.querySelector('[data-bulk-next]').click()`);
        assert(await evaluate(`!document.querySelector('[data-bulk-step="2"]').hidden && document.querySelector('[data-bulk-submit]').textContent.includes('2')`),'El resumen debe reflejar la seleccion.');
        assert(await evaluate(`(()=>{const m=document.querySelector('[data-bulk-modal]'),p=m.querySelector('[role=dialog]').getBoundingClientRect(),h=m.querySelector('.sgi-bulk-header').getBoundingClientRect(),f=m.querySelector('.sgi-bulk-footer').getBoundingClientRect();return p.width<=innerWidth && h.top>=0 && f.bottom<=innerHeight})()`),'Cabecera y botones deben permanecer visibles en movil.');
        assert(await evaluate(`(()=>{const i=document.querySelector('[data-bulk-common] input');i.value='2030-01-01';return !i.max && i.validity.valid})()`),'La fecha comun debe permitir fechas futuras.');
        await evaluate(`(()=>{const m=document.querySelector('[data-bulk-modal]'),f=m.querySelector('form');f.elements.intervention.value='Inspecci\u00f3n';f.elements.initial_reference_type.value='purchase';f.elements.frequency.value='monthly';m.querySelector('[name="date_mode"][value="individual"]').click();const dates=m.querySelectorAll('[data-bulk-date]');dates[0].value='2030-01-01';dates[1].value='2030-02-01';m.querySelector('[data-bulk-back]').click();m.querySelector('[data-bulk-next]').click();})()`);
        assert(await evaluate(`document.querySelector('[data-bulk-date]').value==='2030-01-01' && !document.querySelector('[data-bulk-date]').max && document.querySelector('[data-bulk-date]').validity.valid && document.querySelector('[name="intervention"]').value==='Inspecci\u00f3n'`),'Volver debe conservar los datos y admitir fechas futuras.');
        await evaluate(`document.querySelector('[data-bulk-form]').requestSubmit()`);
        await waitFor(()=>evaluate(`document.querySelector('[data-bulk-modal]').hidden && document.querySelector('#elements').textContent.includes('Mensual')`),'bulk plans saved');
        assert.deepEqual(errors,[],'No debe haber excepciones de JavaScript.');
        console.log('OK: edición, atrás, adelante, cierre, guardado, validación y búsqueda sin recargas.');
    } finally {
        if(socket)socket.close();
        browser.kill();
    }
}
main().catch(error=>{console.error(error);process.exitCode=1;});
