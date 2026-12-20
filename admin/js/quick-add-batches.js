/* Batch prices apply only to explicitly selected new receipts, never to older stock. */
[
    {event: 'quickadd:product-selected', mode: 'newBatchMode', box: 'newBatchSection', status: 'newBatchStatus', price: 'price', note: 'priceReadonlyNote'},
    {event: 'quickadd:edit-item', mode: 'editBatchMode', box: 'editBatchSection', status: 'editBatchStatus', price: 'editPrice', note: 'editPriceNote'}
].forEach(config => {
    const mode = document.getElementById(config.mode);
    const box = document.getElementById(config.box);
    const status = document.getElementById(config.status);
    const price = document.getElementById(config.price);
    const note = document.getElementById(config.note);
    let canonical = '';
    let revision = 0;
    function update() {
        price.readOnly = !mode.checked && !box.hidden;
        price.required = mode.checked;
        price.min = mode.checked ? '0.01' : '0';
        price.classList.toggle('woocommerce-filled', price.readOnly);
        if (!mode.checked && canonical !== '') price.value = canonical;
        note.textContent = mode.checked
            ? 'This selling price applies only to the new batch. Older stock and the public product price stay unchanged.'
            : 'Price comes from the selected WooCommerce product.';
        note.classList.toggle('show', !box.hidden);
    }
    mode.addEventListener('change', update);
    window.addEventListener(config.event, async event => {
        const request = ++revision;
        const item = event.detail;
        const id = item && (config.mode === 'newBatchMode' ? item.id : item.product_id);
        box.hidden = !id;
        mode.checked = Boolean(item && item.batch_mode);
        mode.disabled = true;
        canonical = id ? Number(item.price || 0).toFixed(2) : '';
        update();
        if (!id) return;
        status.textContent = 'Checking batch inventory…';
        try {
            const response = await fetch('/admin/api/product-batches.php?id=' + encodeURIComponent(id), {headers: {'Accept': 'application/json'}});
            const result = await response.json();
            if (request !== revision) return;
            if (!response.ok || result.success !== true) throw new Error('Batch service unavailable');
            canonical = Number(result.product.product_price || 0).toFixed(2);
            mode.disabled = !result.product.supports_batches;
            status.textContent = mode.disabled
                ? 'New batches require a simple product with known, non-negative managed stock.'
                : (result.product.tracked ? 'Standard mode adds to standard-price stock. New-batch mode keeps a separate price and quantity.' : 'Choose new-batch mode to start tracking separately priced receipts.');
            update();
        } catch (error) {
            if (request === revision) status.textContent = 'The batch plugin is unavailable. New batches cannot be published.';
        }
    });
    if (price.form) price.form.addEventListener('reset', () => {
        revision++;
        canonical = '';
        mode.checked = false;
        mode.disabled = true;
        box.hidden = true;
        update();
    });
});
