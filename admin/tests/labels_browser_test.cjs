// Actual label editor with a fake transport; no store or Teams requests.
const fs=require('node:fs'),os=require('node:os'),path=require('node:path');
const {spawn,spawnSync}=require('node:child_process');const assert=require('node:assert/strict');
const root=path.resolve(process.env.DARDINI_ADMIN_TEST_ROOT||path.join(__dirname,'..'));
const temporary=fs.mkdtempSync(path.join(os.tmpdir(),'labels-ui-'));
const source=fs.readFileSync(path.join(root,'print-labels.php'),'utf8');
const html=source.slice(source.indexOf('<!doctype html>')).replace('src="js/print-labels.js"','src="file://'+root+'/js/print-labels.js"').replace('href="css/print-labels.css"','href="file://'+root+'/css/print-labels.css"');
fs.writeFileSync(path.join(temporary,'page.php'),"<?php $csrf='fixture'; ?>"+html);
const rendered=spawnSync('php',[path.join(temporary,'page.php')],{encoding:'utf8'});assert.equal(rendered.status,0,rendered.stderr);
fs.writeFileSync(path.join(temporary,'page.html'),rendered.stdout);
const chrome = spawn(process.env.CHROME_BIN || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', [
    '--headless', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--allow-file-access-from-files',
    '--remote-debugging-port=0', '--user-data-dir=' + temporary + '/profile', 'about:blank'
], {stdio: 'ignore'});
const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
let socket;
(async () => {
    try {
        for (let attempt = 0; !fs.existsSync(temporary + '/profile/DevToolsActivePort'); attempt++) {
            if (attempt > 100 || chrome.exitCode !== null || chrome.signalCode !== null) throw new Error('Chrome did not start.');
            await sleep(100);
        }
        const port = fs.readFileSync(temporary + '/profile/DevToolsActivePort', 'utf8').split('\n')[0];
        const pages = await (await fetch('http://127.0.0.1:' + port + '/json')).json();
        socket = new WebSocket(pages.find(page => page.type === 'page').webSocketDebuggerUrl);
        await new Promise(resolve => socket.addEventListener('open', resolve, {once: true}));
        const pending = new Map(); const errors = []; let nextId = 0;
        socket.addEventListener('message', event => {
            const message = JSON.parse(event.data);
            if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails.text);
            if (pending.has(message.id)) {
                const {resolve, reject} = pending.get(message.id); pending.delete(message.id);
                if (message.error) reject(new Error(JSON.stringify(message.error))); else resolve(message.result);
            }
        });
        const send = (method, params = {}) => new Promise((resolve, reject) => {
            const id = ++nextId; pending.set(id, {resolve, reject}); socket.send(JSON.stringify({id, method, params}));
        });
        const evaluate = async expression => {
            if (expression.startsWith('const ')) expression = '{' + expression + '}';
            const response = await send('Runtime.evaluate', {expression, returnByValue: true, awaitPromise: true});
            if (response.exceptionDetails) throw new Error(JSON.stringify(response.exceptionDetails));
            return response.result.value;
        };
        await send('Page.enable');await send('Runtime.enable');
        await send('Page.addScriptToEvaluateOnNewDocument',{source:`
          window.confirm=()=>true;window.requests=[];let shared=[];
          window.fetch=async(url,options)=>{
            let action=new URL(url,'https://fixture.invalid/').searchParams.get('action');
            let payload={};if(options?.body){action=options.body.get('action');payload=JSON.parse(options.body.get('payload'));window.requests.push({action,payload});}
            let data=[];
            if(action==='products')data={currency:'USD',products:[{id:1,name:'Stone <script>',sku:'ABC-123',price:'125.50'}]};
            if(action==='preview')data={image:'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aBZkAAAAASUVORK5CYII=',zpl:'^XA^CI28^FO10,10^FH_^FD{{name}}^FS^XZ'};
            if(action==='save')shared=[{id:1,name:payload.name,revision:1,design:payload.design}];
            if(action==='delete')shared=[];
            if(['templates','save','delete'].includes(action))data=shared;
            return {ok:true,json:async()=>({success:true,data})};
          };
        `});
        for(const width of [320,768,1024,1440]){
          await send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<768});
          await send('Page.navigate',{url:'file://'+path.join(temporary,'page.html')});await sleep(900);
          assert.equal(await evaluate(`document.getElementById('download').disabled`),false);
          assert.equal(await evaluate(`document.documentElement.scrollWidth>innerWidth`),false);
          await evaluate(`document.getElementById('search').value='Stone';document.getElementById('search').dispatchEvent(new Event('input'))`);await sleep(500);
          await evaluate(`document.querySelector('#results button').click()`);await sleep(650);
          assert.equal(await evaluate(`document.querySelector('[data-value="name"]').value`),'Stone <script>');
          assert.equal(await evaluate(`document.querySelector('[data-value="barcode"]').value`),'ABC-123');
          assert.equal(await evaluate(`document.querySelector('[data-value="price"]').value`),'USD 125.50');
          await evaluate(`document.getElementById('templateName').value='Shared';document.getElementById('save').click()`);await sleep(200);
          assert.equal(await evaluate(`document.querySelectorAll('#templates option').length`),2);
          await evaluate(`document.getElementById('templates').value='1';document.getElementById('load').click()`);await sleep(650);
          await evaluate(`document.getElementById('zplTab').click()`);await sleep(650);
          assert.equal(await evaluate(`document.getElementById('advanced').hidden`),false);
          await evaluate(`document.getElementById('builderTab').click()`);await sleep(650);
          assert.equal(await evaluate(`document.getElementById('builder').hidden`),false);
          await evaluate(`document.getElementById('copies').value='101';document.getElementById('copies').dispatchEvent(new Event('input'))`);
          assert.equal(await evaluate(`document.getElementById('download').disabled`),true);
          assert.equal(await evaluate(`window.requests.some(r=>r.payload.values?.name==='Stone <script>')`),true);
          console.log('Labels search, templates, editor modes, copies and layout passed at '+width+'px.');
        }
        assert.deepEqual(errors,[]);
    } finally {
        if (socket) socket.close();
        chrome.kill('SIGTERM');
        await new Promise(resolve => chrome.exitCode !== null || chrome.signalCode !== null ? resolve() : chrome.once('exit', resolve));
        await sleep(500);
        await fs.promises.rm(temporary, {recursive: true, force: true, maxRetries: 10, retryDelay: 200});
    }
})().catch(error => {console.error(error); process.exitCode = 1;});
