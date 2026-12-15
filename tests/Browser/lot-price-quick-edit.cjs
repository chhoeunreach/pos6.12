const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {test} = require('node:test');
const root = path.resolve(__dirname, '../..');
const {JSDOM} = require(path.join(root, 'storage/app/stock-ui-tests/node_modules/jsdom'));
const source = fs.readFileSync(path.join(root, 'public/js/lot-price-quick-edit.js'), 'utf8');
const settle = () => new Promise(resolve => setTimeout(resolve, 5));

function fixture(reply) {
    const dom = new JSDOM(`<span class="lot-price-cell"><b>$100.00</b><button type="button" class="lot-price-edit" data-url="/lot/price/sell/5" data-price="100" data-note="" title="Edit price"></button></span>
        <script data-csrf="token" data-save="Save" data-cancel="Cancel" data-invalid="Invalid" data-error="Failed">${source}</script>`, {url: 'http://localhost', runScripts: 'dangerously'});
    const {window} = dom, requests = [], state = {updated: 0};
    window.fetch = (url, options) => { requests.push({url, ...options}); return Promise.resolve(reply); };
    window.document.addEventListener('lot-price-updated', event => { event.preventDefault(); state.updated++; });
    window.document.querySelector('.lot-price-edit').click();
    const form = window.document.querySelector('form'), input = form.querySelector('input');
    return {window, form, input, requests, state, send: () => form.dispatchEvent(new window.Event('submit', {bubbles: true, cancelable: true}))};
}

test('saves the new price once with the shown price and CSRF token', async () => {
    const f = fixture({ok: true, json: async () => ({success: true})});
    f.input.value = '120.5';
    f.send(); f.send();
    await settle();
    assert.equal(f.requests.length, 1);
    assert.equal(f.requests[0].method, 'PUT');
    assert.equal(f.requests[0].headers['X-CSRF-TOKEN'], 'token');
    assert.deepEqual(JSON.parse(f.requests[0].body), {shown_price: '100', price: '120.5'});
    assert.equal(f.state.updated, 1);
});

test('keeps the editor open with the server message when refused', async () => {
    const f = fixture({ok: false, json: async () => ({message: 'This price has changed.'})});
    f.input.value = '120';
    f.send();
    await settle();
    assert.equal(f.form.querySelector('.lot-price-error').textContent, 'This price has changed.');
    assert.equal(f.input.disabled, false);
    assert.equal(f.state.updated, 0);
});

test('rejects invalid prices, skips unchanged ones and closes on Escape', () => {
    const f = fixture();
    f.input.value = '-1'; f.send();
    assert.equal(f.form.querySelector('.lot-price-error').textContent, 'Invalid');
    f.input.value = '100'; f.send();
    assert.equal(f.window.document.querySelector('form'), null);
    f.window.document.querySelector('.lot-price-edit').click();
    let popupKeys = 0;
    f.window.document.body.addEventListener('keydown', () => popupKeys++);
    f.window.document.querySelector('form input').dispatchEvent(new f.window.KeyboardEvent('keydown', {key: 'Escape', bubbles: true}));
    assert.equal(f.window.document.querySelector('form'), null);
    assert.equal(popupKeys, 0);
    assert.equal(f.requests.length, 0);
});
