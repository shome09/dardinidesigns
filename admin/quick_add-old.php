<?php
/**
 * /admin/quick-add.php
 *
 * WooCommerce Quick Add
 */

require_once 'auth.php';

requireLogin();
handleLogout();

require_once 'wc_admin_config.php';
require_once 'wc_admin_api.php';
require_once 'wc_admin_helpers.php';
echo '<pre>';
print_r($_SESSION);
echo '</pre>'

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Quick Add - Dardini Admin</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background: #f3f2ee;
            color: #303030;
            font-family: Arial, Helvetica, sans-serif;
        }

        button,
        input,
        select {
            font-family: inherit;
        }

        .quick-add-wrapper {
            width: 100%;
            max-width: 920px;
            margin: 0 auto;
            padding: 20px 20px 45px;
        }

        /* -------------------------------------------------------
           Header
        ------------------------------------------------------- */

        .page-header {
            display: flex;
            align-items: center;
            justify-content: space-between;

            padding: 14px 14px;

            background: #ffffff;

            border-radius: 6px;

            box-shadow: 0 2px 8px rgba(0,0,0,0.10);

            margin-bottom: 20px;
        }

        .page-header h1 {
            margin: 0;
            color: #b3a08d;
            font-size: 25px;
            font-weight: 700;
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 6px;

            padding: 8px 14px;

            border: 0;
            border-radius: 4px;

            background: #6d7880;
            color: #fff;

            text-decoration: none;

            font-size: 13px;
            font-weight: 600;

            cursor: pointer;
        }

        .back-button:hover {
            background: #5f6970;
        }

        /* -------------------------------------------------------
           Main card
        ------------------------------------------------------- */

        .quick-add-card {
            background: #fff;

            border-radius: 6px;

            padding: 22px;

            box-shadow: 0 2px 9px rgba(0,0,0,0.10);
        }

        /* -------------------------------------------------------
           Form
        ------------------------------------------------------- */

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        label {
            display: block;

            margin-bottom: 6px;

            color: #303030;

            font-size: 13px;
            font-weight: 700;
        }

        .required {
            color: #b94a48;
        }

        input[type="text"],
        input[type="number"],
        input[type="date"],
        select {
            width: 100%;

            height: 40px;

            padding: 8px 11px;

            border: 1px solid #d8d8d8;
            border-radius: 4px;

            background: #fff;

            color: #333;

            font-size: 14px;
        }

        input:focus,
        select:focus {
            outline: none;

            border-color: #b3a08d;

            box-shadow: 0 0 0 2px rgba(179,160,141,0.12);
        }

        input[readonly],
        select:disabled {
            background: #f4f4f2;
            color: #666;
            cursor: not-allowed;
        }

        .field-description {
            display: block;

            margin-top: 5px;

            color: #888;

            font-size: 11px;
        }

        /* -------------------------------------------------------
           Product React Search
        ------------------------------------------------------- */

        .product-search {
            position: relative;
        }

        .product-search-input {
            position: relative;
        }

        .product-search-input input {
            padding-right: 36px;
        }

        .search-icon {
            position: absolute;

            right: 12px;
            top: 11px;

            color: #999;

            pointer-events: none;
        }

        .product-dropdown {
            position: absolute;

            left: 0;
            right: 0;

            top: calc(100% + 3px);

            z-index: 1000;

            background: #fff;

            border: 1px solid #d5d5d5;

            border-radius: 4px;

            box-shadow: 0 5px 15px rgba(0,0,0,0.15);

            max-height: 280px;

            overflow-y: auto;
        }

        .product-dropdown[hidden] {
            display: none;
        }

        .product-option {
            width: 100%;

            display: flex;

            justify-content: space-between;
            align-items: center;

            padding: 10px 12px;

            border: 0;
            border-bottom: 1px solid #eeeeee;

            background: #fff;

            text-align: left;

            cursor: pointer;
        }

        .product-option:last-child {
            border-bottom: 0;
        }

        .product-option:hover,
        .product-option.active {
            background: #f5f2ee;
        }

        .product-option-info {
            min-width: 0;
        }

        .product-option-name {
            display: block;

            color: #333;

            font-size: 13px;
            font-weight: 700;

            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .product-option-meta {
            display: block;

            margin-top: 3px;

            color: #888;

            font-size: 11px;
        }

        .product-option-price {
            margin-left: 15px;

            color: #8e7d6c;

            font-size: 13px;
            font-weight: 700;

            white-space: nowrap;
        }

        .product-search-message {
            padding: 12px;

            color: #777;

            font-size: 12px;

            text-align: center;
        }

        /* -------------------------------------------------------
           Selected product
        ------------------------------------------------------- */

        .selected-product {
            display: none;

            margin-top: 7px;

            padding: 7px 9px;

            border-radius: 4px;

            background: #f2eee9;

            color: #66594e;

            font-size: 12px;
        }

        .selected-product.show {
            display: block;
        }

        .selected-product strong {
            color: #333;
        }

        /* -------------------------------------------------------
           Readonly indicator
        ------------------------------------------------------- */

        .woocommerce-filled {
            background: #f4f4f2 !important;
            color: #666 !important;
        }

        .readonly-note {
            display: none;

            margin-top: 4px;

            color: #8e7d6c;

            font-size: 11px;
        }

        .readonly-note.show {
            display: block;
        }

        /* -------------------------------------------------------
           Quantity
        ------------------------------------------------------- */

        .quantity-control {
            display: grid;

            grid-template-columns: 46px 1fr 46px;

            gap: 8px;

            align-items: center;
        }

        .quantity-button {
            height: 40px;

            border: 0;
            border-radius: 4px;

            background: #eee9e4;

            color: #6c5d50;

            font-size: 19px;
            font-weight: 700;

            cursor: pointer;
        }

        .quantity-button:hover {
            background: #e3dcd5;
        }

        .quantity-input {
            text-align: center;
        }

        /* -------------------------------------------------------
           New / Existing status
        ------------------------------------------------------- */

        .product-mode {
            display: none;

            margin-top: 7px;

            font-size: 11px;
            font-weight: 600;
        }

        .product-mode.existing {
            display: block;
            color: #4c8060;
        }

        .product-mode.new {
            display: block;
            color: #8e7d6c;
        }

        /* -------------------------------------------------------
           Message
        ------------------------------------------------------- */

        .message {
            display: none;

            margin-bottom: 15px;

            padding: 10px 12px;

            border-radius: 4px;

            font-size: 13px;
        }

        .message.success {
            display: block;

            background: #e5f2e8;
            color: #3e6f4b;
        }

        .message.error {
            display: block;

            background: #f7e5e5;
            color: #8b3f3f;
        }

        /* -------------------------------------------------------
           Buttons
        ------------------------------------------------------- */

        .form-actions {
            display: flex;

            gap: 8px;

            margin-top: 18px;
        }

        .btn {
            min-height: 40px;

            padding: 9px 18px;

            border: 0;
            border-radius: 4px;

            font-size: 13px;
            font-weight: 700;

            cursor: pointer;
        }

        .btn-primary {
            flex: 1;

            background: #b3a08d;
            color: #fff;
        }

        .btn-primary:hover {
            background: #a18d79;
        }

        .btn-secondary {
            flex: 1;

            background: #6d7880;
            color: #fff;
        }

        .btn-secondary:hover {
            background: #5e6870;
        }

        .btn:disabled {
            opacity: .6;
            cursor: wait;
        }

        /* -------------------------------------------------------
           Responsive
        ------------------------------------------------------- */

        @media (max-width: 700px) {

            .quick-add-wrapper {
                padding: 12px;
            }

            .page-header {
                flex-direction: column;
                align-items: flex-start;

                gap: 12px;
            }

            .back-button {
                align-self: flex-end;
            }

            .quick-add-card {
                padding: 16px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-group.full-width {
                grid-column: auto;
            }

            .form-actions {
                flex-direction: column;
            }

        }
        /* -------------------------------------------------------
           Quick Add form visibility / layout fix
        ------------------------------------------------------- */

        .quick-add-card {
            width: 100%;
            height: auto !important;
            min-height: 0 !important;
            overflow: visible !important;
        }

        #quickAddForm {
            display: block !important;
            width: 100%;
            height: auto !important;
            min-height: 0 !important;
            overflow: visible !important;
        }

        #quickAddForm > .form-grid {
            display: grid !important;
            width: 100%;
            height: auto !important;
            min-height: 0 !important;
            overflow: visible !important;
        }

        #quickAddForm > .form-group {
            display: block !important;
            width: 100%;
            height: auto !important;
            min-height: 0 !important;
            overflow: visible !important;
        }

        #quickAddForm .form-group {
            height: auto !important;
            min-height: 0 !important;
        }

        #quickAddForm .quantity-control {
            display: grid !important;
            visibility: visible !important;
        }

        #quickAddForm input,
        #quickAddForm select,
        #quickAddForm button,
        #quickAddForm label {
            visibility: visible;
        }

    </style>

