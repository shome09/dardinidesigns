(() => {
    'use strict';
    const form = document.getElementById('invoiceForm');
    if (!form) return;
    const precision = Number(form.dataset.precision);
    const scale = 10n ** BigInt(precision);
    const inputs = [...form.querySelectorAll('[data-line-amount], [data-summary-amount]')];
    function minor(input) {
        const value = input.value;
        const match = value.match(new RegExp('^' + (input.dataset.summaryAmount === 'fees' ? '-?' : '') + '\\d{1,10}' + (precision ? '(?:\\.\\d{1,' + precision + '})?' : '') + '$'));
        input.setCustomValidity(match ? '' : 'Enter a valid amount in the order currency.');
        if (!match) return null;
        const parts = value.replace('-', '').split('.');
        return (value.startsWith('-') ? -1n : 1n) * (BigInt(parts[0]) * scale + BigInt((parts[1] || '').padEnd(precision, '0') || '0'));
    }
    function money(value) {
        const digits = (value < 0n ? -value : value).toString().padStart(precision + 1, '0');
        const whole = (precision ? digits.slice(0, -precision) : digits).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        return form.dataset.currency + ' ' + (value < 0n ? '-' : '') + whole + (precision ? '.' + digits.slice(-precision) : '');
    }
    function update() {
        let subtotal = 0n;
        let total = 0n;
        let valid = true;
        for (const input of inputs) {
            const value = minor(input);
            if (value === null) {valid = false; continue;}
            if (input.hasAttribute('data-line-amount')) subtotal += value;
            total += input.dataset.summaryAmount === 'discount' ? -value : value;
        }
        document.getElementById('invoiceSubtotal').textContent = valid ? money(subtotal) : 'Enter valid amounts';
        valid = valid && minor(document.getElementById('invoice-total')) !== null;
        const difference = total - (minor(document.getElementById('invoice-total')) ?? 0n);
        const stale = form.dataset.stale === '1';
        const balanced = valid && difference === 0n && !stale;
        const status = document.getElementById('invoiceBalance');
        if (!stale) status.textContent = !valid ? 'Enter valid amounts before saving.' : difference !== 0n ? 'Adjust the breakdown to match the invoice total. Difference: ' + money(difference) : 'Amounts match the invoice total.';
        status.classList.toggle('balance-warning', !balanced);
        form.querySelectorAll('[data-requires-balance]').forEach(button => {button.disabled = !balanced;});
    }
    inputs.forEach(input => input.addEventListener('input', update));
    document.getElementById('invoice-total').addEventListener('input', update);
    const terms = document.getElementById('invoice-terms');
    const templates = JSON.parse(document.getElementById('invoiceTermsData').textContent);
    const radios = [...form.querySelectorAll('input[name="invoice[terms_template]"]')];
    let selected = radios.find(radio => radio.checked)?.value || 'custom';
    let applied = Object.values(templates).includes(terms.value) ? terms.value : '';
    radios.forEach(radio => radio.addEventListener('change', () => {
        if (!radio.checked) return;
        if (radio.value !== 'custom') {
            if (terms.value !== applied && terms.value.trim() && !window.confirm('Replace the current invoice terms with this template?')) {
                radios.find(option => option.value === selected).checked = true;
                return;
            }
            terms.value = templates[radio.value];
            applied = terms.value;
        }
        selected = radio.value;
    }));
    update();
})();
