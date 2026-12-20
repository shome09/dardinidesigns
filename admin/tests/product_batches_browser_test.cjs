// Uses installed Chrome and synthetic pages; it never contacts WooCommerce.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawn, spawnSync} = require('node:child_process');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const adminRoot = path.resolve(process.env.DARDINI_ADMIN_TEST_ROOT || path.join(root, 'admin'));
const salesRoot = path.resolve(process.env.DARDINI_SALES_TEST_ROOT || path.join(root, 'sales'));
const temporary = fs.mkdtempSync(path.join(os.tmpdir(), 'dardini-batch-ui-'));
fs.symlinkSync(path.join(adminRoot, 'js'), path.join(temporary, 'js'), 'dir');
function render(name, setup) {
    const source = fs.readFileSync(path.join(name.startsWith('admin/') ? adminRoot : salesRoot, name.substring(name.indexOf('/') + 1)), 'utf8');
    const html = source.slice(source.indexOf('<!DOCTYPE html>'))
        .replaceAll('src="js/', `src="file://${adminRoot}/js/`)
        .replaceAll('href="/sales/', `href="file://${salesRoot}/`)
        .replaceAll('href="/styles/', `href="file://${root}/styles/`);
    const php = path.join(temporary, name.split('/')[0] + '.php');
    fs.writeFileSync(php, '<?php ' + setup + ' ?>' + html);
    const output = spawnSync('php', [php], {encoding: 'utf8'});
    assert.equal(output.status, 0, output.stderr);
    assert.equal(output.stderr, '');
    const destination = php.replace('.php', '.html');
    fs.writeFileSync(destination, output.stdout);
    return 'file://' + destination;
}
const admin = render('admin/quick_add.php', "$current_username='Batch test'; $_SESSION=['quick_add_csrf'=>'test'];");
const sales = render('sales/product-details.php', `
require '${salesRoot}/record-sale.php';
$product=['id'=>12,'name'=>'Batch test','categories'=>[],'images'=>[],'stock_status'=>'instock','price'=>'100.00'];
$slab_label=$slab_category=$stock_status=$product_material=$product_finish=$product_thickness=$product_size=$product_weight=$product_durability=$product_maintenance=$promo_banner='';
$role_prices=['homeowner'=>['label'=>'Homeowner','price'=>100,'discount'=>0]];
$sale_price_options=record_sale_price_options($role_prices); $sale_values=[]; $sale_flash=null; $commission_price=null; $sale_form_open=true;
$batch_state=['tracked'=>true,'available'=>true,'batches'=>[
['id'=>1,'kind'=>'standard','unit_price'=>'100.00','available'=>5,'container'=>'','added_date'=>'2026-12-03'],
['id'=>2,'kind'=>'fixed','unit_price'=>'120.00','available'=>3,'container'=>'TEST','added_date'=>'2026-12-03']]];
`);
const editFile = path.join(temporary, 'edit-product.html');
const editRender = spawnSync('php', [path.join(__dirname, 'edit_product_batches_test.php'), '--render', editFile], {encoding: 'utf8'});
assert.equal(editRender.status, 0, editRender.stdout + editRender.stderr);
fs.writeFileSync(editFile, fs.readFileSync(editFile, 'utf8')
    .replaceAll('href="/styles/', `href="file://${root}/styles/`)
    .replaceAll('src="/admin/js/', `src="file://${adminRoot}/js/`));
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
        await send('Page.addScriptToEvaluateOnNewDocument', {source: `window.fetch=async url=>{
            const value=String(url).includes('dims-containers.php') ? {success:true,data:Array.from({length:30},(_,id)=>({id,container_number:'CONTAINER-'+id,status:'in_transit',origin_country:'India',origin_port:'Mumbai'}))} : String(url).includes('product-batches.php') ? {success:true,product:{supports_batches:true,tracked:true,product_price:'100.00'}} : {success:true,categories:[],data:{items:[]}};
            return {ok:true,status:200,json:async()=>value,text:async()=>JSON.stringify(value)};
        };`});
        for (const width of [320, 768, 1024, 1440]) {
            await send('Emulation.setDeviceMetricsOverride', {width, height: 900, deviceScaleFactor: 1, mobile: width < 768});
            await send('Page.navigate', {url: admin}); await sleep(250);
            await evaluate(`window.dispatchEvent(new CustomEvent('quickadd:product-selected',{detail:{id:12,price:'100'}}));`);
            await sleep(50);
            assert.equal(await evaluate('document.getElementById("price").readOnly'), true);
            assert.equal(await evaluate('document.getElementById("newBatchSection").hidden'), false);
            assert.equal(await evaluate('document.documentElement.scrollWidth>innerWidth'), false);
            assert.equal(await evaluate(`(()=>{const box=document.getElementById('newBatchMode');box.click();return document.getElementById('price').readOnly;})()`), false);
            if (width === 320) {
                await send('Emulation.setTouchEmulationEnabled', {enabled: true, maxTouchPoints: 1});
                for (const id of ['container_id', 'editContainer']) {
                    if (id === 'editContainer') {
                        await evaluate(`pendingItems=[{id:77,product_id:12,product_name:'Test stone',quantity:1,price:100,added_date:'2026-12-04'}];editPendingItem(77);`);
                        await sleep(100);
                    }
                    await evaluate(`document.getElementById('${id}').scrollIntoView({block:'center'});document.getElementById('${id}').focus();`);
                    await sleep(100);
                    assert.ok(await evaluate(`document.getElementById('${id}-dims-containers').children.length>1`), JSON.stringify(await evaluate(`({id:'${id}',focus:document.activeElement.id,count:document.getElementById('${id}-dims-containers').children.length,status:document.getElementById('${id}-dims-status').textContent})`)));
                    const point = await evaluate(`(()=>{const row=document.getElementById('${id}-dims-containers').children[1].getBoundingClientRect();return {x:row.x+row.width/2,y:row.y+row.height/2};})()`);
                    await send('Input.dispatchTouchEvent', {type:'touchStart',touchPoints:[{...point,id:1}]});
                    // Exercise the focus loss that can precede a compatibility click on touch browsers.
                    await evaluate(`document.getElementById('${id}').blur();`);
                    await send('Input.dispatchTouchEvent', {type:'touchEnd',touchPoints:[]});
                    assert.equal(await evaluate(`document.getElementById('${id}').value`), 'CONTAINER-1');
                    assert.equal(await evaluate(`document.getElementById('${id}-dims-containers').hidden`), true);
                    await evaluate(`document.getElementById('${id}').focus();`);
                    await sleep(100);
                    const start = await evaluate(`(()=>{const row=document.getElementById('${id}-dims-containers').children[0].getBoundingClientRect();return {x:row.x+row.width/2,y:row.y+row.height/2};})()`);
                    await send('Input.dispatchTouchEvent', {type:'touchStart',touchPoints:[{...start,id:2}]});
                    for (const distance of [20,40,60]) {
                        await send('Input.dispatchTouchEvent', {type:'touchMove',touchPoints:[{x:start.x,y:start.y-distance,id:2}]});
                        await sleep(30);
                    }
                    await send('Input.dispatchTouchEvent', {type:'touchEnd',touchPoints:[]});
                    assert.equal(await evaluate(`document.getElementById('${id}').value`), 'CONTAINER-1');
                    assert.ok(await evaluate(`document.getElementById('${id}-dims-containers').scrollTop>0`), 'The suggestion list must still scroll by touch.');
                }
                await send('Emulation.setTouchEmulationEnabled', {enabled: false});
                console.log('Container touch selection, blur handling and scrolling passed in create and edit forms.');
            }
            await send('Page.navigate', {url: sales}); await sleep(250);
            assert.equal(await evaluate('document.documentElement.scrollWidth>innerWidth'), false);
            const fixed = await evaluate(`(()=>{const batch=document.getElementById('saleBatch');batch.value='2';batch.dispatchEvent(new Event('change'));document.getElementById('saleQuantity').value='2';document.getElementById('saleQuantity').dispatchEvent(new Event('input'));return {total:document.getElementById('saleTotal').textContent,max:document.getElementById('saleQuantity').max,custom:document.getElementById('customPrice').disabled,visible:[...document.querySelectorAll('.price-option')].filter(e=>getComputedStyle(e).display!=='none').length};})()`);
            assert.deepEqual(fixed, {total: '$240.00', max: '3', custom: true, visible: 1});
            const standard = await evaluate(`(()=>{const batch=document.getElementById('saleBatch');batch.value='1';batch.dispatchEvent(new Event('change'));const custom=document.querySelector('[name="price_source"][value="custom"]');custom.click();document.getElementById('customPrice').value='90';document.getElementById('customPrice').dispatchEvent(new Event('input'));return {total:document.getElementById('saleTotal').textContent,custom:document.getElementById('customPrice').disabled};})()`);
            assert.deepEqual(standard, {total: '$180.00', custom: false});
            await send('Page.navigate', {url: 'file://' + editFile}); await sleep(250);
            assert.equal(await evaluate('document.documentElement.scrollWidth>innerWidth'), false);
            await evaluate(`document.getElementById('stock_quantity').focus();`);
            await send('Input.insertText', {text: '999'});
            assert.equal(await evaluate(`document.getElementById('stock_quantity').value`), '8');
            const details = await evaluate(`(()=>{document.querySelector('.batch-table-scroll').focus();return {price:document.querySelector('[data-batch-id="9"]').lastElementChild.textContent,quantity:document.getElementById('stock_quantity').value,readonly:document.getElementById('stock_quantity').readOnly,type:document.getElementById('stock_quantity').type,focus:document.activeElement.className};})()`);
            assert.deepEqual(details, {price: 'USD 120.00', quantity: '8', readonly: true, type: 'text', focus: 'batch-table-scroll'});
            console.log('Admin Quick Add, Edit Product and Sales batch controls passed at ' + width + ' pixels.');
        }
        assert.deepEqual(errors, []);
    } finally {
        if (socket) socket.close();
        chrome.kill('SIGTERM');
        await new Promise(resolve => chrome.exitCode !== null || chrome.signalCode !== null ? resolve() : chrome.once('exit', resolve));
        fs.rmSync(temporary, {recursive: true, force: true, maxRetries: 20, retryDelay: 100});
    }
})().catch(error => {console.error(error); process.exitCode = 1;});