</head>

<body>

<div class="quick-add-wrapper">

    <div class="page-header">

        <h1>Add Quick Product</h1>

        <a href="/admin/" class="back-button">
            ← Back to Dashboard
        </a>

    </div>


    <div id="pageMessage" class="message"></div>


    <div class="quick-add-card">

        <form id="quickAddForm">

            <!-- Product / Category -->

            <div class="form-grid">

                <div class="form-group">

                    <label>
                        Product Name <span class="required">*</span>
                    </label>

                    <div
                        id="productSearch"
                        class="product-search"
                    >

                        <div class="product-search-input">

                            <input
                                type="text"
                                id="product_name"
                                autocomplete="off"
                                placeholder="Search WooCommerce products..."
                            >

                            <span class="search-icon">
                                🔍
                            </span>

                        </div>

                        <div
                            id="productDropdown"
                            class="product-dropdown"
                            hidden
                        ></div>

                    </div>

                    <div
                        id="selectedProduct"
                        class="selected-product"
                    ></div>

                    <div
                        id="productMode"
                        class="product-mode"
                    ></div>

                    <input
                        type="hidden"
                        id="product_id"
                        name="product_id"
                        value=""
                    >

                </div>


                <div class="form-group">

                    <label for="category_id">
                        Category <span class="required">*</span>
                    </label>

                    <select
                        id="category_id"
                        name="category_id"
                        required
                    >

                        <option value="">
                            Loading categories...
                        </option>

                    </select>

                    <span
                        id="categoryReadonlyNote"
                        class="readonly-note"
                    >
                        Category comes from the selected WooCommerce product.
                    </span>

                </div>

            </div>


            <!-- Date / Stock -->

            <div class="form-grid">

                <div class="form-group">

                    <label for="added_date">
                        Added Date <span class="required">*</span>
                    </label>

                    <input
                        type="date"
                        id="added_date"
                        name="added_date"
                        value="<?php echo htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label for="quantity">
                        Available Stock Quantity
                    </label>

                    <div class="quantity-control">

                        <button
                            type="button"
                            class="quantity-button"
                            data-change="-1"
                        >
                            −
                        </button>

                        <input
                            type="number"
                            id="quantity"
                            name="quantity"
                            class="quantity-input"
                            value="1"
                            min="1"
                            step="1"
                        >

                        <button
                            type="button"
                            class="quantity-button"
                            data-change="1"
                        >
                            +
                        </button>

                    </div>

                    <span class="field-description">
                        WooCommerce stock quantity.
                    </span>

                </div>

            </div>


            <!-- Container -->

            <div class="form-group">

                <label for="container_id">
                    Container ID
                </label>

                <input
                    type="text"
                    id="container_id"
                    name="container_id"
                    placeholder="Enter container ID"
                >

                <span class="field-description">
                    Saved with the WooCommerce product.
                </span>

            </div>


            <!-- Price -->

            <div class="form-group">

                <label for="price">
                    Price ($) 
                </label>

                <input
                    type="number"
                    id="price"
                    name="price"
                    value=""
                    min="0"
                    step="0.01"
                    placeholder="0.00"
                >

                <span
                    id="priceReadonlyNote"
                    class="readonly-note"
                >
                    Price comes from the selected WooCommerce product.
                </span>

            </div>


            <!-- Actions -->

            <div class="form-actions">

                <button
                    type="submit"
                    id="saveButton"
                    class="btn btn-primary"
                >
                    Create Product
                </button>

                <a
                    href="/admin/"
                    class="btn btn-secondary"
                    style="text-align:center;text-decoration:none;"
                >
                    Cancel
                </a>

            </div>

        </form>

    </div>

