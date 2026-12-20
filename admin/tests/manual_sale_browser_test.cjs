// Synthetic browser fixtures only; no store requests are made.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawn, spawnSync} = require('node:child_process');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..');
const temporary = fs.mkdtempSync(path.join(os.tmpdir(), 'manual-sale-ui-'));
const source = fs.readFileSync(path.join(root, 'sale-create.php'), 'utf8');
const fixture = path.join(temporary, 'page.php');
fs.writeFileSync(fixture, '<?php $operation="fixture"; function sale_admin_csrf_token(){return "csrf";} ?>' + source.slice(source.indexOf('<!DOCTYPE html>')));
const rendered = spawnSync('php', [fixture], {encoding:'utf8'});
assert.equal(rendered.status, 0, rendered.stderr);
const page = path.join(temporary, 'page.html');
fs.writeFileSync(page, rendered.stdout.replace('src="js/', 'src="file://' + root + '/js/').replace('href="css/', 'href="file://' + root + '/css/'));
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
            const response = await send('Runtime.evaluate', {expression, returnByValue: true, awaitPromise: true});
            if (response.exceptionDetails) throw new Error(JSON.stringify(response.exceptionDetails));
            return response.result.value;
        };
        await send('Page.enable'); await send('Runtime.enable');
        await send('Emulation.setFocusEmulationEnabled', {enabled: true});
        await send('Page.addScriptToEvaluateOnNewDocument', {source: `
            window.calls=[]; window.fail=false; window.searchMode='normal';
            window.fetch=async (url, options)=>{
                if(options && options.method==='POST'){
                    window.calls.push(options.body.get('sale'));
                    return {ok:false,json:async()=>({success:false,retry:true,message:'Connection lost'})};
                }
                if(window.searchMode==='error') throw new Error('Search unavailable');
                return {ok:true,json:async()=>({success:true,data:{currency:'USD',products:window.searchMode==='empty'?[]:[{id:12,name:'Test stone',sku:'SKU12',price:'100.00',available:5,role_prices:{homeowner:{label:'Homeowner',price:110},builder:{label:'Builder',price:80}}}]}})};
            };`});
        for (const width of [320,768,1024,1440]) {
            await send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<768});
            await send('Page.navigate',{url:'file://'+page}); await sleep(200);
            await evaluate(`productSearch.value='stone';productSearch.dispatchEvent(new Event('input'));`); await sleep(350);
            await evaluate(`document.querySelector('.product-result').click()`);
            assert.equal(await evaluate(`saleSubtotal.textContent`),'USD 110.00');
            await evaluate(`document.querySelector('.product-result').click()`);
            assert.equal(await evaluate(`saleItems.rows.length`),1);
            assert.equal(await evaluate(`saleSubtotal.textContent`),'USD 220.00');
            await evaluate(`const tier=saleItems.querySelector('select');tier.value='builder';tier.dispatchEvent(new Event('change'));`);
            assert.equal(await evaluate(`saleSubtotal.textContent`),'USD 160.00');
            await evaluate(`const price=saleItems.querySelector('input');price.value='12.50';price.dispatchEvent(new Event('input'));`);
            assert.equal(await evaluate(`saleSubtotal.textContent`),'USD 25.00');
            assert.equal(await evaluate(`saleItems.querySelector('select').value`),'custom');
            assert.equal(await evaluate(`document.documentElement.scrollWidth>innerWidth`),false);
            await evaluate(`const qty=saleItems.querySelectorAll('input')[1];qty.value='6';qty.dispatchEvent(new Event('input'));`);
            assert.equal(await evaluate(`createSale.disabled`),true);
            assert.equal(await evaluate(`saleItems.rows[0].cells[4].textContent`),'inventory not available to do this sale');
            assert.equal(await evaluate(`saleItems.querySelectorAll('input')[1].validationMessage`),'inventory not available to do this sale');
            await evaluate(`const quantity=saleItems.querySelectorAll('input')[1];quantity.value='5';quantity.dispatchEvent(new Event('input'));`);
            assert.equal(await evaluate(`createSale.disabled`),false);
            assert.equal(await evaluate(`saleItems.rows[0].cells[4].textContent`),'USD 62.50');
            await evaluate(`document.querySelector('.product-result').click()`);
            assert.equal(await evaluate(`saleItems.rows[0].cells[4].textContent`),'inventory not available to do this sale');
            await evaluate(`saleItems.querySelector('button').click()`);
            assert.equal(await evaluate(`saleItems.rows.length`),0);
            await evaluate(`document.querySelector('.product-result').click();window.searchMode='empty';productSearch.dispatchEvent(new Event('input'));`); await sleep(350);
            assert.equal(await evaluate(`searchStatus.textContent`),'No matching products found.');
            await evaluate(`window.searchMode='error';productSearch.dispatchEvent(new Event('input'));`); await sleep(350);
            assert.match(await evaluate(`searchStatus.textContent`),/Search failed/);
            await evaluate(`document.querySelectorAll('[data-billing]').forEach(input=>input.value=input.dataset.billing==='email'?'test@example.invalid':input.dataset.billing==='country'?'US':'Test');saleRep.value='Test rep';manualSale.requestSubmit();`);
            await sleep(100);
            assert.equal(await evaluate(`saleFields.disabled`),true);
            await evaluate(`createSale.click()`); await sleep(100);
            assert.equal(await evaluate(`calls.length`),2);
            assert.equal(await evaluate(`calls[0]===calls[1]`),true);
            assert.equal(await evaluate(`JSON.parse(calls[0]).paid`),false);
            console.log('Manual sale cart, pricing, retry and layout passed at '+width+'px.');
        }
        assert.deepEqual(errors, []);
    } finally {
        if (socket) socket.close();
        chrome.kill('SIGTERM');
        await new Promise(resolve => chrome.exitCode !== null || chrome.signalCode !== null ? resolve() : chrome.once('exit', resolve));
        await sleep(500);
        await fs.promises.rm(temporary, {recursive: true, force: true, maxRetries: 10, retryDelay: 200});
    }
})().catch(error => {console.error(error); process.exitCode = 1;});
