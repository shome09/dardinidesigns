const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function picker(fetch) {
    function element() {
        return {
            value: '', textContent: '', attributes: {}, children: [], listeners: {},
            setAttribute(name, value) { this.attributes[name] = value; },
            getAttribute(name) { return this.attributes[name]; },
            removeAttribute(name) { delete this.attributes[name]; },
            addEventListener(name, callback) { this.listeners[name] = callback; },
            replaceChildren(...children) { this.children = children; },
            after(...siblings) { this.siblings = siblings; },
            before(wrapper) { this.wrapper = wrapper; },
            append(...children) { this.children.push(...children); },
            scrollIntoView() {}
        };
    }
    const input = element();
    input.id = 'container_id';
    input.form = element();
    let timer;
    vm.runInNewContext(fs.readFileSync((process.env.DARDINI_ADMIN_TEST_ROOT || __dirname + '/..') + '/js/dims-containers.js', 'utf8'), {
        document: {querySelectorAll: () => [input], createElement: element},
        fetch, AbortController, URLSearchParams,
        setTimeout(callback) { timer = callback; },
        clearTimeout() { timer = null; }
    });
    return {input, runTimer: () => timer(), options: input.wrapper.children[1],
        details: input.wrapper.siblings[0], message: input.wrapper.siblings[1]};
}

function response(data) {
    return {ok: true, json: async () => ({success: true, data})};
}

const container = {id: 1, container_number: 'ABC-123', container_type: '40 ft', container_code: 'CODE',
    status: 'in_transit', origin_country: 'India', origin_port: 'Mumbai', eta: '2026-12-01'};

test('selection keeps the number and shows shipping details as text', async () => {
    const ui = picker(async () => response([container]));
    await ui.input.listeners.focus();
    // The focus listener starts an async lookup without returning its promise.
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(ui.options.children[0].children[0].textContent, 'ABC-123');
    ui.input.value = 'ABC-123';
    ui.input.listeners.input();
    assert.match(ui.details.textContent, /India \/ Mumbai/);
    assert.match(ui.details.textContent, /ETA: 2026-12-01/);
    assert.equal(ui.input.value, 'ABC-123');
    ui.input.value = '<manual container>';
    ui.input.listeners.input();
    assert.equal(ui.details.textContent, '');
    assert.equal(ui.input.value, '<manual container>');
});

test('lookup failure leaves manual and legacy values available', async () => {
    const ui = picker(async () => { throw new Error('offline'); });
    ui.input.value = 'legacy-42';
    ui.input.listeners.focus();
    await new Promise(resolve => setImmediate(resolve));
    assert.match(ui.message.textContent, /enter a number manually/);
    assert.equal(ui.input.value, 'legacy-42');
    ui.input.form.listeners.reset();
    assert.equal(ui.message.textContent, '');
    assert.equal(ui.options.children.length, 0);
});

test('stale responses cannot replace the latest suggestions', async () => {
    const pending = [];
    const ui = picker(() => new Promise(resolve => pending.push(resolve)));
    ui.input.listeners.focus();
    ui.input.value = 'NEW';
    ui.input.listeners.input();
    ui.runTimer();
    pending[1](response([{...container, container_number: 'NEW'}]));
    await new Promise(resolve => setImmediate(resolve));
    pending[0](response([container]));
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(ui.options.children[0].children[0].textContent, 'NEW');
    assert.equal(ui.input.value, 'NEW');
});

test('clearing and resetting clear selection details and cancel stale lookups', async () => {
    let complete;
    const ui = picker(() => new Promise(resolve => { complete = resolve; }));
    ui.input.listeners.focus();
    ui.input.form.listeners.reset();
    complete(response([container]));
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(ui.options.children.length, 0);
    assert.equal(ui.details.textContent, '');
    assert.equal(ui.message.textContent, '');
    ui.input.value = '';
    ui.input.listeners.input();
    assert.equal(ui.details.textContent, '');
});