</div>


<script>

const API_BASE = '/admin/api/';


const state = {

    selectedProduct: null,

    products: [],

    activeIndex: -1,

    searchTimer: null,

    controller: null

};


const productInput =
    document.getElementById('product_name');

const productDropdown =
    document.getElementById('productDropdown');

const productId =
    document.getElementById('product_id');

const categorySelect =
    document.getElementById('category_id');

const priceInput =
    document.getElementById('price');

const selectedProductBox =
    document.getElementById('selectedProduct');

const productMode =
    document.getElementById('productMode');

const categoryReadonlyNote =
    document.getElementById('categoryReadonlyNote');

const priceReadonlyNote =
    document.getElementById('priceReadonlyNote');

const saveButton =
    document.getElementById('saveButton');

const pageMessage =
    document.getElementById('pageMessage');


/* -------------------------------------------------------
   Message
------------------------------------------------------- */

function showMessage(message, type) {

    pageMessage.textContent = message;

    pageMessage.className =
        'message ' + type;

}


/* -------------------------------------------------------
   WooCommerce Categories
------------------------------------------------------- */

async function loadCategories() {

    try {

        const response = await fetch(
            '/admin/api/woocommerce-categories.php',
            {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json'
                },
                cache: 'no-store'
            }
        );

        const responseText = await response.text();

        console.log(
            'Categories API status:',
            response.status
        );

        console.log(
            'Categories API response:',
            responseText
        );

        if (!response.ok) {

            throw new Error(
                'Categories API returned HTTP ' +
                response.status +
                ': ' +
                responseText.substring(0, 300)
            );
        }

        let data;

        try {

            data = JSON.parse(responseText);

        } catch (jsonError) {

            throw new Error(
                'Categories API did not return valid JSON. ' +
                responseText.substring(0, 300)
            );
        }

        if (!data.success) {

            throw new Error(
                data.message ||
                'Unable to load categories.'
            );
        }

        categories = Array.isArray(data.categories)
            ? data.categories
            : [];

        categorySelect.innerHTML = '';

        const defaultOption =
            document.createElement('option');

        defaultOption.value = '';
        defaultOption.textContent =
            'Select Category';

        categorySelect.appendChild(
            defaultOption
        );

        categories.forEach(category => {

            const option =
                document.createElement('option');

            option.value = category.id;

            const level =
                parseInt(category.level || 0, 10);

            option.textContent =
                '— '.repeat(level) +
                category.name;

            option.dataset.fullName =
                category.full_name || category.name;

            categorySelect.appendChild(option);

        });

        console.log(
            'Categories loaded:',
            categories
        );

    } catch (error) {

        console.error(
            'Category loading error:',
            error
        );

        categorySelect.innerHTML = '';

        const errorOption =
            document.createElement('option');

        errorOption.value = '';

        errorOption.textContent =
            'Unable to load categories';

        categorySelect.appendChild(
            errorOption
        );

        showMessage(
            error.message ||
            'Unable to load categories.',
            'error'
        );
    }
}


