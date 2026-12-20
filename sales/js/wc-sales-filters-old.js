function loadProducts() {

    const formData = new FormData();

    formData.append('search', document.getElementById('searchName').value);
    formData.append('category', document.getElementById('filterCategory').value);
    formData.append('stock_status', document.getElementById('filterStock').value);
    formData.append('min_price', document.getElementById('priceMin').value);
    formData.append('max_price', document.getElementById('priceMax').value);

    fetch('ajax/get_products.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {

        if (!response.ok) {
            throw new Error('Network response was not OK');
        }

        return response.text();

    })
    .then(html => {

        //document.getElementById('productTableBody').innerHTML = html;

        document.getElementById('productTableBody').innerHTML = html;

		// Update record count
		const totalRecords = document.getElementById('totalRecords');

		if (totalRecords) {

		    const count = parseInt(totalRecords.value);

		    document.getElementById('recordCount').textContent =
		        count === 1
		            ? 'Showing 1 product'
		            : 'Showing ' + count + ' products';

		    totalRecords.remove();

		} else {

		    document.getElementById('recordCount').textContent = 'Showing 0 products';

		}

    })
    .catch(error => {

        console.error('AJAX Error:', error);

    });

    formData.append('page', currentPage);

}

document.addEventListener('DOMContentLoaded', function () {

    let searchTimer;

    // Live Search (Debounced)
    document.getElementById('searchName').addEventListener('keyup', function () {

        clearTimeout(searchTimer);

        searchTimer = setTimeout(loadProducts, 400);

    });

    // Category Filter
    document.getElementById('filterCategory').addEventListener('change', loadProducts);

    // Stock Filter
    document.getElementById('filterStock').addEventListener('change', loadProducts);

    // Price Filters
    document.getElementById('priceMin').addEventListener('input', loadProducts);
    document.getElementById('priceMax').addEventListener('input', loadProducts);


    // Reset Filters button
    document.getElementById('resetFilters').addEventListener('click', function () {

	    // document.getElementById('searchName').value = '';
	    // document.getElementById('filterCategory').value = '';
	    // document.getElementById('filterStock').value = '';
	    // document.getElementById('priceMin').value = '';
	    // document.getElementById('priceMax').value = '';
	    document.getElementById('filterForm').reset();

	    loadProducts();

	});

});