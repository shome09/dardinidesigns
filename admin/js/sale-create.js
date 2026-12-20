(() => {
    'use strict';
    const form = document.getElementById('manualSale');
    const search = document.getElementById('productSearch');
    const status = document.getElementById('searchStatus');
    const results = document.getElementById('searchResults');
    const body = document.getElementById('saleItems');
    const submit = document.getElementById('createSale');
    const fields = document.getElementById('saleFields');
    const message = document.getElementById('saleMessage');
    const items = new Map();
    let currency = '';
    let timer;
    let generation = 0;
    let controller;
    let pending = null;
    let busy = false;

    function money(minor) {
        return (currency ? currency + ' ' : '') + (minor / 100).toFixed(2);
    }
    function minor(value) {
        if (!/^\d{1,10}(?:\.\d{1,2})?$/.test(value)) return NaN;
        const parts = value.split('.');
        return Number(parts[0]) * 100 + Number((parts[1] || '').padEnd(2, '0'));
    }
    function update() {
        let total = 0;
        let valid = items.size > 0;
        for (const item of items.values()) {
            const price = minor(item.price.value);
            const quantity = Number(item.quantity.value);
            const available = item.product.available;
            const stockMessage = available !== null && quantity > available ? 'inventory not available to do this sale' : '';
            const ok = Number.isSafeInteger(quantity) && quantity > 0 && quantity <= 2147483647
                && (available === null || quantity <= available) && price > 0 && price * quantity <= 999999999999;
            item.quantity.setCustomValidity(stockMessage);
            item.total.textContent = stockMessage || (ok ? money(price * quantity) : 'Enter a valid price and quantity');
            total += ok ? price * quantity : 0;
            valid = valid && ok;
        }
        document.getElementById('saleSubtotal').textContent = money(total);
        document.getElementById('emptyCart').hidden = items.size > 0;
        submit.disabled = busy || (!pending && !valid);
    }
    function add(product) {
        if (items.has(product.id)) {
            const item = items.get(product.id);
            item.quantity.value = Number(item.quantity.value) + 1;
            item.quantity.focus();
            update();
            return;
        }
        if (items.size >= 100) { status.textContent = 'A sale can contain at most 100 products.'; return; }
        const row = body.insertRow();
        row.insertCell().textContent = product.name + (product.sku ? ' / ' + product.sku : '')
            + ' / Available: ' + (product.available === null ? 'In stock' : product.available);
        const tier = document.createElement('select');
        tier.setAttribute('aria-label', 'Price tier for ' + product.name);
        for (const role of ['homeowner', 'designer', 'builder', 'fabricator']) {
            const pricing = (product.role_prices || {})[role];
            if (pricing && Number(pricing.price) > 0) {
                const option = new Option((pricing.label || role) + ' / ' + money(Math.round(Number(pricing.price) * 100)), role);
                option.dataset.price = Number(pricing.price).toFixed(2);
                tier.add(option);
            }
        }
        const current = new Option('Current selling price', 'current');
        current.dataset.price = product.price;
        tier.add(current);
        tier.add(new Option('Custom', 'custom'));
        tier.value = Array.from(tier.options).some(option => option.value === 'homeowner') ? 'homeowner' : 'current';
        row.insertCell().append(tier);
        const price = document.createElement('input');
        price.type = 'number'; price.min = '0.01'; price.max = '9999999999.99'; price.step = '0.01'; price.required = true;
        price.setAttribute('aria-label', 'Unit price for ' + product.name);
        price.value = tier.selectedOptions[0].dataset.price || '';
        row.insertCell().append(price);
        const quantity = document.createElement('input');
        quantity.type = 'number'; quantity.min = '1'; quantity.step = '1'; quantity.required = true; quantity.value = '1';
        quantity.max = String(product.available === null ? 2147483647 : product.available);
        quantity.setAttribute('aria-label', 'Quantity for ' + product.name);
        row.insertCell().append(quantity);
        const total = row.insertCell();
        total.setAttribute('aria-live', 'polite');
        const remove = document.createElement('button');
        remove.type = 'button'; remove.className = 'btn secondary'; remove.textContent = 'Remove';
        remove.setAttribute('aria-label', 'Remove ' + product.name);
        remove.addEventListener('click', () => { items.delete(product.id); row.remove(); search.focus(); update(); });
        row.insertCell().append(remove);
        tier.addEventListener('change', () => { if (tier.value !== 'custom') price.value = tier.selectedOptions[0].dataset.price; update(); });
        price.addEventListener('input', () => { tier.value = 'custom'; update(); });
        quantity.addEventListener('input', update);
        items.set(product.id, {product, price, quantity, total});
        update();
    }
    search.addEventListener('input', () => {
        clearTimeout(timer);
        if (controller) controller.abort();
        const version = ++generation;
        const query = search.value.trim();
        results.replaceChildren();
        status.textContent = query.length < 2 ? 'Enter at least two characters.' : 'Searching…';
        if (query.length < 2) return;
        timer = setTimeout(async () => {
            controller = new AbortController();
            try {
                const response = await fetch('api/manual-sale.php?search=' + encodeURIComponent(query), {signal: controller.signal, headers: {'Accept': 'application/json'}});
                const payload = await response.json();
                if (version !== generation) return;
                if (!response.ok || !payload.success) throw new Error(payload.message || 'Product search is unavailable.');
                currency = payload.data.currency;
                for (const product of payload.data.products) {
                    const button = document.createElement('button');
                    button.type = 'button'; button.className = 'product-result';
                    button.textContent = product.name + (product.sku ? ' / ' + product.sku : '')
                        + ' / ' + (product.price ? money(Math.round(Number(product.price) * 100)) : 'Set a price')
                        + ' / Available: ' + (product.available === null ? 'In stock' : product.available);
                    button.disabled = product.available === 0;
                    button.addEventListener('click', () => add(product));
                    results.append(button);
                }
                status.textContent = payload.data.products.length ? 'Select a product to add it to the sale.' : 'No matching products found.';
                update();
            } catch (error) {
                if (version === generation && error.name !== 'AbortError') status.textContent = 'Search failed: ' + error.message;
            }
        }, 250);
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy || (!pending && !form.reportValidity())) return;
        if (!pending) {
            const billing = {};
            form.querySelectorAll('[data-billing]').forEach(input => { billing[input.dataset.billing] = input.value.trim(); });
            pending = JSON.stringify({operation_id: form.dataset.operation, billing,
                sale_rep: document.getElementById('saleRep').value.trim(), note: document.getElementById('saleNote').value.trim(),
                paid: document.getElementById('paymentState').value === 'paid',
                items: Array.from(items.values(), item => ({product_id: item.product.id, quantity: Number(item.quantity.value), unit_price: item.price.value}))});
        }
        busy = true; fields.disabled = true; update();
        submit.textContent = 'Creating sale…'; message.hidden = true;
        try {
            const response = await fetch('api/manual-sale.php', {method: 'POST', headers: {'Accept': 'application/json'},
                body: new URLSearchParams({csrf_token: form.dataset.csrf, sale: pending})});
            const payload = await response.json();
            if (!response.ok || !payload.success) {
                if (payload.retry === false) { pending = null; fields.disabled = false; }
                throw new Error(payload.message || 'Sale could not be confirmed.');
            }
            window.location.assign('sale-order.php?id=' + Number(payload.data.id));
        } catch (error) {
            message.textContent = error.message + (pending ? ' Retry the same submission to confirm this sale before starting another.' : '');
            message.hidden = false;
            busy = false; submit.textContent = pending ? 'Retry Same Sale' : 'Create Sale'; update();
        }
    });
})();