/* -------------------------------------------------------
   Product Search
------------------------------------------------------- */

async function searchProducts() {

    const query =
        productInput.value.trim();

    if (!query) {

        closeProductDropdown();

        return;

    }


    if (state.controller) {

        state.controller.abort();

    }

    state.controller =
        new AbortController();


    try {

        const response = await fetch(
            API_BASE +
            'woocommerce-products.php?search=' +
            encodeURIComponent(query),
            {
                signal: state.controller.signal,
                credentials: 'same-origin'
            }
        );


        const result =
            await response.json();


        if (!response.ok || !result.success) {

            throw new Error(
                result.error ||
                'Product search failed.'
            );

        }


        /*
         * Only render if the user hasn't
         * typed something else while waiting.
         */

        if (
            productInput.value.trim() === query
        ) {

            renderProducts(
                result.products || []
            );

        }

    } catch (error) {

        if (error.name === 'AbortError') {
            return;
        }

        productDropdown.innerHTML =
            '<div class="product-search-message">' +
            error.message +
            '</div>';

        productDropdown.hidden = false;

    }

}


/* -------------------------------------------------------
   Render Products
------------------------------------------------------- */

function renderProducts(products) {

    state.products = products;

    state.activeIndex = -1;

    productDropdown.innerHTML = '';


    if (!products.length) {

        productDropdown.innerHTML =
            '<div class="product-search-message">' +
            'No existing WooCommerce product found. ' +
            'This will be treated as a new product.' +
            '</div>';

        productDropdown.hidden = false;

        setNewProductMode();

        return;

    }


    products.forEach((product, index) => {

        const button =
            document.createElement('button');

        button.type = 'button';

        button.className =
            'product-option';

        button.dataset.index = index;


        const info =
            document.createElement('div');

        info.className =
            'product-option-info';


        const name =
            document.createElement('span');

        name.className =
            'product-option-name';

        name.textContent =
            product.name;


        const meta =
            document.createElement('span');

        meta.className =
            'product-option-meta';

        meta.textContent =
            product.sku
                ? 'SKU: ' + product.sku
                : 'No SKU';


        info.appendChild(name);
        info.appendChild(meta);


        const price =
            document.createElement('span');

        price.className =
            'product-option-price';

        price.textContent =
            '$' +
            Number(product.price || 0).toFixed(2);


        button.appendChild(info);
        button.appendChild(price);


        button.addEventListener(
            'click',
            () => selectProduct(product)
        );


        productDropdown.appendChild(button);

    });


    productDropdown.hidden = false;

}


