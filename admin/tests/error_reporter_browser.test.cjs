const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(__dirname + '/../js/error-reporter.js', 'utf8');
function setup() {
    const calls = [];
    const events = {};
    const window = {addEventListener: (name, listener) => {events[name] = listener;}};
    vm.runInNewContext(source, {window, document: {currentScript: {dataset: {csrf: 'fixture'}}},
        location: {pathname: '/admin/products.php', href: 'http://localhost/admin/products.php', origin: 'http://localhost'},
        URL, fetch: async (url, options) => {calls.push({url, options}); throw new Error('Offline');}});
    return {calls, events};
}
test('browser errors strip file query strings, use CSRF and cannot loop on transport failure', async () => {
    const {calls, events} = setup();
    events.error({message: 'Test failure', filename: 'http://localhost/admin/js/example.js?token=secret', lineno: 42});
    events.error({message: 'Test failure', filename: 'http://localhost/admin/js/example.js?token=secret', lineno: 42});
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(calls.length, 1);
    assert.equal(calls[0].options.headers['X-Admin-Error-CSRF'], 'fixture');
    assert.deepEqual(JSON.parse(calls[0].options.body), {message: 'Test failure', file: '/admin/js/example.js', line: 42});
});
test('promise rejections are reported without serialising arbitrary objects', () => {
    const {calls, events} = setup();
    events.unhandledrejection({reason: {message: 'Promise failed', password: 'secret', stack: 'Error: Promise failed\n at http://localhost/admin/js/app.js?token=secret:18:4'}});
    assert.equal(JSON.parse(calls[0].options.body).message, 'Promise failed');
    assert.equal(calls[0].options.body.includes('secret'), false);
    assert.equal(JSON.parse(calls[0].options.body).file, '/admin/js/app.js');
    assert.equal(JSON.parse(calls[0].options.body).line, 18);
});
test('browser flood is capped at ten reports', () => {
    const {calls, events} = setup();
    for (let index = 0; index < 20; index++) events.error({message: 'Error ' + index});
    assert.equal(calls.length, 10);
});
