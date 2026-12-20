// Countertop Filters and Sorting

(function() {
    'use strict';

    const filterContainer = document.querySelector('.filters-container');
    const tableBody = document.querySelector('table tbody');
    const recordCount = document.getElementById('recordCount');

    if (!filterContainer || !tableBody) return;

    // Get all filter elements
    const searchInput = document.getElementById('searchName');
    const categorySelect = document.getElementById('filterCategory');
    const stockSelect = document.getElementById('filterStock');
    const priceMinInput = document.getElementById('priceMin');
    const priceMaxInput = document.getElementById('priceMax');
    const clearButton = document.querySelector('.btn-clear-filters');

    // Store original table data
    let allCountertops = [];
    let sortColumn = 'created_at';
    let sortDirection = 'DESC';

    // Initialize
    function init() {
        // Attach event listeners
        if (searchInput) searchInput.addEventListener('input', debounce(applyFilters, 300));
        if (categorySelect) categorySelect.addEventListener('change', applyFilters);
        if (stockSelect) stockSelect.addEventListener('change', applyFilters);
        if (priceMinInput) priceMinInput.addEventListener('input', debounce(applyFilters, 300));
        if (priceMaxInput) priceMaxInput.addEventListener('input', debounce(applyFilters, 300));
        if (clearButton) clearButton.addEventListener('click', clearFilters);

        // Make table headers sortable
        attachSortListeners();

        // Load initial data
        applyFilters();
    }

    // Debounce function for search
    function debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    // Get current filter values
    function getFilterParams() {
        return {
            search: searchInput ? searchInput.value : '',
            category: categorySelect ? categorySelect.value : '',
            stock_status: stockSelect ? stockSelect.value : '',
            price_min: priceMinInput ? priceMinInput.value : '',
            price_max: priceMaxInput ? priceMaxInput.value : '',
            sort_column: sortColumn,
            sort_direction: sortDirection
        };
    }

    // Apply filters via AJAX
    function applyFilters() {
        const params = getFilterParams();
        const queryString = new URLSearchParams(params).toString();

        // Show loading state
        filterContainer.classList.add('loading');

        fetch(`/api/countertop-filter-api.php?${queryString}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    renderCountertops(data.countertops);
                    updateRecordCount(data.count);
                } else {
                    console.error('Filter error:', data.message);
                    showError('Error applying filters: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Fetch error:', error);
                showError('Failed to apply filters');
            })
            .finally(() => {
                filterContainer.classList.remove('loading');
            });
    }

    // Render countertops in table
    function renderCountertops(countertops) {
        if (countertops.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="7" style="text-align: center; padding: 30px; color: #999;">No countertops found matching your filters.</td></tr>';
            return;
        }

        tableBody.innerHTML = countertops.map(countertop => {
            let imagePath = countertop.main_image || '';
            // Fix old admin/assets paths to new /assets paths
            imagePath = imagePath.replace('admin/assets', 'assets');
            // Ensure path is absolute
            if (imagePath && !imagePath.startsWith('/')) {
                imagePath = '/' + imagePath;
            }
            return `
            <tr>
                <td>
                    ${imagePath ? `<img src="${escapeHtml(imagePath)}" alt="${escapeHtml(countertop.name)}" class="image-thumb">` : '<span style="color: #999;">No image</span>'}
                </td>
                <td>${escapeHtml(countertop.name)}</td>
                <td><span class="category-badge">${escapeHtml(countertop.category || '-')}</span></td>
                <td>$${parseFloat(countertop.price || 0).toFixed(2)}</td>
                <td>
                    <span class="stock-badge ${countertop.in_stock ? 'in-stock' : 'out-of-stock'}">
                        ${countertop.in_stock ? 'IN STOCK' : 'OUT OF STOCK'}
                    </span>
                </td>
                <td>
                    <span class="hidden-badge ${countertop.is_hidden ? 'hidden' : 'visible'}">
                        ${countertop.is_hidden ? 'Hidden' : 'Visible'}
                    </span>
                </td>
                <td>${formatDate(countertop.created_at)}</td>
                <td>
                    <a href="/admin/edit.php?id=${countertop.id}" style="color: #b3a08e; text-decoration: none; margin-right: 10px;">Edit</a>
                    <button onclick="deleteCountertop(${countertop.id})" style="background: none; border: none; color: #f44336; cursor: pointer; text-decoration: underline;">Delete</button>
                </td>
            </tr>
        `;
        }).join('');
    }

    // Update record count display
    function updateRecordCount(count) {
        const total = getTotalCount();
        if (recordCount) {
            recordCount.innerHTML = `Showing <strong>${count}</strong> of <strong>${total}</strong> countertops`;
        }
    }

    // Get total countertops count
    function getTotalCount() {
        const params = { sort_column: 'created_at', sort_direction: 'DESC' };
        const queryString = new URLSearchParams(params).toString();

        fetch(`/api/countertop-filter-api.php?${queryString}`)
            .then(response => response.json())
            .then(data => {
                if (data.success && recordCount) {
                    const currentCount = tableBody.querySelectorAll('tr:not([style*="display: none"])').length;
                    recordCount.innerHTML = `Showing <strong>${currentCount}</strong> of <strong>${data.count}</strong> countertops`;
                }
            })
            .catch(error => console.error('Error fetching total count:', error));

        return 'all';
    }

    // Clear all filters
    function clearFilters() {
        if (searchInput) searchInput.value = '';
        if (categorySelect) categorySelect.value = '';
        if (stockSelect) stockSelect.value = '';
        if (priceMinInput) priceMinInput.value = '';
        if (priceMaxInput) priceMaxInput.value = '';
        sortColumn = 'created_at';
        sortDirection = 'DESC';
        applyFilters();
    }

    // Attach sort listeners to table headers
    function attachSortListeners() {
        const headers = document.querySelectorAll('th.sortable');
        headers.forEach(header => {
            header.addEventListener('click', function() {
                const column = this.dataset.sortColumn;

                // Toggle direction if same column clicked
                if (sortColumn === column) {
                    sortDirection = sortDirection === 'ASC' ? 'DESC' : 'ASC';
                } else {
                    sortColumn = column;
                    sortDirection = 'ASC';
                }

                // Update header indicators
                headers.forEach(h => {
                    h.classList.remove('sort-asc', 'sort-desc');
                    const indicator = h.querySelector('.sort-indicator');
                    if (indicator) indicator.remove();
                });

                const indicator = document.createElement('span');
                indicator.className = 'sort-indicator';
                this.classList.add(sortDirection === 'ASC' ? 'sort-asc' : 'sort-desc');
                this.appendChild(indicator);

                // Apply filters with new sort
                applyFilters();
            });
        });
    }

    // Utility functions
    function escapeHtml(text) {
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, m => map[m]);
    }

    function formatDate(dateString) {
        const date = new Date(dateString);
        return date.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
    }

    function showError(message) {
        const errorDiv = document.createElement('div');
        errorDiv.style.cssText = 'padding: 10px; background: #f8d7da; color: #721c24; border-radius: 4px; margin-bottom: 10px; border: 1px solid #f5c6cb;';
        errorDiv.textContent = message;
        filterContainer.insertBefore(errorDiv, filterContainer.firstChild);
        setTimeout(() => errorDiv.remove(), 5000);
    }

    // Make deleteCountertop globally available
    window.deleteCountertop = function(id) {
        if (!confirm('Are you sure you want to delete this countertop?')) return;

        fetch(`/admin/edit.php?action=delete&id=${id}`, { method: 'GET' })
            .then(() => {
                applyFilters();
            })
            .catch(error => {
                console.error('Delete error:', error);
                showError('Failed to delete countertop');
            });
    };

    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

// Toggle filter visibility
function toggleFilters(event) {
    event.preventDefault();
    const container = document.getElementById('filtersContainer');
    if (container) {
        container.classList.toggle('collapsed');
        localStorage.setItem('filtersCollapsed', container.classList.contains('collapsed'));
    }
}

// Restore filter state on page load
document.addEventListener('DOMContentLoaded', function() {
    const container = document.getElementById('filtersContainer');
    if (container && localStorage.getItem('filtersCollapsed') === 'true') {
        container.classList.add('collapsed');
    }
});