/* -------------------------------------------------------
   Select Existing Product
------------------------------------------------------- */

function selectProduct(product) {

    state.selectedProduct =
        product;


    productId.value =
        product.id;


    productInput.value =
        product.name;


    /*
     * CATEGORY
     */

    categorySelect.value =
        product.category_id || '';


    categorySelect.disabled = true;

    categorySelect.classList.add(
        'woocommerce-filled'
    );


    categoryReadonlyNote.classList.add(
        'show'
    );


    /*
     * PRICE
     */

    priceInput.value =
        Number(product.price || 0).toFixed(2);


    priceInput.readOnly = true;

    priceInput.classList.add(
        'woocommerce-filled'
    );


    priceReadonlyNote.classList.add(
        'show'
    );


    /*
     * Product information
     */

    selectedProductBox.innerHTML =
        '<strong>' +
        escapeHtml(product.name) +
        '</strong>' +
        (
            product.sku
                ? ' &nbsp; | &nbsp; SKU: ' +
                  escapeHtml(product.sku)
                : ''
        );

    selectedProductBox.classList.add(
        'show'
    );


    productMode.textContent =
        'Existing WooCommerce product selected';

    productMode.className =
        'product-mode existing';


    saveButton.textContent =
        'Update Product';


    closeProductDropdown();

}


/* -------------------------------------------------------
   New Product Mode
------------------------------------------------------- */

function setNewProductMode() {

    state.selectedProduct = null;

    productId.value = '';


    categorySelect.disabled = false;

    categorySelect.classList.remove(
        'woocommerce-filled'
    );

    categoryReadonlyNote.classList.remove(
        'show'
    );


    priceInput.readOnly = false;

    priceInput.classList.remove(
        'woocommerce-filled'
    );

    priceReadonlyNote.classList.remove(
        'show'
    );


    selectedProductBox.classList.remove(
        'show'
    );


    productMode.textContent =
        'New WooCommerce product';

    productMode.className =
        'product-mode new';


    saveButton.textContent =
        'Create Product';

}


/* -------------------------------------------------------
   Close dropdown
------------------------------------------------------- */

function closeProductDropdown() {

    productDropdown.hidden = true;

    state.activeIndex = -1;

}


/* -------------------------------------------------------
   Escape HTML
------------------------------------------------------- */

function escapeHtml(value) {

    const div =
        document.createElement('div');

    div.textContent =
        value ?? '';

    return div.innerHTML;

}


/* -------------------------------------------------------
   Product input
------------------------------------------------------- */

