function loadProducts() {
    const search = document.getElementById('searchName');
    const category = document.getElementById('filterCategory');
    const stock = document.getElementById('filterStock');
    const minPrice = document.getElementById('priceMin');
    const maxPrice = document.getElementById('priceMax');
    const tbody = document.getElementById('productTableBody');

    if (!tbody) return;

    const formData = new FormData();

    formData.append('search', search ? search.value : '');
    formData.append('category', category ? category.value : '');
    formData.append('stock_status', stock ? stock.value : '');
    formData.append('min_price', minPrice ? minPrice.value : '');
    formData.append('max_price', maxPrice ? maxPrice.value : '');

    // Keep the current page parameter if another script defines it.
    if (typeof window.currentPage !== 'undefined') {
        formData.append('page', window.currentPage);
    }

    fetch('ajax/get_products.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        if (!response.ok) {
            throw new Error(
                'Network response was not OK (' + response.status + ')'
            );
        }

        return response.text();
    })
    .then(html => {
        tbody.innerHTML = html;

        const totalRecords = document.getElementById('totalRecords');
        const recordCount = document.getElementById('recordCount');

        if (recordCount) {
            const count = totalRecords
                ? parseInt(totalRecords.value, 10) || 0
                : tbody.querySelectorAll('tr').length;

            recordCount.textContent = count === 1
                ? 'Showing 1 product'
                : 'Showing ' + count + ' products';
        }

        if (totalRecords) {
            totalRecords.remove();
        }
    })
    .catch(error => {
        console.error('AJAX Error:', error);
    });
}


document.addEventListener('DOMContentLoaded', function () {

    let searchTimer;

    const search = document.getElementById('searchName');
    const category = document.getElementById('filterCategory');
    const stock = document.getElementById('filterStock');
    const minPrice = document.getElementById('priceMin');
    const maxPrice = document.getElementById('priceMax');
    const reset = document.getElementById('resetFilters');
    const form = document.getElementById('filterForm');


    // Product name search
    if (search) {
        search.addEventListener('input', function () {
            clearTimeout(searchTimer);

            searchTimer = setTimeout(function () {
                loadProducts();
            }, 400);
        });
    }


    // Category filter
    if (category) {
        category.addEventListener('change', loadProducts);
    }


    // Stock filter
    if (stock) {
        stock.addEventListener('change', loadProducts);
    }


    // Minimum price filter
    if (minPrice) {
        minPrice.addEventListener('input', loadProducts);
    }


    // Maximum price filter
    if (maxPrice) {
        maxPrice.addEventListener('input', loadProducts);
    }


    // Reset all filters
    if (reset && form) {
        reset.addEventListener('click', function () {
            form.reset();
            loadProducts();
        });
    }

});