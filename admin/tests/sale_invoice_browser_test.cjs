// Actual invoice templates/scripts with synthetic orders; no application services.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawn, spawnSync} = require('node:child_process');
const assert = require('node:assert/strict');
const root = path.resolve(process.env.DARDINI_ADMIN_TEST_ROOT || path.join(__dirname, '..'));
const temporary = fs.mkdtempSync(path.join(os.tmpdir(), 'invoice-editor-ui-'));
function render(name, setup, prefix = '') {
    const source = fs.readFileSync(path.join(root, name), 'utf8');
    const fixture = path.join(temporary, prefix + name);
    const html = source.slice(source.toLowerCase().indexOf('<!doctype html>')).replace('src="js/sale-invoice.js"', 'src="file://' + root + '/js/sale-invoice.js"');
    fs.writeFileSync(fixture, '<?php require ' + JSON.stringify(path.join(root, 'includes/sale-invoice.php')) + ';' + setup + '?>' + html);
    const result = spawnSync('php', [fixture], {encoding:'utf8'});
    assert.equal(result.status, 0, result.stderr); assert.equal(result.stderr, '');
    const destination = fixture + '.html'; fs.writeFileSync(destination, result.stdout); return 'file://' + destination;
}
const setup = `$order = require ${JSON.stringify(path.join(__dirname,'fixtures/sale-invoice-order.php'))};
$fields=sale_invoice_defaults($order);$model=sale_invoice_model($order,$fields);$orderId=123;$csrf='fixture';$ready=true;$draft=null;$error=$notice='';
$termsTemplates=['builder'=>'Builder saved terms','fabricator'=>'Fabricator <script>alert(1)</script>','homeowner'=>'Homeowner saved terms'];
$preview=sale_invoice_html($order,$fields);`;
const invoice = render('sale-invoice.php',setup);
const confirmation = render('sale-invoice.php',setup+`$pendingOverwrite=['token'=>'fixture','fields'=>$fields,'before'=>['status'=>'processing','total'=>'125.33','discount'=>'10.00','shipping'=>'5.00','tax'=>'8.03','items'=>[]]];`,'confirmation-');

const manager = render('sale-invoice-terms.php',"$csrf='fixture';$error=$notice='';$templates=array_fill_keys(array_keys(SALE_INVOICE_TERMS_TYPES),'Saved terms');");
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
        await send('Page.enable'); await send('Runtime.enable');
        await send('Emulation.setFocusEmulationEnabled', {enabled: true});
        await send('Page.addScriptToEvaluateOnNewDocument',{source:`window.confirmAllowed=true;window.confirmCount=0;window.confirm=()=>{window.confirmCount++;return window.confirmAllowed;};`});
        for (const width of [320,768,1024,1440]) {
            await send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<768});
            await send('Page.navigate',{url:invoice});await sleep(250);
            assert.equal(await evaluate(`document.querySelector('[value="save"]').disabled`),false);
            await evaluate(`document.getElementById('invoice-item-101').focus()`);
            await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
            await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
            assert.equal(await evaluate(`document.activeElement.id`),'invoice-item-102');
            await evaluate(`const amount=document.getElementById('invoice-item-101');amount.value='95.10';amount.dispatchEvent(new Event('input'));`);
            assert.equal(await evaluate(`document.querySelector('[value="save"]').disabled`),true);
            assert.equal(await evaluate(`document.getElementById('invoiceSubtotal').textContent`),'USD 115.30');
            await evaluate(`const tax=document.getElementById('invoice-amount-tax');tax.value='13.03';tax.dispatchEvent(new Event('input'));`);
            assert.equal(await evaluate(`document.querySelector('[value="download"]').disabled`),false);
            assert.equal(await evaluate(`document.getElementById('invoiceForm').dataset.total`),'12533');
            await evaluate(`const target=document.getElementById('invoice-total');target.value='150.33';target.dispatchEvent(new Event('input'));`);
            assert.equal(await evaluate(`document.querySelector('[value="prepare_order"]').disabled`),true);
            await evaluate(`const target=document.getElementById('invoice-total');target.value='125.33';target.dispatchEvent(new Event('input'));`);
            assert.equal(await evaluate(`document.querySelector('[value="prepare_order"]').disabled`),false);

            await evaluate(`document.querySelector('input[name="invoice[terms_template]"][value="builder"]').click()`);
            assert.equal(await evaluate(`document.getElementById('invoice-terms').value`),'Builder saved terms');
            await evaluate(`document.getElementById('invoice-terms').value='My invoice wording';window.confirmAllowed=false;document.querySelector('input[name="invoice[terms_template]"][value="fabricator"]').click()`);
            assert.equal(await evaluate(`document.getElementById('invoice-terms').value`),'My invoice wording');
            assert.equal(await evaluate(`document.querySelector('input[name="invoice[terms_template]"]:checked').value`),'builder');
            await evaluate(`window.confirmAllowed=true;document.querySelector('input[name="invoice[terms_template]"][value="fabricator"]').click()`);
            assert.equal(await evaluate(`document.getElementById('invoice-terms').value`),'Fabricator <script>alert(1)</script>');
            await evaluate(`document.querySelector('input[name="invoice[terms_template]"][value="custom"]').click()`);
            assert.equal(await evaluate(`document.getElementById('invoice-terms').value`),'Fabricator <script>alert(1)</script>');
            await evaluate(`const fee=document.getElementById('invoice-amount-fees');fee.value='-2.00';fee.dispatchEvent(new Event('input'));const tax=document.getElementById('invoice-amount-tax');tax.value='17.03';tax.dispatchEvent(new Event('input'));`);
            assert.equal(await evaluate(`document.querySelector('[value="save"]').disabled`),false);
            await evaluate(`const tax=document.getElementById('invoice-amount-tax');tax.value='1e2';tax.dispatchEvent(new Event('input'));`);
            assert.equal(await evaluate(`document.querySelector('[value="save"]').disabled`),true);
            assert.equal(await evaluate(`document.documentElement.scrollWidth>innerWidth`),false);
            await send('Page.navigate',{url:confirmation});await sleep(200);
            assert.equal(await evaluate(`document.querySelectorAll('[value="confirm_order"]').length`),1);
            assert.equal(await evaluate(`document.documentElement.scrollWidth>innerWidth`),false);
            await send('Page.navigate',{url:manager});await sleep(200);
            assert.equal(await evaluate(`document.querySelectorAll('textarea[required]').length`),3);
            assert.equal(await evaluate(`document.documentElement.scrollWidth>innerWidth`),false);
            console.log('Invoice reconciliation, terms selection, escaping and management layout passed at '+width+'px.');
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
