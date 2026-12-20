function loadProducts() {

    const formData = new FormData();

    formData.append(
        'product_group',
        new URLSearchParams(window.location.search).get('product_group') || 'slab-products'
    );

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

        document.getElementById('productTableBody').innerHTML = html;

        const totalRecords = document.getElementById('totalRecords');

        if (totalRecords) {

            const count = parseInt(totalRecords.value);

            document.getElementById('recordCount').textContent =
                count === 1
                    ? 'Showing 1 product'
                    : 'Showing ' + count + ' products';

            totalRecords.remove();

        } else {

            document.getElementById('recordCount').textContent =
                'Showing 0 products';

        }

    })
    .catch(error => {

        console.error('AJAX Error:', error);

    });
}


/*
|--------------------------------------------------------------------------
| DOM Ready
|--------------------------------------------------------------------------
*/

document.addEventListener(
    'DOMContentLoaded',
    function () {

        let searchTimer;


        /*
         * Search
         */
        const searchName =
            document.getElementById(
                'searchName'
            );


        if (searchName) {

            searchName.addEventListener(
                'keyup',
                function () {

                    clearTimeout(
                        searchTimer
                    );


                    searchTimer =
                        setTimeout(
                            loadProducts,
                            400
                        );
                }
            );
        }


        /*
         * Category
         */
        const filterCategory =
            document.getElementById(
                'filterCategory'
            );


        if (filterCategory) {

            filterCategory.addEventListener(
                'change',
                loadProducts
            );
        }


        /*
         * Stock
         */
        const filterStock =
            document.getElementById(
                'filterStock'
            );


        if (filterStock) {

            filterStock.addEventListener(
                'change',
                loadProducts
            );
        }


        /*
         * Price Min
         */
        const priceMin =
            document.getElementById(
                'priceMin'
            );


        if (priceMin) {

            priceMin.addEventListener(
                'input',
                loadProducts
            );
        }


        /*
         * Price Max
         */
        const priceMax =
            document.getElementById(
                'priceMax'
            );


        if (priceMax) {

            priceMax.addEventListener(
                'input',
                loadProducts
            );
        }


        /*
         * Reset
         */
        const resetFilters =
            document.getElementById(
                'resetFilters'
            );


        if (resetFilters) {

            resetFilters.addEventListener(
                'click',
                function () {

                    const form =
                        document.getElementById(
                            'filterForm'
                        );


                    if (form) {

                        form.reset();
                    }


                    /*
                     * Important:
                     * Make sure parent tab remains.
                     */
                    const productGroup =
                        document.getElementById(
                            'productGroup'
                        );


                    if (productGroup) {

                        /*
                         * Form reset restores the
                         * original hidden value.
                         * Nothing else required.
                         */
                    }


                    loadProducts();
                }
            );
        }

    }
);