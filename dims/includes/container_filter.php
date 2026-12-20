<?php

/** Return all freight containers available to the shared filter. */
function dimsGetContainerFilterOptions($conn) {
    $result = $conn->query("SELECT id, container_number FROM shipping_freight ORDER BY container_number");
    $containers = [];
    while ($container = $result->fetch_assoc()) {
        $container['id'] = (int) $container['id'];
        $containers[] = $container;
    }

    return $containers;
}

/** Return the selected filter option when the submitted container ID is valid. */
function dimsFindContainerFilterOption($containers, $containerId) {
    foreach ($containers as $container) {
        if ($container['id'] === $containerId) return $container;
    }

    return null;
}

/** Render the shared type-to-search, single-select container filter. */
function dimsRenderContainerFilter($containers, $selectedContainer, $inputId) {
    static $assetsRendered = false;
    ?>
    <div class="container-filter" data-container-filter>
        <label for="<?php echo htmlspecialchars($inputId, ENT_QUOTES, 'UTF-8'); ?>">Container ID / Number</label>
        <div class="container-filter-control">
            <input type="search"
                   id="<?php echo htmlspecialchars($inputId, ENT_QUOTES, 'UTF-8'); ?>"
                   class="container-filter-search"
                   value="<?php echo htmlspecialchars((string) ($selectedContainer['container_number'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                   placeholder="Type a container ID or number..."
                   autocomplete="off"
                   aria-autocomplete="list"
                   aria-expanded="false">
            <input type="hidden" name="container_id" value="<?php echo isset($selectedContainer['id']) ? (int) $selectedContainer['id'] : ''; ?>" data-container-filter-value>
            <div class="container-filter-options" role="listbox" data-container-filter-options hidden>
                <?php foreach ($containers as $container): ?>
                    <button type="button"
                            class="container-filter-option"
                            role="option"
                            data-container-id="<?php echo $container['id']; ?>"
                            data-container-number="<?php echo htmlspecialchars($container['container_number'], ENT_QUOTES, 'UTF-8'); ?>">
                        <span><?php echo htmlspecialchars($container['container_number'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <small>ID #<?php echo $container['id']; ?></small>
                    </button>
                <?php endforeach; ?>
                <span class="container-filter-empty" data-container-filter-empty hidden>No matching containers</span>
            </div>
        </div>
    </div>
    <?php if (!$assetsRendered):
        $assetsRendered = true;
    ?>
        <style>
            .container-filter { position: relative; width: 100%; }
            .container-filter label {
                display: block;
                margin-bottom: 8px;
                color: #333;
                font-size: 14px;
                font-weight: 600;
            }
            .container-filter-control { position: relative; }
            .container-filter-search {
                width: 100%;
                min-width: 180px;
                padding: 10px 12px;
                border: 1px solid #ddd;
                border-radius: 6px;
                background: #fff;
                color: #333;
                font-size: 14px;
            }
            .container-filter-search:focus {
                outline: none;
                border-color: #d4af37;
                box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.12);
            }
            .container-filter-options {
                position: absolute;
                top: calc(100% + 4px);
                left: 0;
                right: 0;
                z-index: 1100;
                max-height: 260px;
                overflow-y: auto;
                background: #fff;
                border: 1px solid #d7d7d7;
                border-radius: 6px;
                box-shadow: 0 8px 20px rgba(0, 0, 0, 0.18);
            }
            .container-filter-option {
                display: flex;
                justify-content: space-between;
                gap: 12px;
                width: 100%;
                padding: 10px 12px;
                border: 0;
                border-bottom: 1px solid #eee;
                background: #fff;
                color: #333;
                cursor: pointer;
                text-align: left;
            }
            .container-filter-option:last-of-type { border-bottom: 0; }
            .container-filter-option[hidden],
            .container-filter-empty[hidden] { display: none; }
            .container-filter-option:hover,
            .container-filter-option.active { background: #f6edcf; }
            .container-filter-option small { color: #777; white-space: nowrap; }
            .container-filter-empty { display: block; padding: 12px; color: #777; }
        </style>
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                document.querySelectorAll('[data-container-filter]').forEach(filter => {
                    const search = filter.querySelector('.container-filter-search');
                    const value = filter.querySelector('[data-container-filter-value]');
                    const dropdown = filter.querySelector('[data-container-filter-options]');
                    const empty = filter.querySelector('[data-container-filter-empty]');
                    const options = [...filter.querySelectorAll('.container-filter-option')];
                    let activeIndex = -1;

                    const visibleOptions = () => options.filter(option => !option.hidden);
                    const closeDropdown = () => {
                        dropdown.hidden = true;
                        search.setAttribute('aria-expanded', 'false');
                        activeIndex = -1;
                        options.forEach(option => option.classList.remove('active'));
                    };
                    const openDropdown = () => {
                        dropdown.hidden = false;
                        search.setAttribute('aria-expanded', 'true');
                    };
                    const selectOption = option => {
                        search.value = option.dataset.containerNumber;
                        value.value = option.dataset.containerId;
                        search.setCustomValidity('');
                        closeDropdown();
                    };
                    const filterOptions = () => {
                        const term = search.value.trim().toLowerCase();
                        let exactOption = null;
                        options.forEach(option => {
                            const id = option.dataset.containerId;
                            const number = option.dataset.containerNumber.toLowerCase();
                            option.hidden = term !== '' && !id.includes(term) && !number.includes(term);
                            if (term === id.toLowerCase() || term === number) exactOption = option;
                        });
                        value.value = exactOption ? exactOption.dataset.containerId : '';
                        empty.hidden = visibleOptions().length > 0;
                        activeIndex = -1;
                        options.forEach(option => option.classList.remove('active'));
                        openDropdown();
                    };

                    search.addEventListener('focus', filterOptions);
                    search.addEventListener('input', () => {
                        search.setCustomValidity('');
                        filterOptions();
                    });
                    options.forEach(option => option.addEventListener('click', () => selectOption(option)));
                    search.addEventListener('keydown', event => {
                        const visible = visibleOptions();
                        if (event.key === 'Escape') {
                            closeDropdown();
                            return;
                        }
                        if (!['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key) || visible.length === 0) return;
                        if (event.key === 'Enter' && activeIndex < 0) return;
                        event.preventDefault();
                        if (event.key === 'ArrowDown') activeIndex = (activeIndex + 1) % visible.length;
                        if (event.key === 'ArrowUp') activeIndex = (activeIndex - 1 + visible.length) % visible.length;
                        if (event.key === 'Enter') {
                            selectOption(visible[activeIndex]);
                            return;
                        }
                        options.forEach(option => option.classList.remove('active'));
                        visible[activeIndex].classList.add('active');
                        visible[activeIndex].scrollIntoView({ block: 'nearest' });
                    });
                    search.form?.addEventListener('submit', event => {
                        if (search.value.trim() === '') {
                            value.value = '';
                            return;
                        }
                        if (value.value === '') {
                            event.preventDefault();
                            search.setCustomValidity('Select a container from the dropdown.');
                            search.reportValidity();
                        }
                    });
                    document.addEventListener('click', event => {
                        if (!filter.contains(event.target)) closeDropdown();
                    });
                });
            });
        </script>
    <?php endif;
}

