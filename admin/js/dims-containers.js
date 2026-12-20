/* Container numbers remain free text; DIMS suggestions never restrict saving. */
document.querySelectorAll('[data-dims-container-picker]').forEach(input => {
    const wrapper = document.createElement('div');
    wrapper.className = 'dims-container-picker';
    const suggestions = document.createElement('div');
    suggestions.id = input.id + '-dims-containers';
    suggestions.className = 'dims-container-options';
    suggestions.setAttribute('role', 'listbox');
    suggestions.setAttribute('aria-label', 'DIMS containers');
    suggestions.hidden = true;
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', suggestions.id);
    input.setAttribute('aria-expanded', 'false');
    input.before(wrapper);
    wrapper.append(input, suggestions);
    const details = document.createElement('p');
    details.id = input.id + '-dims-details';
    details.className = 'field-description';
    const message = document.createElement('p');
    message.id = input.id + '-dims-status';
    message.className = 'field-description';
    message.setAttribute('role', 'status');
    input.setAttribute('aria-describedby', [input.getAttribute('aria-describedby'), details.id, message.id].filter(Boolean).join(' '));
    wrapper.after(details, message);

    let containers = [];
    let timer;
    let controller;
    let revision = 0;
    let activeIndex = -1;
    let touchGesture = null;

    function setOpen(open) {
        suggestions.hidden = !open;
        input.setAttribute('aria-expanded', String(open));
        input.removeAttribute('aria-activedescendant');
        activeIndex = -1;
        Array.from(suggestions.children).forEach(option => option.setAttribute('aria-selected', 'false'));
    }

    function selectContainer(container) {
        cancelSearch();
        input.value = container.container_number;
        showDetails(container);
        message.textContent = '';
        setOpen(false);
    }

    function showDetails(container) {
        details.textContent = container ? [
            container.container_number,
            container.container_type && 'Type: ' + container.container_type,
            container.container_code && 'Code: ' + container.container_code,
            container.status && 'Status: ' + container.status.replaceAll('_', ' '),
            'Origin: ' + ([container.origin_country, container.origin_port].filter(Boolean).join(' / ') || container.country_port_origin || 'Not specified'),
            container.order_date && 'Ordered: ' + container.order_date,
            container.ship_date && 'Shipped: ' + container.ship_date,
            container.eta && 'ETA: ' + container.eta
        ].filter(Boolean).join(' · ') : '';
    }

    function cancelSearch() {
        touchGesture = null;
        revision++;
        clearTimeout(timer);
        if (controller) controller.abort();
    }

    function finishTouch(event, cancelled) {
        if (!touchGesture || touchGesture.pointerId !== event.pointerId) return;
        const gesture = touchGesture;
        touchGesture = null;
        if (!cancelled && !gesture.moved && Math.hypot(event.clientX - gesture.x, event.clientY - gesture.y) <= 10) {
            selectContainer(gesture.container);
        } else if (gesture.blurred) {
            cancelSearch();
            setOpen(false);
            message.textContent = '';
        }
    }

    async function search(requestRevision) {
        controller = new AbortController();
        message.textContent = 'Looking up DIMS containers…';
        try {
            const response = await fetch('/admin/api/dims-containers.php?' + new URLSearchParams({q: input.value.trim(), limit: '50'}), {
                signal: controller.signal,
                headers: {'Accept': 'application/json'}
            });
            const result = await response.json();
            if (requestRevision !== revision) return;
            if (!response.ok || result.success !== true || !Array.isArray(result.data)) throw new Error('Lookup failed');
            containers = result.data;
            suggestions.replaceChildren(...containers.map((container, index) => {
                const option = document.createElement('div');
                option.id = suggestions.id + '-' + index;
                option.className = 'dims-container-option';
                option.setAttribute('role', 'option');
                const number = document.createElement('span');
                number.className = 'dims-container-number';
                number.textContent = container.container_number;
                const origin = document.createElement('span');
                origin.className = 'dims-container-origin';
                origin.textContent = [container.origin_country, container.origin_port].filter(Boolean).join(' / ') || container.country_port_origin || 'Origin not specified';
                const status = document.createElement('span');
                status.className = 'dims-container-status';
                status.setAttribute('data-status', container.status || 'unknown');
                status.textContent = (container.status || 'unknown').replaceAll('_', ' ');
                option.append(number, origin, status);
                option.addEventListener('pointerdown', event => {
                    event.preventDefault();
                    if (event.pointerType !== 'touch' && event.pointerType !== 'pen') return;
                    touchGesture = {pointerId: event.pointerId, x: event.clientX, y: event.clientY, container, moved: false, blurred: false};
                    if (option.setPointerCapture) option.setPointerCapture(event.pointerId);
                });
                option.addEventListener('pointermove', event => {
                    if (touchGesture && touchGesture.pointerId === event.pointerId
                        && Math.hypot(event.clientX - touchGesture.x, event.clientY - touchGesture.y) > 10) touchGesture.moved = true;
                });
                option.addEventListener('pointerup', event => finishTouch(event, false));
                option.addEventListener('pointercancel', event => finishTouch(event, true));
                option.addEventListener('lostpointercapture', event => finishTouch(event, true));
                option.addEventListener('click', () => selectContainer(container));
                return option;
            }));
            setOpen(containers.length > 0);
            showDetails(containers.find(container => container.container_number === input.value.trim()));
            message.textContent = containers.length
                ? 'Select a DIMS container or enter a number manually.'
                : 'No matching DIMS containers. You can enter a number manually.';
        } catch (error) {
            if (requestRevision !== revision || error.name === 'AbortError') return;
            containers = [];
            suggestions.replaceChildren();
            setOpen(false);
            message.textContent = 'Container lookup is unavailable. You can enter a number manually.';
        }
    }

    input.addEventListener('input', () => {
        cancelSearch();
        const selected = containers.find(container => container.container_number === input.value.trim());
        showDetails(selected);
        message.textContent = '';
        setOpen(false);
        if (!selected) {
            suggestions.replaceChildren();
            timer = setTimeout(() => search(revision), 250);
        }
    });
    input.addEventListener('focus', () => {
        cancelSearch();
        search(revision);
    });
    input.addEventListener('blur', () => {
        if (touchGesture) { touchGesture.blurred = true; return; }
        cancelSearch();
        setOpen(false);
        message.textContent = '';
    });
    input.addEventListener('keydown', event => {
        if (event.key === 'Escape' || event.key === 'Tab') {
            cancelSearch();
            setOpen(false);
            return;
        }
        if (event.key === 'Enter' && !suggestions.hidden && activeIndex >= 0) {
            event.preventDefault();
            selectContainer(containers[activeIndex]);
            return;
        }
        if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
        if (!suggestions.children.length) return;
        event.preventDefault();
        if (suggestions.hidden) setOpen(true);
        activeIndex = event.key === 'ArrowDown'
            ? (activeIndex + 1) % containers.length
            : (activeIndex <= 0 ? containers.length - 1 : activeIndex - 1);
        Array.from(suggestions.children).forEach((option, index) => option.setAttribute('aria-selected', String(index === activeIndex)));
        input.setAttribute('aria-activedescendant', suggestions.children[activeIndex].id);
        suggestions.children[activeIndex].scrollIntoView({block: 'nearest'});
    });
    if (input.form) input.form.addEventListener('reset', () => {
        cancelSearch();
        containers = [];
        suggestions.replaceChildren();
        setOpen(false);
        showDetails(null);
        message.textContent = '';
    });
});