productInput.addEventListener(
    'input',
    function() {

        /*
         * If user changes the selected product,
         * return to new-product mode.
         */

        if (
            state.selectedProduct &&
            productInput.value.trim() !==
            state.selectedProduct.name
        ) {

            setNewProductMode();

        }


        clearTimeout(
            state.searchTimer
        );


        state.searchTimer =
            setTimeout(
                searchProducts,
                250
            );

    }
);


/* -------------------------------------------------------
   Product keyboard navigation
------------------------------------------------------- */

productInput.addEventListener(
    'keydown',
    function(event) {

        const options =
            [
                ...productDropdown.querySelectorAll(
                    '.product-option'
                )
            ];


        if (
            event.key === 'Escape'
        ) {

            closeProductDropdown();

            return;

        }


        if (
            productDropdown.hidden ||
            !options.length
        ) {

            return;

        }


        if (
            event.key === 'ArrowDown'
        ) {

            event.preventDefault();

            state.activeIndex =
                Math.min(
                    state.activeIndex + 1,
                    options.length - 1
                );

        }


        if (
            event.key === 'ArrowUp'
        ) {

            event.preventDefault();

            state.activeIndex =
                Math.max(
                    state.activeIndex - 1,
                    0
                );

        }


        if (
            event.key === 'Enter' &&
            state.activeIndex >= 0
        ) {

            event.preventDefault();

            options[
                state.activeIndex
            ].click();

        }


        options.forEach(
            (option, index) => {

                option.classList.toggle(
                    'active',
                    index === state.activeIndex
                );

            }
        );

    }
);


/* -------------------------------------------------------
   Close dropdown outside click
------------------------------------------------------- */

document.addEventListener(
    'click',
    function(event) {

        if (
            !document
                .getElementById('productSearch')
                .contains(event.target)
        ) {

            closeProductDropdown();

        }

    }
);


/* -------------------------------------------------------
   Quantity buttons
------------------------------------------------------- */

document
    .querySelectorAll('.quantity-button')
    .forEach(button => {

        button.addEventListener(
            'click',
            function() {

                const input =
                    document.getElementById(
                        'quantity'
                    );

                let value =
                    Number(input.value || 0);

                value += Number(
                    button.dataset.change
                );

                value =
                    Math.max(0, value);

                input.value =
                    value;

            }
        );

    });


/* -------------------------------------------------------
   Form Submit
------------------------------------------------------- */

document
    .getElementById('quickAddForm')
    .addEventListener(
        'submit',
        async function(event) {

            event.preventDefault();


            saveButton.disabled = true;


            try {

                const data = {

                    product_id:
                        productId.value || null,

                    product_name:
                        productInput.value.trim(),

                    category_id:
                        categorySelect.value,

                    quantity:
                        document.getElementById(
                            'quantity'
                        ).value,

                    price:
                        priceInput.value,

                    container_id:
                        document.getElementById(
                            'container_id'
                        ).value.trim(),

                    added_date:
                        document.getElementById(
                            'added_date'
                        ).value

                };


                const response =
                    await fetch(
                        API_BASE +
                        'quick-add-product.php',
                        {
                            method: 'POST',

                            headers: {
                                'Content-Type':
                                    'application/json'
                            },

                            credentials:
                                'same-origin',

                            body:
                                JSON.stringify(data)
                        }
                    );


                const result =
                    await response.json();


                if (
                    !response.ok ||
                    !result.success
                ) {

                    throw new Error(
                        result.error ||
                        'Unable to save product.'
                    );

                }


                showMessage(
                    result.message,
                    'success'
                );


                /*
                 * Reset form after successful
                 * creation/update.
                 */

                document
                    .getElementById(
                        'quickAddForm'
                    )
                    .reset();


                productId.value = '';

                state.selectedProduct = null;

                setNewProductMode();

                categorySelect.disabled = false;

                categorySelect.classList.remove(
                    'woocommerce-filled'
                );

                priceInput.readOnly = false;

                priceInput.classList.remove(
                    'woocommerce-filled'
                );


                saveButton.disabled = false;

            } catch (error) {

                showMessage(
                    error.message,
                    'error'
                );

                saveButton.disabled = false;

            }

        }
    );


/* -------------------------------------------------------
   Initialisation
------------------------------------------------------- */

loadCategories();

setNewProductMode();

</script>

</body>
</html>