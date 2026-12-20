// Lead Filters and Sorting

(function() {
    'use strict';

    const filterContainer = document.querySelector('.filters-container');
    const tableBody = document.querySelector('table tbody');
    const recordCount = document.getElementById('recordCount');

    if (!filterContainer || !tableBody) return;

    // Get all filter elements
    const searchInput = document.getElementById('searchLeads');
    const customerTypeSelect = document.getElementById('filterCustomerType');
    const emailVerifiedCheckbox = document.getElementById('filterEmailVerified');
    const phoneVerifiedCheckbox = document.getElementById('filterPhoneVerified');
    const tradeStatusSelect = document.getElementById('filterTradeStatus');
    const dateFromInput = document.getElementById('dateFrom');
    const dateToInput = document.getElementById('dateTo');
    const clearButton = document.querySelector('.btn-clear-filters');

    // Stat card elements
    const statElements = {
        total: document.querySelector('[data-stat="total-leads"]'),
        email_verified: document.querySelector('[data-stat="email-verified"]'),
        phone_verified: document.querySelector('[data-stat="phone-verified"]'),
        homeowners: document.querySelector('[data-stat="homeowners"]'),
        trade_professionals: document.querySelector('[data-stat="trade-professionals"]'),
        pending_trade_approval: document.querySelector('[data-stat="pending-trade-approval"]')
    };

    let sortColumn = 'created_at';
    let sortDirection = 'DESC';

    // Initialize
    function init() {
        // Attach event listeners
        if (searchInput) searchInput.addEventListener('input', debounce(applyFilters, 300));
        if (customerTypeSelect) customerTypeSelect.addEventListener('change', applyFilters);
        if (emailVerifiedCheckbox) emailVerifiedCheckbox.addEventListener('change', applyFilters);
        if (phoneVerifiedCheckbox) phoneVerifiedCheckbox.addEventListener('change', applyFilters);
        if (tradeStatusSelect) tradeStatusSelect.addEventListener('change', applyFilters);
        if (dateFromInput) dateFromInput.addEventListener('change', applyFilters);
        if (dateToInput) dateToInput.addEventListener('change', applyFilters);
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
            customer_type: customerTypeSelect ? customerTypeSelect.value : '',
            trade_status: tradeStatusSelect ? tradeStatusSelect.value : '',
            email_verified: emailVerifiedCheckbox && emailVerifiedCheckbox.checked ? '1' : '0',
            phone_verified: phoneVerifiedCheckbox && phoneVerifiedCheckbox.checked ? '1' : '0',
            date_from: dateFromInput ? dateFromInput.value : '',
            date_to: dateToInput ? dateToInput.value : '',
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

        fetch(`/api/lead-filter-api.php?${queryString}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    renderLeads(data.leads);
                    updateRecordCount(data.count);
                    updateStatistics(data.statistics);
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

    // Render leads in table
    function renderLeads(leads) {
        if (leads.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="9" style="text-align: center; padding: 30px; color: #999;">No leads found matching your filters.</td></tr>';
            return;
        }

        tableBody.innerHTML = leads.map(lead => {
            const statusClass = lead.verification_status === 'approved' ? 'approved' :
                               lead.verification_status === 'rejected' ? 'rejected' : 'pending';

            return `
            <tr>
                <td><strong>${escapeHtml(lead.name)}</strong></td>
                <td>${escapeHtml(lead.email || '-')}</td>
                <td>${escapeHtml(lead.phone || '-')}</td>
                <td>
                    ${(() => {
                        const displayType = lead.customer_type || lead.role || lead.profession;
                        const isTrade = lead.customer_type === 'trade' || ['designer', 'builder', 'fabricator'].includes(lead.role) || lead.profession;
                        return `<span class="badge" style="background: ${isTrade ? '#b3d9ff' : '#d4edda'}; color: ${isTrade ? '#003f87' : '#155724'}; padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">
                            ${escapeHtml(displayType ? displayType.toUpperCase() : 'N/A')}
                        </span>`;
                    })()}
                </td>
                <td>${escapeHtml(lead.profession || lead.city || '-')}</td>
                <td>${escapeHtml(lead.company_name || '-')}</td>
                <td>
                    <div class="verification-status">
                        ${lead.email_verified ? '<span class="badge verified" style="background: #d4edda; color: #155724; padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: 600;">✓ Email</span>' : ''}
                        ${lead.phone_verified ? '<span class="badge verified" style="background: #d4edda; color: #155724; padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: 600; margin-left: 4px;">✓ Phone</span>' : ''}
                        ${!lead.email_verified && !lead.phone_verified ? '<span style="color: #999; font-size: 0.8rem;">Pending</span>' : ''}
                    </div>
                </td>
                <td>
                    ${lead.customer_type === 'trade' ? `
                        <span class="verification-badge ${statusClass}" style="padding: 4px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: 600; text-transform: uppercase; background: ${
                            statusClass === 'approved' ? '#d4edda' :
                            statusClass === 'rejected' ? '#f8d7da' : '#fff3cd'
                        }; color: ${
                            statusClass === 'approved' ? '#155724' :
                            statusClass === 'rejected' ? '#721c24' : '#856404'
                        };">
                            ${statusClass === 'approved' ? 'APPROVED' : statusClass === 'rejected' ? 'REJECTED' : 'PENDING REVIEW'}
                        </span>
                    ` : '<span style="color: #999;">—</span>'}
                </td>
                <td>
                    ${lead.customer_type === 'trade' ? `
                        <div class="action-buttons" style="display: flex; gap: 8px; margin-top: 10px;">
                            ${lead.verification_status === 'pending_admin' || lead.verification_status === null ? `
                                <button class="btn-edit" data-lead='${JSON.stringify({id: lead.id, name: lead.name, email: lead.email, phone: lead.phone, customer_type: lead.customer_type, profession: lead.profession || '', company_name: lead.company_name || '', city: lead.city || '', state: lead.state || '', zip_code: lead.zip_code || '', fabricator: lead.fabricator || '', project_type: lead.project_type || '', timeline: lead.timeline || '', looking_for_supplier: lead.looking_for_supplier || '', project_description: lead.project_description || ''})}' onclick="showEditModal(JSON.parse(this.dataset.lead))" style="padding: 6px 12px; background: #0c5a7a; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Edit</button>
                                <button class="btn-approve" onclick="approveTrade({'id': ${lead.id}, 'name': '${escapeHtml(lead.name)}', 'email': '${escapeHtml(lead.email)}'})" style="padding: 6px 12px; background: #4caf50; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Approve</button>
                                <button class="btn-reject" onclick="showRejectModal({'id': ${lead.id}, 'name': '${escapeHtml(lead.name)}'})" style="padding: 6px 12px; background: #f44336; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Reject</button>
                                <button class="btn-delete" onclick="showDeleteModal({'id': ${lead.id}, 'name': '${escapeHtml(lead.name)}', 'email': '${escapeHtml(lead.email)}'})" style="padding: 6px 12px; background: #9e9e9e; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Delete</button>
                            ` : lead.verification_status === 'approved' ? `
                                <button class="btn-edit" data-lead='${JSON.stringify({id: lead.id, name: lead.name, email: lead.email, phone: lead.phone, customer_type: lead.customer_type, profession: lead.profession || '', company_name: lead.company_name || '', city: lead.city || '', state: lead.state || '', zip_code: lead.zip_code || '', fabricator: lead.fabricator || '', project_type: lead.project_type || '', timeline: lead.timeline || '', looking_for_supplier: lead.looking_for_supplier || '', project_description: lead.project_description || ''})}' onclick="showEditModal(JSON.parse(this.dataset.lead))" style="padding: 6px 12px; background: #0c5a7a; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Edit</button>
                                <button class="btn-approve" onclick="resendToken({'id': ${lead.id}, 'name': '${escapeHtml(lead.name)}', 'email': '${escapeHtml(lead.email)}'})" style="padding: 6px 12px; background: #4caf50; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Resend Token</button>
                                <button class="btn-delete" onclick="showDeleteModal({'id': ${lead.id}, 'name': '${escapeHtml(lead.name)}', 'email': '${escapeHtml(lead.email)}'})" style="padding: 6px 12px; background: #9e9e9e; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Delete</button>
                            ` : `
                                <button class="btn-edit" data-lead='${JSON.stringify({id: lead.id, name: lead.name, email: lead.email, phone: lead.phone, customer_type: lead.customer_type, profession: lead.profession || '', company_name: lead.company_name || '', city: lead.city || '', state: lead.state || '', zip_code: lead.zip_code || '', fabricator: lead.fabricator || '', project_type: lead.project_type || '', timeline: lead.timeline || '', looking_for_supplier: lead.looking_for_supplier || '', project_description: lead.project_description || ''})}' onclick="showEditModal(JSON.parse(this.dataset.lead))" style="padding: 6px 12px; background: #0c5a7a; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Edit</button>
                                <button class="btn-delete" onclick="showDeleteModal({'id': ${lead.id}, 'name': '${escapeHtml(lead.name)}', 'email': '${escapeHtml(lead.email)}'})" style="padding: 6px 12px; background: #9e9e9e; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Delete</button>
                            `}
                        </div>
                    ` : `
                        <div class="action-buttons" style="display: flex; gap: 8px; margin-top: 10px;">
                            <button class="btn-edit" data-lead='${JSON.stringify({id: lead.id, name: lead.name, email: lead.email, phone: lead.phone, customer_type: lead.customer_type, profession: lead.profession || '', company_name: lead.company_name || '', city: lead.city || '', state: lead.state || '', zip_code: lead.zip_code || '', fabricator: lead.fabricator || '', project_type: lead.project_type || '', timeline: lead.timeline || '', looking_for_supplier: lead.looking_for_supplier || '', project_description: lead.project_description || ''})}' onclick="showEditModal(JSON.parse(this.dataset.lead))" style="padding: 6px 12px; background: #0c5a7a; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Edit</button>
                            <button class="btn-delete" onclick="showDeleteModal({'id': ${lead.id}, 'name': '${escapeHtml(lead.name)}', 'email': '${escapeHtml(lead.email)}'})" style="padding: 6px 12px; background: #9e9e9e; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.8rem; font-weight: 600; text-transform: uppercase;">Delete</button>
                        </div>
                    `}
                </td>
                <td>${formatDate(lead.created_at)}</td>
            </tr>
            `;
        }).join('');
    }

    // Update record count display
    function updateRecordCount(count) {
        if (recordCount) {
            // Fetch total count for comparison
            const params = { sort_column: 'created_at', sort_direction: 'DESC' };
            const queryString = new URLSearchParams(params).toString();

            fetch(`/api/lead-filter-api.php?${queryString}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        recordCount.innerHTML = `Showing <strong>${count}</strong> of <strong>${data.count}</strong> leads`;
                    }
                })
                .catch(error => console.error('Error fetching total count:', error));
        }
    }

    // Update statistics display
    function updateStatistics(stats) {
        if (statElements.total) {
            const valueEl = statElements.total.querySelector('.stat-value');
            if (valueEl) valueEl.innerHTML = stats.total_leads;
        }
        if (statElements.email_verified) {
            const valueEl = statElements.email_verified.querySelector('.stat-value');
            if (valueEl) valueEl.innerHTML = stats.email_verified;
        }
        if (statElements.phone_verified) {
            const valueEl = statElements.phone_verified.querySelector('.stat-value');
            if (valueEl) valueEl.innerHTML = stats.phone_verified;
        }
        if (statElements.homeowners) {
            const valueEl = statElements.homeowners.querySelector('.stat-value');
            if (valueEl) valueEl.innerHTML = stats.homeowners;
        }
        if (statElements.trade_professionals) {
            const valueEl = statElements.trade_professionals.querySelector('.stat-value');
            if (valueEl) valueEl.innerHTML = stats.trade_professionals;
        }
        if (statElements.pending_trade_approval) {
            const valueEl = statElements.pending_trade_approval.querySelector('.stat-value');
            if (valueEl) valueEl.innerHTML = stats.pending_trade_approval;
        }
    }

    // Clear all filters
    function clearFilters() {
        if (searchInput) searchInput.value = '';
        if (customerTypeSelect) customerTypeSelect.value = '';
        if (emailVerifiedCheckbox) emailVerifiedCheckbox.checked = false;
        if (phoneVerifiedCheckbox) phoneVerifiedCheckbox.checked = false;
        if (tradeStatusSelect) tradeStatusSelect.value = '';
        if (dateFromInput) dateFromInput.value = '';
        if (dateToInput) dateToInput.value = '';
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
                });

                this.classList.add(sortDirection === 'ASC' ? 'sort-asc' : 'sort-desc');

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
