// Optional Windows browser smoke test. Only the synthetic preview on port 8083.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawn} = require('node:child_process');

async function main() {
    const reviewDemo = process.argv.includes('--review-local-demo');
    const demoPassword = process.env.DEMO_SETUP_PASSWORD;
    assert(!reviewDemo || demoPassword, 'DEMO_SETUP_PASSWORD is required for the historical demo.');
    const dualPreview = process.argv.includes('--dual-module-preview');
    const origin = reviewDemo ? 'http://localhost:8082' : 'http://127.0.0.1:8083';
    const executable = ['C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
        'C:/Program Files/Google/Chrome/Application/chrome.exe'].find(fs.existsSync);
    assert(executable, 'A Chromium browser is required; do not install automatically.');
    const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'sgi-browser-'));
    const browser = spawn(executable, ['--headless=new','--disable-gpu','--no-first-run',
        '--remote-debugging-port=0',`--user-data-dir=${directory}`, 'about:blank'], {stdio:'ignore'});
    let socket;
    const pause = () => new Promise(resolve => setTimeout(resolve, 100));
    async function waitFor(fn, description) {
        const until = Date.now()+20000;
        while (Date.now()<until) { if (await fn()) return; await pause(); }
        throw new Error('Timeout: '+description);
    }
    try {
        const portFile=path.join(directory,'DevToolsActivePort');
        await waitFor(()=>fs.existsSync(portFile), 'browser debugging port');
        const port=fs.readFileSync(portFile,'utf8').split('\n')[0];
        const tab=await (await fetch(`http://127.0.0.1:${port}/json/new?about:blank`,{method:'PUT'})).json();
        socket=new WebSocket(tab.webSocketDebuggerUrl);
        await new Promise((resolve,reject)=>{socket.onopen=resolve;socket.onerror=reject;});
        let sequence=0, navigations=0; const pending=new Map(); const errors=[];
        socket.onmessage=({data})=>{
            const message=JSON.parse(data);
            if (message.method==='Page.frameNavigated' && !message.params.frame.parentId) navigations++;
            if (message.method==='Runtime.exceptionThrown') errors.push(message.params.exceptionDetails.text);
            const task=pending.get(message.id);
            if (task) {pending.delete(message.id);message.error?task.reject(new Error(JSON.stringify(message.error))):task.resolve(message.result);}
        };
        function send(method, params={}) {
            return new Promise((resolve,reject)=>{const id=++sequence;pending.set(id,{resolve,reject});socket.send(JSON.stringify({id,method,params}));});
        }
        async function evaluate(expression) {
            const result=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});
            if (result.exceptionDetails) throw new Error(JSON.stringify(result.exceptionDetails));
            return result.result.value;
        }
        async function fill(selector, fields) {
            await evaluate(`(()=>{const form=document.querySelector(${JSON.stringify(selector)});for(const [key,value] of Object.entries(${JSON.stringify(fields)})){form.elements.namedItem(key).value=value;}return form.checkValidity();})()`)
                .then(valid=>assert(valid,'HTML form validation'));
            await evaluate(`document.querySelector(${JSON.stringify(selector)}).requestSubmit()`);
        }
        await send('Page.enable'); await send('Runtime.enable');
        await send('Emulation.setDeviceMetricsOverride',{width:1366,height:900,deviceScaleFactor:1,mobile:false});
        await send('Page.navigate',{url:origin+'/login'});
        await waitFor(()=>evaluate(`!!document.querySelector('input[name="correo"]')`),'login');
        await fill('form', reviewDemo ? {correo:'admin.demo@example.test',password:demoPassword} : {correo:'demo@example.test',password:'synthetic-preview-only'});
        if (reviewDemo || dualPreview) {
            await waitFor(()=>evaluate(`location.pathname==='/panel/reportes' && !!document.querySelector('main')`),'TI landing');
            const ti = await send('Page.captureScreenshot',{format:'png'});
            fs.writeFileSync(path.join(directory,'ti.png'),Buffer.from(ti.data,'base64'));
            assert(await evaluate(`!!document.querySelector('.app-module-switch') && document.querySelector('.app-module-link--active strong').textContent==='Módulo TI'`),'TI module switch');
            await send('Page.navigate',{url:origin+'/sgi'});
        }
        await waitFor(()=>evaluate(`!!document.querySelector('#sgi-content')`),'SGI-only login landing');
        assert(await evaluate(`document.querySelector('.app-module-link--active strong').textContent==='Módulo SGI'`),'SGI module switch');
        assert(await evaluate(`!!document.querySelector('.app-sidebar-nav a[href$="#plans"]')`),'SGI planning navigation');
        const beforeMutations=navigations;
        if (!reviewDemo) {
        await fill('form[action$="/elements"]',{name:'Botiquines sintéticos',mode:'quantity',quantity:'2',reason:'Smoke test'});
        await waitFor(()=>evaluate(`document.body.innerText.includes('Elemento guardado.')`),'save element');
        const elementId=await evaluate(`Array.from(document.querySelector('select[name="element_id"]').options).at(-1).value`);
        await fill('form[action$="/plans"]',{element_id:elementId,intervention:'Inspección sintética',responsible:'Persona sintética',quantity:'2',anchor:'2026-01-01',frequency:'twice_monthly',reason:'Smoke test'});
        await waitFor(()=>evaluate(`document.body.innerText.includes('Plan guardado.')`),'save plan');
        await fill('form[action$="/proposals"]',{year:'2026'});
        await waitFor(()=>evaluate(`document.body.innerText.includes('24 ocurrencias')`),'review proposal');
        await fill('form[action$="/confirm"]',{reason:'Confirmación sintética revisada'});
        await waitFor(()=>evaluate(`document.body.innerText.includes('Se confirmaron 24 actividades.')`),'confirm proposal');
        assert.equal(navigations,beforeMutations,'Mutations preserve the document instead of reloading it');
        assert(await evaluate(`document.body.innerText.includes('Botiquines sintéticos')`));
        } else {
            assert(await evaluate(`document.body.innerText.includes('35 actividades') && document.body.innerText.includes('Botiquines DEMO')`));
            assert(await evaluate(`!!Array.from(document.querySelectorAll('.app-module-copy strong')).find(a=>a.textContent==='Módulo TI')`));
        }
        const desktop=await send('Page.captureScreenshot',{format:'png'});
        assert(await evaluate(`!!document.querySelector('[data-app-sidebar]') && !!document.querySelector('[data-app-sidebar-toggle]')`), 'Shared TI/SGI shell');
        fs.writeFileSync(path.join(directory,'desktop.png'),Buffer.from(desktop.data,'base64'));
        await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});
        await evaluate('window.scrollTo(0,0)');
        assert(await evaluate('document.documentElement.scrollWidth <= window.innerWidth'), 'No mobile page overflow');
        const mobile=await send('Page.captureScreenshot',{format:'png'});
        fs.writeFileSync(path.join(directory,'mobile.png'),Buffer.from(mobile.data,'base64'));
        await evaluate(`document.querySelector('[data-app-sidebar-toggle]').click()`);
        await waitFor(()=>evaluate(`document.body.classList.contains('app-sidebar-mobile-open')`),'mobile menu opens');
        await waitFor(()=>evaluate(`document.querySelector('[data-app-sidebar]').getBoundingClientRect().left>=-1`),'mobile menu transition finishes');
        const menu=await send('Page.captureScreenshot',{format:'png'});
        fs.writeFileSync(path.join(directory,'mobile-menu.png'),Buffer.from(menu.data,'base64'));
        await evaluate(`document.querySelector('[data-app-sidebar-close]').click()`);
        await waitFor(()=>evaluate(`!document.body.classList.contains('app-sidebar-mobile-open')`),'mobile menu closes');
        assert.deepEqual(errors,[], 'No uncaught browser exceptions');
        console.log(JSON.stringify({result:'passed',mode:reviewDemo?'local-demo-read-only':'synthetic-preview',screenshots:directory,
            checks:reviewDemo?['login','TI landing','SGI navigation','demo activities','mobile overflow','browser exceptions']:['login','element','plan','proposal','confirmation','mobile overflow','browser exceptions']}));
        await send('Browser.close');
    } finally {if(socket) socket.close(); if(!browser.killed) browser.kill();}
}
main().catch(error=>{console.error(error);process.exitCode=1;});