test('custom listbox anchors to the input and gives statuses distinct badge hooks', async () => {
    const ui = picker(async () => response([container, {...container, id: 2, container_number: 'PENDING', status: 'pending'}]));
    ui.input.listeners.focus();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(ui.input.wrapper.className, 'dims-container-picker');
    assert.equal(ui.options.getAttribute('role'), 'listbox');
    assert.equal(ui.options.hidden, false);
    assert.equal(ui.options.children[0].children[2].getAttribute('data-status'), 'in_transit');
    assert.equal(ui.options.children[1].children[2].getAttribute('data-status'), 'pending');
    assert.equal(ui.options.children[0].children[1].textContent, 'India / Mumbai');
});

test('keyboard and pointer selection keep container numbers; Escape and blur dismiss', async () => {
    const ui = picker(async () => response([container, {...container, id: 2, container_number: 'SECOND'}]));
    ui.input.listeners.focus();
    await new Promise(resolve => setImmediate(resolve));
    const key = value => ui.input.listeners.keydown({key: value, preventDefault() {}});
    key('ArrowDown');
    assert.equal(ui.input.getAttribute('aria-activedescendant'), ui.options.children[0].id);
    key('ArrowDown');
    key('Enter');
    assert.equal(ui.input.value, 'SECOND');
    assert.equal(ui.options.hidden, true);
    assert.match(ui.details.textContent, /India/);
    ui.input.listeners.focus();
    await new Promise(resolve => setImmediate(resolve));
    key('Escape');
    assert.equal(ui.input.getAttribute('aria-expanded'), 'false');
    ui.input.listeners.focus();
    await new Promise(resolve => setImmediate(resolve));
    ui.options.children[0].listeners.click();
    assert.equal(ui.input.value, 'ABC-123');
    ui.input.listeners.blur();
    assert.equal(ui.options.hidden, true);
});

test('touch selection completes on pointer release without requiring a compatibility click', async () => {
    const ui = picker(async () => response([container]));
    ui.input.listeners.focus();
    await new Promise(resolve => setImmediate(resolve));
    const option = ui.options.children[0];
    const touch = {pointerId: 1, pointerType: 'touch', clientX: 30, clientY: 50, preventDefault() {}};
    option.listeners.pointerdown(touch);
    ui.input.listeners.blur();
    assert.equal(ui.options.hidden, false, 'A touch in progress must survive input blur.');
    option.listeners.pointerup({...touch, clientY: 52});
    assert.equal(ui.input.value, 'ABC-123');
    assert.equal(ui.options.hidden, true);
    assert.match(ui.details.textContent, /India \/ Mumbai/);
});

test('touch scrolling and cancelled gestures never select a container', async () => {
    const ui = picker(async () => response([container]));
    ui.input.listeners.focus();
    await new Promise(resolve => setImmediate(resolve));
    const option = ui.options.children[0];
    const touch = {pointerId: 2, pointerType: 'touch', clientX: 30, clientY: 50, preventDefault() {}};
    option.listeners.pointerdown(touch);
    option.listeners.pointermove({...touch, clientY: 90});
    option.listeners.pointerup({...touch, clientY: 50});
    assert.equal(ui.input.value, '');
    option.listeners.pointerdown(touch);
    ui.input.listeners.blur();
    option.listeners.pointercancel(touch);
    option.listeners.pointerup(touch);
    assert.equal(ui.input.value, '');
    assert.equal(ui.options.hidden, true);
});

test('reset cancels an in-flight touch selection', async () => {
    const ui = picker(async () => response([container]));
    ui.input.listeners.focus();
    await new Promise(resolve => setImmediate(resolve));
    const option = ui.options.children[0];
    const touch = {pointerId: 3, pointerType: 'touch', clientX: 30, clientY: 50, preventDefault() {}};
    option.listeners.pointerdown(touch);
    ui.input.form.listeners.reset();
    option.listeners.pointerup(touch);
    assert.equal(ui.input.value, '');
    assert.equal(ui.options.hidden, true);
});
