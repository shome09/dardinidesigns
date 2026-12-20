const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
function setup(fetch) {
    const nodes = {};
    const listeners = {};
    function node(id) {
        return nodes[id] ||= {value: '', checked: false, hidden: true, listeners: {}, textContent: '',
            classList: {toggle() {}}, addEventListener(event, callback) {this.listeners[event] = callback;},
            form: {listeners: {}, addEventListener(event, callback) {this.listeners[event] = callback;}}};
    }
    vm.runInNewContext(fs.readFileSync((process.env.DARDINI_ADMIN_TEST_ROOT || __dirname + '/..') + '/js/quick-add-batches.js', 'utf8'), {
        document: {getElementById: node}, window: {addEventListener(event, callback) {listeners[event] = callback;}}, fetch,
    });
    return {nodes, select: detail => listeners['quickadd:product-selected']({detail}), edit: detail => listeners['quickadd:edit-item']({detail})};
}
const response = (price = '100.00') => ({ok: true, json: async () => ({success: true, product: {supports_batches: true, tracked: true, product_price: price}})});
test('standard price is locked and new-batch mode unlocks only the receipt price', async () => {
    const ui = setup(async () => response());
    await ui.select({id: 12, price: '100'});
    assert.equal(ui.nodes.price.readOnly, true);
    assert.equal(ui.nodes.price.value, '100.00');
    ui.nodes.newBatchMode.checked = true;
    ui.nodes.newBatchMode.listeners.change();
    assert.equal(ui.nodes.price.readOnly, false);
    assert.equal(ui.nodes.price.required, true);
    ui.nodes.price.value = '120.00';
    ui.nodes.newBatchMode.checked = false;
    ui.nodes.newBatchMode.listeners.change();
    assert.equal(ui.nodes.price.value, '100.00');
});
test('editing a saved batch retains its override and resets to product price in standard mode', async () => {
    const ui = setup(async () => response());
    ui.nodes.editPrice.value = '120.00';
    await ui.edit({product_id: 12, batch_mode: 1, price: '120.00'});
    assert.equal(ui.nodes.editBatchMode.checked, true);
    assert.equal(ui.nodes.editPrice.value, '120.00');
    assert.equal(ui.nodes.editPrice.readOnly, false);
    ui.nodes.editBatchMode.checked = false;
    ui.nodes.editBatchMode.listeners.change();
    assert.equal(ui.nodes.editPrice.value, '100.00');
});
test('stale lookups cannot change a new selection or reset form', async () => {
    const pending = [];
    const ui = setup(() => new Promise(resolve => pending.push(resolve)));
    const first = ui.select({id: 12, price: '100'});
    const second = ui.select({id: 13, price: '200'});
    pending[1](response('200.00')); await second;
    pending[0](response('100.00')); await first;
    assert.equal(ui.nodes.price.value, '200.00');
    const third = ui.select({id: 14, price: '300'});
    ui.nodes.price.form.listeners.reset();
    pending[2](response('300.00')); await third;
    assert.equal(ui.nodes.newBatchSection.hidden, true);
    assert.equal(ui.nodes.newBatchMode.checked, false);
});
test('plugin outage disables new-batch mode and explains recovery', async () => {
    const ui = setup(async () => {throw new Error('offline');});
    await ui.select({id: 12, price: '100'});
    assert.equal(ui.nodes.newBatchMode.disabled, true);
    assert.match(ui.nodes.newBatchStatus.textContent, /unavailable/);
});
