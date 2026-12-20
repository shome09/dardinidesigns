const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
for (const store of ['https://local.invalid', 'https://sandbox.invalid', 'https://production.invalid/wordpress']) {
    test('follow-up updates use the page environment: ' + store, async () => {
        let change;
        let request;
        const select = {value: 'Contacted', disabled: false, dataset: {userId: '17', previousValue: 'New'}};
        vm.runInNewContext(fs.readFileSync((process.env.DARDINI_ADMIN_TEST_ROOT || __dirname + '/..') + '/js/pricing-lead-filters.js', 'utf8'), {
            window: {}, document: {addEventListener(event, callback) {if (event === 'change') change = callback;}},
            jQuery: () => ({ready() {}}), pricingLeadsApiUrl: store + '/wp-json/dardini/v1/pricing-leads',
            console: {log() {}, error() {}}, alert(message) {throw new Error(message);},
            fetch: async (url, options) => {request = {url, options}; return {ok: true, json: async () => ({success: true})};}
        });
        await change({target: {closest: () => select}});
        assert.equal(request.url, store + '/wp-json/dardini/v1/pricing-leads/update-follow-up');
        assert.deepEqual(JSON.parse(request.options.body), {user_id: 17, follow_up_status: 'Contacted'});
        assert.equal(select.disabled, false);
        assert.equal(select.dataset.previousValue, 'Contacted');
    });
}
