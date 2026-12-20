<?php
/**
 * /admin/quick_add.php
 *
 * WooCommerce Quick Add
 *
 * Workflow:
 * 1. Enter/select product information.
 * 2. Save as a pending Quick Add item.
 * 3. Pending items can be edited/deleted.
 * 4. "Add to WooCommerce" will be handled by add-to-woocommerce.php.
 *
 * IMPORTANT:
 * Saving this form does NOT modify WooCommerce.
 */

require_once 'auth.php';

requireLogin();
handleLogout();
$_SESSION['quick_add_csrf'] ??= bin2hex(random_bytes(32));

require_once 'wc_admin_config.php';
require_once 'wc_admin_api.php';
require_once 'wc_admin_helpers.php';

/*
 * /admin/auth.php stores the logged-in admin name in the session.
 * Do not use getCurrentUser() here because it is not defined by auth.php.
 */
$current_username = trim((string) ($_SESSION['admin_name'] ?? ''));

if ($current_username === '') {
    $current_username = 'Admin';
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>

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
            max-width: 1180px;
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
            width: 100%;

            background: #fff;

            border-radius: 6px;

            padding: 22px;

            box-shadow: 0 2px 9px rgba(0,0,0,0.10);

            height: auto !important;
            min-height: 0 !important;
            overflow: visible !important;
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
        .batch-option { display: flex; align-items: center; gap: 8px; margin-top: 10px; }
        .batch-option input[type="checkbox"] { width: auto; margin: 0; }

        .dims-container-picker {
            position: relative;
            width: 100%;
            min-width: 0;
        }

        .dims-container-options {
            position: absolute;
            top: 100%;
            left: 0;
            z-index: 1100;
            width: 100%;
            box-sizing: border-box;
            max-height: 280px;
            overflow-y: auto;
            margin-top: 4px;
            padding: 4px;
            background: #fff;
            border: 1px solid #d8d0c7;
            border-radius: 6px;
            box-shadow: 0 6px 18px rgba(0,0,0,0.12);
        }

        .dims-container-options[hidden] {
            display: none;
        }

        .dims-container-option {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto;
            align-items: center;
            gap: 6px 12px;
            padding: 11px 12px;
            border-radius: 4px;
            cursor: pointer;
            color: #303030;
            text-align: left;
            overflow-wrap: anywhere;
        }

        .dims-container-option:hover,
        .dims-container-option[aria-selected="true"] {
            background: #f5f2ee;
            outline: 1px solid #d8d0c7;
            outline-offset: -1px;
        }

        .dims-container-number { font-size: 13px; font-weight: 700; }
        .dims-container-origin { font-size: 12px; color: #666; }
        .dims-container-status {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
            background: #f1f5f9;
            color: #475569;
        }

        .dims-container-status[data-status="at_origin"] { background: #ede9fe; color: #5b21b6; }
        .dims-container-status[data-status="pending"] { background: #fef3c7; color: #92400e; }
        .dims-container-status[data-status="in_transit"] { background: #dbeafe; color: #1e40af; }
        .dims-container-status[data-status="arrived"] { background: #ccfbf1; color: #115e59; }
        .dims-container-status[data-status="delayed"] { background: #ffedd5; color: #9a3412; }
        .dims-container-status[data-status="seized"] { background: #ffe4e6; color: #9f1239; }
        .dims-container-status[data-status="cancelled"] { background: #e2e8f0; color: #334155; }
        .dims-container-status[data-status="customs_cleared"] { background: #ecfccb; color: #3f6212; }
        .dims-container-status[data-status="out_for_delivery"] { background: #cffafe; color: #155e75; }
        .dims-container-status[data-status="delivered"] { background: #dcfce7; color: #166534; }
        .dims-container-status[data-status="warehouse"] { background: #d1fae5; color: #065f46; }
        .dims-container-status[data-status="port"] { background: #e0e7ff; color: #3730a3; }
        .dims-container-status[data-status="inspection"] { background: #fae8ff; color: #86198f; }

        @media (max-width: 600px) {
            .dims-container-option { grid-template-columns: minmax(0, 1fr) auto; }
            .dims-container-origin { grid-row: 2; grid-column: 1 / -1; }
            .dims-container-status { grid-row: 1; grid-column: 2; }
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

        input[type="date"] {
            -webkit-appearance: none;
            appearance: none;
            display: block;
            box-sizing: border-box;
            min-width: 0;
            max-width: 100%;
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
           Pending Quick Add Items
        ------------------------------------------------------- */

        .pending-section {
            margin-top: 20px;

            background: #fff;

            border-radius: 6px;

            padding: 22px;

            box-shadow: 0 2px 9px rgba(0,0,0,0.10);
        }

        .pending-header {
            display: flex;

            align-items: center;

            justify-content: space-between;

            gap: 12px;

            margin-bottom: 14px;
        }

        .pending-header h2 {
            margin: 0;

            color: #b3a08d;

            font-size: 20px;
        }

        .pending-count {
            background: #f2eee9;

            color: #66594e;

            border-radius: 20px;

            padding: 5px 10px;

            font-size: 11px;

            font-weight: 700;
        }

        .pending-table-wrap {
            width: 100%;

            overflow-x: auto;
        }

        .pending-table {
            width: 100%;

            border-collapse: collapse;

            min-width: 1050px;
        }

        .pending-table th {
            padding: 10px 8px;

            text-align: left;

            background: #f6f4f1;

            color: #5e554d;

            font-size: 11px;

            border-bottom: 1px solid #e4e0dc;
        }

        .pending-table td {
            padding: 10px 8px;

            border-bottom: 1px solid #eeeeee;

            vertical-align: middle;

            font-size: 12px;

            color: #444;
        }

        .pending-product-name {
            font-weight: 700;

            color: #333;
        }

        .pending-subtext {
            display: block;

            margin-top: 3px;

            color: #888;

            font-size: 10px;
        }

        .pending-actions {
            display: flex;

            gap: 6px;

            flex-wrap: wrap;

            white-space: nowrap;
        }

        .pending-action {
            border: 0;

            border-radius: 4px;

            padding: 6px 9px;

            font-size: 11px;

            font-weight: 700;

            cursor: pointer;
        }

        .pending-edit {
            background: #eee9e4;

            color: #6c5d50;
        }

        .pending-delete {
            background: #f7e5e5;

            color: #8b3f3f;
        }

        .pending-woocommerce {
            background: #4c8060;

            color: #fff;
        }

        .pending-woocommerce:hover {
            background: #3f6d50;
        }

        .pending-empty,
        .pending-loading {
            padding: 20px;

            text-align: center;

            color: #888;

            font-size: 12px;

            border: 1px dashed #ddd;

            border-radius: 4px;
        }

        .pending-pagination {
            display: flex;

            justify-content: center;

            align-items: center;

            gap: 8px;

            margin-top: 15px;
        }

        .pending-pagination button {
            min-width: 34px;

            height: 32px;

            border: 1px solid #ddd;

            background: #fff;

            color: #555;

            border-radius: 4px;

            cursor: pointer;

            font-size: 12px;
        }

        .pending-pagination button.active {
            background: #b3a08d;

            border-color: #b3a08d;

            color: #fff;
        }

        .pending-pagination button:disabled {
            opacity: .45;

            cursor: not-allowed;
        }

        /* -------------------------------------------------------
           Pending / Added Tabs + Search
        ------------------------------------------------------- */

        .quick-add-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 0;
        }

        .quick-add-tab {
            border: 1px solid #ddd;
            border-bottom: 0;
            background: #f6f4f1;
            color: #66594e;
            padding: 11px 18px;
            border-radius: 6px 6px 0 0;
            cursor: pointer;
            font-size: 13px;
            font-weight: 700;
        }

        .quick-add-tab.active {
            background: #fff;
            color: #b3a08d;
            border-color: #ddd;
        }

        .quick-add-tab-count {
            display: inline-block;
            margin-left: 5px;
            min-width: 20px;
            padding: 2px 6px;
            border-radius: 10px;
            background: #eee9e4;
            font-size: 10px;
        }

        .quick-add-list-section {
            background: #fff;
            border-radius: 0 6px 6px 6px;
            padding: 22px;
            box-shadow: 0 2px 9px rgba(0,0,0,0.10);
        }

        .list-toolbar {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 14px;
        }

        .list-search {
            flex: 1;
            min-width: 0;
        }

        .clear-search {
            height: 40px;
            padding: 0 13px;
            border: 1px solid #ddd;
            border-radius: 4px;
            background: #fff;
            color: #66594e;
            cursor: pointer;
            font-size: 12px;
            font-weight: 700;
        }

        .search-info {
            margin: -5px 0 12px;
            color: #888;
            font-size: 11px;
        }

        .deleted-status {
            display: inline-block;
            margin-top: 5px;
            padding: 3px 7px;
            border-radius: 10px;
            background: #f7e5e5;
            color: #8b3f3f;
            font-size: 10px;
            font-weight: 700;
        }

        .added-status {
            display: inline-block;
            margin-top: 5px;
            padding: 3px 7px;
            border-radius: 10px;
            background: #e5f2e8;
            color: #3e6f4b;
            font-size: 10px;
            font-weight: 700;
        }

        .woocommerce-id {
            display: block;
            margin-top: 3px;
            color: #888;
            font-size: 10px;
        }

        /* -------------------------------------------------------
           Quick Add Mobile Accordion Lists
        ------------------------------------------------------- */

        .quick-add-mobile-list-wrap {
            display: none;
        }

        .quick-add-mobile-list {
            width: 100%;
        }

        .quick-add-mobile-item {
            width: 100%;
            border: 1px solid #e2ded9;
            border-radius: 6px;
            background: #fff;
            overflow: hidden;
        }

        .quick-add-mobile-item + .quick-add-mobile-item {
            margin-top: 8px;
        }

        .quick-add-mobile-summary {
            width: 100%;
            min-height: 64px;
            display: grid;
            grid-template-columns: 22px minmax(0, 1fr) 64px 76px;
            align-items: center;
            gap: 7px;
            padding: 9px 10px;
            border: 0;
            background: #fff;
            color: #444;
            text-align: left;
            cursor: pointer;
        }

        .quick-add-mobile-summary:hover {
            background: #faf9f7;
        }

        .quick-add-mobile-arrow {
            color: #b3a08d;
            font-size: 11px;
            font-weight: 700;
            text-align: center;
        }

        .quick-add-mobile-product {
            min-width: 0;
            display: block;
        }

        .quick-add-mobile-product .pending-product-name {
            display: block;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 12px;
        }

        .quick-add-mobile-product .pending-subtext {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .quick-add-mobile-qty,
        .quick-add-mobile-total {
            min-width: 0;
            display: flex;
            flex-direction: column;
            justify-content: center;
            line-height: 1.2;
        }

        .quick-add-mobile-qty {
            text-align: center;
        }

        .quick-add-mobile-total {
            text-align: right;
        }

        .quick-add-mobile-qty strong,
        .quick-add-mobile-total strong {
            color: #333;
            font-size: 12px;
        }

        .mobile-label {
            margin-bottom: 2px;
            color: #999;
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .mobile-price {
            margin-top: 2px;
            color: #8e7d6c;
            font-size: 9px;
        }

        .quick-add-mobile-content {
            border-top: 1px solid #eee9e4;
            background: #faf9f7;
        }

        .quick-add-mobile-details {
            padding: 9px 11px 11px;
        }

        .mobile-detail-row {
            display: grid;
            grid-template-columns: 38% minmax(0, 62%);
            gap: 8px;
            padding: 7px 0;
            border-bottom: 1px solid #eee9e4;
            font-size: 11px;
        }

        .mobile-detail-row:last-of-type {
            border-bottom: 0;
        }

        .mobile-detail-row > span {
            color: #888;
        }

        .mobile-detail-row > strong {
            min-width: 0;
            color: #444;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .mobile-detail-row .added-status,
        .mobile-detail-row .deleted-status {
            margin-top: 0;
        }

        .quick-add-mobile-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 7px;
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid #e7e2dc;
        }

        .quick-add-mobile-actions .mobile-woocommerce {
            grid-column: 1 / -1;
        }

        .quick-add-mobile-actions .pending-action {
            min-height: 36px;
            padding: 8px 9px;
        }

        @media (max-width: 700px) {
            .quick-add-desktop-list {
                display: none;
            }

            .quick-add-mobile-list-wrap {
                display: block;
            }
        }

        @media (max-width: 700px) {
            .list-toolbar {
                align-items: stretch;
                flex-direction: column;
            }
            .clear-search {
                width: 100%;
            }
        }

        /* -------------------------------------------------------
           Edit Pending Item Modal
        ------------------------------------------------------- */

        .quick-edit-modal {
            position: fixed;
            inset: 0;
            z-index: 5000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(0,0,0,0.48);
        }

        .quick-edit-modal.show {
            display: flex;
        }

        .quick-edit-dialog {
            width: 100%;
            max-width: 680px;
            max-height: calc(100vh - 40px);
            overflow-y: auto;
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 15px 45px rgba(0,0,0,0.25);
        }

        .quick-edit-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            padding: 17px 20px;
            border-bottom: 1px solid #e8e4df;
        }

        .quick-edit-header h3 {
            margin: 0;
            color: #b3a08d;
            font-size: 19px;
        }

        .quick-edit-close {
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 50%;
            background: #f2eee9;
            color: #66594e;
            font-size: 20px;
            line-height: 1;
            cursor: pointer;
        }

        .quick-edit-close:hover {
            background: #e7e0d9;
        }

        .quick-edit-body {
            padding: 20px;
        }

        .quick-edit-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .quick-edit-group.full-width {
            grid-column: 1 / -1;
        }

        .quick-edit-product-info {
            padding: 11px 12px;
            border-radius: 5px;
            background: #f5f2ee;
            color: #4f4944;
            font-size: 13px;
            font-weight: 600;
        }

        .quick-edit-product-meta {
            display: block;
            margin-top: 4px;
            color: #888;
            font-size: 11px;
            font-weight: 400;
        }

        .quick-edit-note {
            display: none;
            margin-top: 5px;
            color: #8e7d6c;
            font-size: 11px;
        }

        .quick-edit-note.show {
            display: block;
        }

        .quick-edit-actions {
            display: flex;
            justify-content: flex-end;
            gap: 9px;
            margin-top: 20px;
            padding-top: 16px;
            border-top: 1px solid #eee;
        }

        .quick-edit-actions .btn {
            flex: 0 0 auto;
            min-width: 120px;
        }

        .quick-edit-cancel {
            background: #6d7880;
            color: #fff;
        }

        .quick-edit-save {
            background: #b3a08d;
            color: #fff;
        }

        .quick-edit-save:hover {
            background: #a18d79;
        }

        @media (max-width: 700px) {
            .quick-edit-modal {
                padding: 10px;
            }

            .quick-edit-dialog {
                max-height: calc(100vh - 20px);
            }

            .quick-edit-grid {
                grid-template-columns: 1fr;
            }

            .quick-edit-group.full-width {
                grid-column: auto;
            }

            .quick-edit-actions {
                flex-direction: column-reverse;
            }

            .quick-edit-actions .btn {
                width: 100%;
            }
        }

        /* -------------------------------------------------------
           Delete Confirmation Modal
        ------------------------------------------------------- */

        .quick-delete-modal {
            position: fixed;
            inset: 0;
            z-index: 6000;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(0,0,0,0.48);
        }

        .quick-delete-modal.show {
            display: flex;
        }

        .quick-delete-dialog {
            width: 100%;
            max-width: 440px;
            background: #fff;
            border-radius: 8px;
            box-shadow: 0 15px 45px rgba(0,0,0,0.25);
            overflow: hidden;
        }

        .quick-delete-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            padding: 17px 20px;
            border-bottom: 1px solid #e8e4df;
        }

        .quick-delete-header h3 {
            margin: 0;
            color: #8b3f3f;
            font-size: 18px;
        }

        .quick-delete-close {
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 50%;
            background: #f7e5e5;
            color: #8b3f3f;
            font-size: 20px;
            line-height: 1;
            cursor: pointer;
        }

        .quick-delete-body {
            padding: 20px;
        }

        .quick-delete-warning {
            margin: 0 0 13px;
            color: #444;
            font-size: 14px;
            line-height: 1.55;
        }

        .quick-delete-item {
            padding: 12px 13px;
            border-radius: 5px;
            background: #f7f4f1;
            color: #333;
            font-size: 13px;
            font-weight: 700;
        }

        .quick-delete-item-meta {
            display: block;
            margin-top: 4px;
            color: #888;
            font-size: 11px;
            font-weight: 400;
        }

        .quick-delete-actions {
            display: flex;
            justify-content: flex-end;
            gap: 9px;
            margin-top: 20px;
        }

        .quick-delete-actions .btn {
            flex: 0 0 auto;
            min-width: 110px;
        }

        .quick-delete-cancel {
            background: #6d7880;
            color: #fff;
        }

        .quick-delete-confirm {
            background: #9a4a4a;
            color: #fff;
        }

        .quick-delete-confirm:hover {
            background: #833d3d;
        }

        @media (max-width: 700px) {
            .quick-delete-modal {
                padding: 10px;
            }

            .quick-delete-actions {
                flex-direction: column-reverse;
            }

            .quick-delete-actions .btn {
                width: 100%;
            }
        }

        /* -------------------------------------------------------
           Responsive
        ------------------------------------------------------- */

        @media (max-width: 700px) {

            input[type="text"],
            input[type="number"],
            input[type="date"],
            select {
                font-size: 16px;
            }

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

            .quick-add-card,
            .pending-section {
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

    </style>

</head>

<body>

<div class="quick-add-wrapper">

    <!-- ---------------------------------------------------------
         Header
    ---------------------------------------------------------- -->

    <div class="page-header">

        <h1>Add Quick Product</h1>

        <a href="/admin/" class="back-button">
            ← Back to Dashboard
        </a>

    </div>


    <!-- ---------------------------------------------------------
         Message
    ---------------------------------------------------------- -->

    <div id="pageMessage" class="message"></div>


    <!-- ---------------------------------------------------------
         Quick Add Form
    ---------------------------------------------------------- -->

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


            <!-- Date / Quantity -->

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
                        Available Stock Quantity <span class="required">*</span>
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
                            required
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
                        Quantity must be at least 1.
                    </span>

                </div>

            </div>


            <!-- Added By -->

            <div class="form-group">

                <label for="added_by">
                    Added By
                </label>

                <input
                    type="text"
                    id="added_by"
                    name="added_by"
                    value="<?php echo htmlspecialchars($current_username, ENT_QUOTES, 'UTF-8'); ?>"
                    readonly
                >

                <span class="field-description">
                    Current logged-in admin user.
                </span>

            </div>


            <!-- Container -->

            <div class="form-group">

                <label for="container_id">
                    Container number
                </label>

                <input
                    type="text"
                    id="container_id"
                    name="container_id"
                    placeholder="Search DIMS or enter a container number"
                    autocomplete="off"
                    data-dims-container-picker
                >

                <span class="field-description">
                    Optional. Will be saved with the pending item.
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

                <div id="newBatchSection" hidden>
                    <label class="batch-option" for="newBatchMode"><input type="checkbox" id="newBatchMode">New batch with separate price</label>
                    <p class="field-description" id="newBatchStatus" role="status"></p>
                </div>

                <span class="field-description">
                    Leave blank to save as $0.00.
                </span>

            </div>


            <!-- Actions -->

            <div class="form-actions">

                <button
                    type="submit"
                    id="saveButton"
                    class="btn btn-primary"
                >
                    Save Quick Add Item
                </button>

                <button
                    type="button"
                    id="cancelEditButton"
                    class="btn btn-secondary"
                    style="display:none;"
                >
                    Cancel Edit
                </button>

            </div>

        </form>

    </div>


    <!-- ---------------------------------------------------------
         Pending / Added Items
    ---------------------------------------------------------- -->

    <div class="quick-add-tabs">
        <button type="button" id="pendingTab" class="quick-add-tab active">
            Pending Items <span id="pendingTabCount" class="quick-add-tab-count">0</span>
        </button>
        <button type="button" id="addedTab" class="quick-add-tab">
            Added Items <span id="addedTabCount" class="quick-add-tab-count">0</span>
        </button>
        <button type="button" id="deletedTab" class="quick-add-tab">
            Deleted Items <span id="deletedTabCount" class="quick-add-tab-count">0</span>
        </button>
    </div>

    <div id="pendingSection" class="quick-add-list-section">

        <div class="pending-header">
            <h2>Pending Quick Add Items</h2>
            <span id="pendingCount" class="pending-count">0 items</span>
        </div>

        <div class="list-toolbar">
            <input
                type="text"
                id="pendingSearch"
                class="list-search"
                placeholder="Search product, category, container, date or added by..."
                autocomplete="off"
            >
            <button type="button" id="clearPendingSearch" class="clear-search">
                Clear
            </button>
        </div>

        <div id="pendingSearchInfo" class="search-info"></div>

        <div id="pendingItems">
            <div class="pending-loading">Loading pending items...</div>
        </div>

        <div id="pendingPagination" class="pending-pagination"></div>
    </div>

    <div id="addedSection" class="quick-add-list-section" style="display:none;">

        <div class="pending-header">
            <h2>Added Items</h2>
            <span id="addedCount" class="pending-count">0 items</span>
        </div>

        <div class="list-toolbar">
            <input
                type="text"
                id="addedSearch"
                class="list-search"
                placeholder="Search product, category, container, date, added by or WooCommerce ID..."
                autocomplete="off"
            >
            <button type="button" id="clearAddedSearch" class="clear-search">
                Clear
            </button>
        </div>

        <div id="addedSearchInfo" class="search-info"></div>

        <div id="addedItems">
            <div class="pending-loading">Loading added items...</div>
        </div>

        <div id="addedPagination" class="pending-pagination"></div>
    </div>

    <div id="deletedSection" class="quick-add-list-section" style="display:none;">
        <div class="pending-header">
            <h2>Deleted Items</h2>
            <span id="deletedCount" class="pending-count">0 items</span>
        </div>
        <div class="list-toolbar">
            <input type="text" id="deletedSearch" class="list-search" placeholder="Search product, category, container, deleted by or date..." autocomplete="off">
            <button type="button" id="clearDeletedSearch" class="clear-search">Clear</button>
        </div>
        <div id="deletedSearchInfo" class="search-info"></div>
        <div id="deletedItems"><div class="pending-loading">Loading deleted items...</div></div>
        <div id="deletedPagination" class="pending-pagination"></div>
    </div>

</div>


    <!-- ---------------------------------------------------------
         Edit Pending Item Modal
    ---------------------------------------------------------- -->

    <div
        id="quickEditModal"
        class="quick-edit-modal"
        aria-hidden="true"
    >
        <div
            class="quick-edit-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="quickEditTitle"
        >
            <div class="quick-edit-header">
                <h3 id="quickEditTitle">Edit Pending Item</h3>
                <button
                    type="button"
                    id="quickEditClose"
                    class="quick-edit-close"
                    aria-label="Close"
                >×</button>
            </div>

            <form id="quickEditForm" class="quick-edit-body">

                <div class="quick-edit-grid">

                    <div class="quick-edit-group full-width">
                        <label for="editProductName">
                            Product Name <span class="required">*</span>
                        </label>

                        <input
                            type="text"
                            id="editProductName"
                            autocomplete="off"
                            required
                        >

                        <div
                            id="editProductInfo"
                            class="quick-edit-product-info"
                            style="display:none;"
                        ></div>
                    </div>

                    <div class="quick-edit-group">
                        <label for="editCategory">
                            Category <span class="required">*</span>
                        </label>
                        <select id="editCategory" required></select>
                        <span
                            id="editCategoryNote"
                            class="quick-edit-note"
                        >
                            Category comes from the selected WooCommerce product.
                        </span>
                    </div>

                    <div class="quick-edit-group">
                        <label for="editContainer">Container number</label>
                        <input
                            type="text"
                            id="editContainer"
                            autocomplete="off"
                            placeholder="Search DIMS or enter a container number"
                            data-dims-container-picker
                        >
                    </div>

                    <div class="quick-edit-group">
                        <label for="editPrice">Price</label>
                        <input
                            type="number"
                            id="editPrice"
                            min="0"
                            step="0.01"
                            placeholder="0.00"
                        >
                        <span
                            id="editPriceNote"
                            class="quick-edit-note"
                        >
                            Price comes from the selected WooCommerce product.
                        </span>
                        <div id="editBatchSection" hidden>
                            <label class="batch-option" for="editBatchMode"><input type="checkbox" id="editBatchMode">New batch with separate price</label>
                            <p class="field-description" id="editBatchStatus" role="status"></p>
                        </div>
                    </div>

                    <div class="quick-edit-group">
                        <label for="editQuantity">
                            Quantity <span class="required">*</span>
                        </label>
                        <input
                            type="number"
                            id="editQuantity"
                            min="1"
                            step="1"
                            required
                        >
                    </div>

                    <div class="quick-edit-group">
                        <label for="editAddedDate">
                            Added Date <span class="required">*</span>
                        </label>
                        <input
                            type="date"
                            id="editAddedDate"
                            required
                        >
                    </div>

                    <input
                        type="hidden"
                        id="editProductId"
                        value=""
                    >

                    <input
                        type="hidden"
                        id="editItemId"
                        value=""
                    >

                </div>

                <div class="quick-edit-actions">
                    <button
                        type="button"
                        id="quickEditCancel"
                        class="btn quick-edit-cancel"
                    >
                        Cancel
                    </button>

                    <button
                        type="submit"
                        id="quickEditSave"
                        class="btn quick-edit-save"
                    >
                        Save Changes
                    </button>
                </div>

            </form>
        </div>
    </div>


    <!-- ---------------------------------------------------------
         Delete Pending Item Modal
    ---------------------------------------------------------- -->

    <div
        id="quickDeleteModal"
        class="quick-delete-modal"
        aria-hidden="true"
    >
        <div
            class="quick-delete-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="quickDeleteTitle"
        >
            <div class="quick-delete-header">
                <h3 id="quickDeleteTitle">Delete Pending Item</h3>

                <button
                    type="button"
                    id="quickDeleteClose"
                    class="quick-delete-close"
                    aria-label="Close"
                >×</button>
            </div>

            <div class="quick-delete-body">

                <p class="quick-delete-warning">
                    Are you sure you want to delete this pending Quick Add item?
                    The item will be moved to Deleted Items so the deletion history is preserved.
                </p>

                <div
                    id="quickDeleteItem"
                    class="quick-delete-item"
                ></div>

                <div class="quick-delete-actions">
                    <button
                        type="button"
                        id="quickDeleteCancel"
                        class="btn quick-delete-cancel"
                    >
                        Cancel
                    </button>

                    <button
                        type="button"
                        id="quickDeleteConfirm"
                        class="btn quick-delete-confirm"
                    >
                        Delete Item
                    </button>
                </div>

            </div>
        </div>
    </div>


<script>

const API_BASE = '/admin/api/';
const QUICK_ADD_CSRF = <?php echo json_encode($_SESSION['quick_add_csrf']); ?>;


/* -------------------------------------------------------
   State
------------------------------------------------------- */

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

const cancelEditButton =
    document.getElementById('cancelEditButton');


const quickEditModal =
    document.getElementById('quickEditModal');

const quickEditForm =
    document.getElementById('quickEditForm');

const quickEditClose =
    document.getElementById('quickEditClose');

const quickEditCancel =
    document.getElementById('quickEditCancel');

const quickEditSave =
    document.getElementById('quickEditSave');

const editProductName =
    document.getElementById('editProductName');

const editProductInfo =
    document.getElementById('editProductInfo');

const editProductId =
    document.getElementById('editProductId');

const editItemId =
    document.getElementById('editItemId');

const editCategory =
    document.getElementById('editCategory');

const editCategoryNote =
    document.getElementById('editCategoryNote');

const editContainer =
    document.getElementById('editContainer');

const editPrice =
    document.getElementById('editPrice');

const editPriceNote =
    document.getElementById('editPriceNote');

const editQuantity =
    document.getElementById('editQuantity');

const editAddedDate =
    document.getElementById('editAddedDate');

const quickDeleteModal =
    document.getElementById('quickDeleteModal');

const quickDeleteClose =
    document.getElementById('quickDeleteClose');

const quickDeleteCancel =
    document.getElementById('quickDeleteCancel');

const quickDeleteConfirm =
    document.getElementById('quickDeleteConfirm');

const quickDeleteItem =
    document.getElementById('quickDeleteItem');

const pageMessage =
    document.getElementById('pageMessage');

const addedByInput =
    document.getElementById('added_by');

const pendingItemsBox =
    document.getElementById('pendingItems');

const pendingCount =
    document.getElementById('pendingCount');

const pendingPagination =
    document.getElementById('pendingPagination');

const pendingTab =
    document.getElementById('pendingTab');

const addedTab =
    document.getElementById('addedTab');

const deletedTab =
    document.getElementById('deletedTab');

const pendingSection =
    document.getElementById('pendingSection');

const addedSection =
    document.getElementById('addedSection');

const deletedSection =
    document.getElementById('deletedSection');

const pendingSearch =
    document.getElementById('pendingSearch');

const addedSearch =
    document.getElementById('addedSearch');

const deletedSearch =
    document.getElementById('deletedSearch');

const clearPendingSearch =
    document.getElementById('clearPendingSearch');

const clearAddedSearch =
    document.getElementById('clearAddedSearch');

const clearDeletedSearch =
    document.getElementById('clearDeletedSearch');

const pendingSearchInfo =
    document.getElementById('pendingSearchInfo');

const addedSearchInfo =
    document.getElementById('addedSearchInfo');

const deletedSearchInfo =
    document.getElementById('deletedSearchInfo');

const addedItemsBox =
    document.getElementById('addedItems');

const deletedItemsBox =
    document.getElementById('deletedItems');

const addedCount =
    document.getElementById('addedCount');

const addedPagination =
    document.getElementById('addedPagination');

const deletedPagination =
    document.getElementById('deletedPagination');

const pendingTabCount =
    document.getElementById('pendingTabCount');

const addedTabCount =
    document.getElementById('addedTabCount');

const deletedTabCount =
    document.getElementById('deletedTabCount');

const quickAddForm =
    document.getElementById('quickAddForm');

const quantityInput =
    document.getElementById('quantity');


let pendingItems = [];
let addedItems = [];
let deletedItems = [];

let pendingPage = 1;
let addedPage = 1;
let deletedPage = 1;

const pendingPerPage = 5;
const addedPerPage = 5;
const deletedPerPage = 5;

let pendingSearchTerm = '';
let addedSearchTerm = '';
let deletedSearchTerm = '';

let editingItemId = null;

let deletingItemId = null;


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

        const responseText =
            await response.text();

        console.log(
            'Categories API status:',
            response.status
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

            data =
                JSON.parse(responseText);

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

        const categories =
            Array.isArray(data.categories)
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

            option.value =
                category.id;

            const level =
                parseInt(
                    category.level || 0,
                    10
                );

            option.textContent =
                '— '.repeat(level) +
                category.name;

            option.dataset.fullName =
                category.full_name ||
                category.name;

            option.dataset.categoryName =
                category.name || '';

            categorySelect.appendChild(
                option
            );

        });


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

        const response =
            await fetch(
                API_BASE +
                'woocommerce-products.php?search=' +
                encodeURIComponent(query),
                {
                    signal:
                        state.controller.signal,

                    credentials:
                        'same-origin',

                    headers: {
                        'Accept':
                            'application/json'
                    }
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
                result.message ||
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

        if (
            error.name === 'AbortError'
        ) {

            return;

        }


        console.error(
            'Product search error:',
            error
        );


        productDropdown.innerHTML =
            '<div class="product-search-message">' +
            escapeHtml(
                error.message ||
                'Product search failed.'
            ) +
            '</div>';

        productDropdown.hidden =
            false;

    }

}


/* -------------------------------------------------------
   Render Products
------------------------------------------------------- */

function renderProducts(products) {

    state.products =
        products;

    state.activeIndex =
        -1;

    productDropdown.innerHTML =
        '';


    if (!products.length) {

        productDropdown.innerHTML =
            '<div class="product-search-message">' +
            'No existing WooCommerce product found. ' +
            'This will be treated as a new product.' +
            '</div>';

        productDropdown.hidden =
            false;

        setNewProductMode();

        return;

    }


    products.forEach(
        (product, index) => {

            const button =
                document.createElement(
                    'button'
                );

            button.type =
                'button';

            button.className =
                'product-option';

            button.dataset.index =
                index;


            const info =
                document.createElement(
                    'div'
                );

            info.className =
                'product-option-info';


            const name =
                document.createElement(
                    'span'
                );

            name.className =
                'product-option-name';

            name.textContent =
                product.name || '';


            const meta =
                document.createElement(
                    'span'
                );

            meta.className =
                'product-option-meta';

            meta.textContent =
                product.sku
                    ? 'SKU: ' +
                      product.sku
                    : 'No SKU';


            info.appendChild(name);

            info.appendChild(meta);


            const price =
                document.createElement(
                    'span'
                );

            price.className =
                'product-option-price';

            price.textContent =
                '$' +
                Number(
                    product.price || 0
                ).toFixed(2);


            button.appendChild(info);

            button.appendChild(price);


            button.addEventListener(
                'click',
                () => selectProduct(product)
            );


            productDropdown.appendChild(
                button
            );

        }
    );


    productDropdown.hidden =
        false;

}


/* -------------------------------------------------------
   Select Existing Product
------------------------------------------------------- */

function selectProduct(product) {

    state.selectedProduct =
        product;


    productId.value =
        product.id || '';


    productInput.value =
        product.name || '';


    /*
     * CATEGORY
     */

    categorySelect.value =
        product.category_id || '';

    categorySelect.disabled =
        true;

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
        Number(
            product.price || 0
        ).toFixed(2);

    priceInput.readOnly =
        true;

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
        escapeHtml(
            product.name || ''
        ) +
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
        editingItemId
            ? 'Update Pending Item'
            : 'Save Quick Add Item';


    closeProductDropdown();
    window.dispatchEvent(new CustomEvent('quickadd:product-selected', {detail: product}));

}


/* -------------------------------------------------------
   New Product Mode
------------------------------------------------------- */

function setNewProductMode() {
    window.dispatchEvent(new CustomEvent('quickadd:product-selected', {detail: null}));

    state.selectedProduct =
        null;

    productId.value =
        '';


    categorySelect.disabled =
        false;

    categorySelect.classList.remove(
        'woocommerce-filled'
    );

    categoryReadonlyNote.classList.remove(
        'show'
    );


    priceInput.readOnly =
        false;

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
        editingItemId
            ? 'Update Pending Item'
            : 'Save Quick Add Item';

}


/* -------------------------------------------------------
   Close dropdown
------------------------------------------------------- */

function closeProductDropdown() {

    productDropdown.hidden =
        true;

    state.activeIndex =
        -1;

}


/* -------------------------------------------------------
   Escape HTML
------------------------------------------------------- */

function escapeHtml(value) {

    const div =
        document.createElement(
            'div'
        );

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

        const options = [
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
                    index ===
                    state.activeIndex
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

        const productSearch =
            document.getElementById(
                'productSearch'
            );

        if (
            productSearch &&
            !productSearch.contains(
                event.target
            )
        ) {

            closeProductDropdown();

        }

    }
);


/* -------------------------------------------------------
   Quantity buttons
------------------------------------------------------- */

document
    .querySelectorAll(
        '.quantity-button'
    )
    .forEach(
        button => {

            button.addEventListener(
                'click',
                function() {

                    let value =
                        Number(
                            quantityInput.value || 1
                        );

                    value += Number(
                        button.dataset.change
                    );

                    value =
                        Math.max(
                            1,
                            Math.floor(value)
                        );

                    quantityInput.value =
                        value;

                }
            );

        }
    );


/* -------------------------------------------------------
   Quantity manual input
------------------------------------------------------- */

quantityInput.addEventListener(
    'input',
    function() {

        let value =
            parseInt(
                this.value,
                10
            );

        if (
            isNaN(value) ||
            value < 1
        ) {

            this.value =
                1;

            return;

        }

        this.value =
            value;

    }
);


/* -------------------------------------------------------
   Pending Quick Add API
------------------------------------------------------- */

async function pendingApi(
    action,
    payload = {}
) {

    if (
        action === 'list'
    ) {

        const response =
            await fetch(
                API_BASE +
                'quick-add-items.php?action=list&status=' +
                encodeURIComponent(payload.status || 'pending'),
                {
                    method: 'GET',

                    credentials:
                        'same-origin',

                    headers: {
                        'Accept':
                            'application/json'
                    },

                    cache:
                        'no-store'
                }
            );


        const result =
            await response.json();


        if (
            !response.ok ||
            !result.success
        ) {

            throw new Error(
                result.message ||
                result.error ||
                'Unable to load pending items.'
            );

        }


        return result;

    }


    const response =
        await fetch(
            API_BASE +
            'quick-add-items.php',
            {
                method: 'POST',

                credentials:
                    'same-origin',

                headers: {
                    'Accept':
                        'application/json',

                    'Content-Type':
                        'application/json'
                },

                body:
                    JSON.stringify({
                        action:
                            action,

                        ...payload,
                        csrf_token: QUICK_ADD_CSRF
                    })
            }
        );


    const result =
        await response.json();


    if (
        !response.ok ||
        !result.success
    ) {

        throw new Error(
            result.message ||
            result.error ||
            'Request failed.'
        );

    }


    return result;

}


/* -------------------------------------------------------
   Load Pending Items
------------------------------------------------------- */

async function loadPendingItems() {

    pendingItemsBox.innerHTML =
        '<div class="pending-loading">Loading pending items...</div>';

    try {
        const result = await pendingApi('list', { status: 'pending' });
        const responseData = result.data || result;

        pendingItems =
            Array.isArray(responseData.items)
                ? responseData.items
                : [];

        pendingPage = 1;
        renderPendingItems();
        updateTabCounts();

    } catch (error) {
        console.error('Pending items error:', error);

        pendingItemsBox.innerHTML =
            '<div class="pending-empty">' +
            escapeHtml(error.message || 'Unable to load pending items.') +
            '</div>';

        pendingPagination.innerHTML = '';
        pendingCount.textContent = '0 items';
        pendingTabCount.textContent = '0';
    }
}

async function loadAddedItems() {

    addedItemsBox.innerHTML =
        '<div class="pending-loading">Loading added items...</div>';

    try {
        const result = await pendingApi('list', { status: 'added' });
        const responseData = result.data || result;

        addedItems =
            Array.isArray(responseData.items)
                ? responseData.items
                : [];

        addedPage = 1;
        renderAddedItems();
        updateTabCounts();

    } catch (error) {
        console.error('Added items error:', error);

        addedItemsBox.innerHTML =
            '<div class="pending-empty">' +
            escapeHtml(error.message || 'Unable to load added items.') +
            '</div>';

        addedPagination.innerHTML = '';
        addedCount.textContent = '0 items';
        addedTabCount.textContent = '0';
    }
}

async function loadDeletedItems() {
    deletedItemsBox.innerHTML = '<div class="pending-loading">Loading deleted items...</div>';
    try {
        const result = await pendingApi('list', { status: 'deleted' });
        const responseData = result.data || result;
        deletedItems = Array.isArray(responseData.items) ? responseData.items : [];
        deletedPage = 1;
        renderDeletedItems();
        updateTabCounts();
    } catch (error) {
        console.error('Deleted items error:', error);
        deletedItemsBox.innerHTML = '<div class="pending-empty">' + escapeHtml(error.message || 'Unable to load deleted items.') + '</div>';
        deletedPagination.innerHTML = '';
        deletedCount.textContent = '0 items';
        deletedTabCount.textContent = '0';
    }
}


function updateTabCounts() {
    pendingTabCount.textContent = pendingItems.length;
    addedTabCount.textContent = addedItems.length;
    deletedTabCount.textContent = deletedItems.length;

    pendingCount.textContent =
        pendingItems.length +
        (pendingItems.length === 1 ? ' item' : ' items');

    addedCount.textContent =
        addedItems.length +
        (addedItems.length === 1 ? ' item' : ' items');

    deletedCount.textContent =
        deletedItems.length +
        (deletedItems.length === 1 ? ' item' : ' items');
}

function getSearchableText(item) {
    return [
        item.product_name,
        item.category_name,
        item.container_id,
        item.added_date,
        item.added_by,
        item.edited_by,
        item.deleted_by,
        item.created_at,
        item.updated_at,
        item.added_at,
        item.edited_at,
        item.deleted_at,
        item.woocommerce_product_id,
        item.product_id
    ]
        .map(value => String(value ?? ''))
        .join(' ')
        .toLowerCase();
}

function filterItems(items, term) {
    const search = String(term || '').trim().toLowerCase();

    if (!search) {
        return items;
    }

    return items.filter(item =>
        getSearchableText(item).includes(search)
    );
}

function renderPagination(container, currentPage, totalPages, onPage) {

    container.innerHTML = '';

    if (totalPages <= 1) {
        return;
    }

    const previous = document.createElement('button');
    previous.type = 'button';
    previous.textContent = '‹';
    previous.disabled = currentPage === 1;
    previous.addEventListener('click', () => onPage(currentPage - 1));
    container.appendChild(previous);

    for (let page = 1; page <= totalPages; page++) {

        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = page;

        if (page === currentPage) {
            button.classList.add('active');
        }

        button.addEventListener('click', () => onPage(page));
        container.appendChild(button);
    }

    const next = document.createElement('button');
    next.type = 'button';
    next.textContent = '›';
    next.disabled = currentPage === totalPages;
    next.addEventListener('click', () => onPage(currentPage + 1));
    container.appendChild(next);
}

/* -------------------------------------------------------
   Render Pending Items
------------------------------------------------------- */

function renderMobileAccordionItems(items, type) {
    let html = '<div class="quick-add-mobile-list">';

    items.forEach(item => {
        const quantity = Math.max(1, Number(item.quantity || 1));
        const price = Number(item.price || 0);
        const totalValue = quantity * price;
        const itemId = escapeHtml(item.id);

        const isPending = type === 'pending';
        const isAdded = type === 'added';
        const isDeleted = type === 'deleted';

        html += '<div class="quick-add-mobile-item" data-mobile-id="' + itemId + '">';

        html += '<button type="button" class="quick-add-mobile-summary" data-accordion-id="' + itemId + '" aria-expanded="false">';
        html += '<span class="quick-add-mobile-arrow" aria-hidden="true">▼</span>';
        html += '<span class="quick-add-mobile-product">' +
            '<span class="pending-product-name">' + escapeHtml(item.product_name || '') + '</span>';

        if (isAdded && item.woocommerce_product_id) {
            html += '<span class="pending-subtext">WooCommerce Product #' + escapeHtml(item.woocommerce_product_id) + '</span>';
        } else if (item.product_id) {
            html += '<span class="pending-subtext">Existing WooCommerce product #' + escapeHtml(item.product_id) + '</span>';
        } else {
            html += '<span class="pending-subtext">New WooCommerce product</span>';
        }

        if (item.batch_id || item.batch_mode) html += '<span class="pending-subtext">' + (item.batch_id ? 'Batch #' + escapeHtml(item.batch_id) : 'New batch price') + '</span>';

        html += '</span>';

        html += '<span class="quick-add-mobile-qty">' +
            '<span class="mobile-label">Qty</span>' +
            '<strong>' + quantity + '</strong>' +
            '<span class="mobile-price">$' + price.toFixed(2) + '</span>' +
            '</span>';

        html += '<span class="quick-add-mobile-total">' +
            '<span class="mobile-label">Total</span>' +
            '<strong>$' + totalValue.toFixed(2) + '</strong>' +
            '</span>';

        html += '</button>';

        html += '<div class="quick-add-mobile-content" hidden>';
        html += '<div class="quick-add-mobile-details">';

        html += '<div class="mobile-detail-row"><span>Category</span><strong>' + escapeHtml(item.category_name || '-') + '</strong></div>';
        html += '<div class="mobile-detail-row"><span>Container</span><strong>' + escapeHtml(item.container_id || '-') + '</strong></div>';
        html += '<div class="mobile-detail-row"><span>Added Date</span><strong>' + escapeHtml(item.added_date || '-') + '</strong></div>';
        html += '<div class="mobile-detail-row"><span>Added By</span><strong>' + escapeHtml(item.added_by || '-') + '</strong></div>';
        html += '<div class="mobile-detail-row"><span>Edited By</span><strong>' + escapeHtml(item.edited_by || '-') + '</strong></div>';

        if (item.edited_at) {
            html += '<div class="mobile-detail-row"><span>Edited At</span><strong>' + escapeHtml(item.edited_at) + '</strong></div>';
        }

        if (isAdded) {
            html += '<div class="mobile-detail-row"><span>Status</span><strong><span class="added-status">Added</span></strong></div>';
            if (item.added_at) {
                html += '<div class="mobile-detail-row"><span>Added At</span><strong>' + escapeHtml(item.added_at) + '</strong></div>';
            }
            if (item.woocommerce_product_id) {
                html += '<div class="mobile-detail-row"><span>WooCommerce ID</span><strong>#' + escapeHtml(item.woocommerce_product_id) + '</strong></div>';
            }
        }

        if (isDeleted) {
            html += '<div class="mobile-detail-row"><span>Deleted By</span><strong>' + escapeHtml(item.deleted_by || '-') + '</strong></div>';
            html += '<div class="mobile-detail-row"><span>Deleted At</span><strong>' + escapeHtml(item.deleted_at || '-') + '</strong></div>';
            html += '<div class="mobile-detail-row"><span>Status</span><strong><span class="deleted-status">Deleted</span></strong></div>';
        }

        if (isPending) {
            html += '<div class="quick-add-mobile-actions">';
            html += '<button type="button" class="pending-action pending-woocommerce mobile-woocommerce" data-id="' + itemId + '">Add to WooCommerce</button>';
            html += '<button type="button" class="pending-action pending-edit mobile-edit" data-id="' + itemId + '">Edit</button>';
            html += '<button type="button" class="pending-action pending-delete mobile-delete" data-id="' + itemId + '">Delete</button>';
            html += '</div>';
        }

        html += '</div></div></div>';
    });

    html += '</div>';
    return html;
}

function bindMobileAccordionEvents(container) {
    container.querySelectorAll('.quick-add-mobile-summary').forEach(button => {
        button.addEventListener('click', () => {
            const item = button.closest('.quick-add-mobile-item');
            if (!item) return;

            const content = item.querySelector('.quick-add-mobile-content');
            const arrow = item.querySelector('.quick-add-mobile-arrow');
            const isOpen = button.getAttribute('aria-expanded') === 'true';

            button.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
            item.classList.toggle('open', !isOpen);
            arrow.textContent = isOpen ? '▼' : '▲';

            if (content) {
                content.hidden = isOpen;
            }
        });
    });
}

function bindPendingMobileActions(container) {
    container.querySelectorAll('.mobile-edit').forEach(button => {
        button.addEventListener('click', () =>
            editPendingItem(Number(button.dataset.id))
        );
    });

    container.querySelectorAll('.mobile-delete').forEach(button => {
        button.addEventListener('click', () =>
            openDeleteModal(Number(button.dataset.id))
        );
    });

    container.querySelectorAll('.mobile-woocommerce').forEach(button => {
        button.addEventListener('click', () =>
            addPendingItemToWooCommerce(Number(button.dataset.id), button)
        );
    });
}

function renderPendingItems() {
    const filteredItems = filterItems(pendingItems, pendingSearchTerm);
    const total = filteredItems.length;

    pendingCount.textContent = total + (total === 1 ? ' item' : ' items');

    if (!total) {
        pendingItemsBox.innerHTML = '<div class="pending-empty">No pending Quick Add items.</div>';
        pendingPagination.innerHTML = '';
        return;
    }

    const totalPages = Math.ceil(total / pendingPerPage);
    pendingPage = Math.max(1, Math.min(pendingPage, totalPages));

    const start = (pendingPage - 1) * pendingPerPage;
    const pageItems = filteredItems.slice(start, start + pendingPerPage);

    let html = '<div class="pending-table-wrap quick-add-desktop-list"><table class="pending-table"><thead><tr>' +
        '<th>Product</th><th>Quantity</th><th>Price</th><th>Total</th><th>Category</th>' +
        '<th>Container</th><th>Added Date</th><th>Added By</th><th>Edited By</th><th>Actions</th>' +
        '</tr></thead><tbody>';

    pageItems.forEach(item => {
        const quantity = Math.max(1, Number(item.quantity || 1));
        const price = Number(item.price || 0);
        const totalValue = quantity * price;

        html += '<tr>';
        html += '<td><span class="pending-product-name">' + escapeHtml(item.product_name || '') + '</span>' +
            ((item.batch_id || item.batch_mode) ? '<span class="pending-subtext">' + (item.batch_id ? 'Batch #' + escapeHtml(item.batch_id) : 'New batch price') + '</span>' : '') +
            '<span class="pending-subtext">' +
            (item.product_id ? 'Existing WooCommerce product #' + escapeHtml(item.product_id) : 'New WooCommerce product') +
            '</span></td>';
        html += '<td>' + quantity + '</td>';
        html += '<td>$' + price.toFixed(2) + '</td>';
        html += '<td>$' + totalValue.toFixed(2) + '</td>';
        html += '<td>' + escapeHtml(item.category_name || '-') + '</td>';
        html += '<td>' + escapeHtml(item.container_id || '-') + '</td>';
        html += '<td>' + escapeHtml(item.added_date || '-') + '</td>';
        html += '<td>' + escapeHtml(item.added_by || '-') + '</td>';
        html += '<td>' + escapeHtml(item.edited_by || '-') +
            (item.edited_at ? '<span class="woocommerce-id">' + escapeHtml(item.edited_at) + '</span>' : '') + '</td>';
        html += '<td><div class="pending-actions">' +
            '<button type="button" class="pending-action pending-woocommerce" data-id="' + escapeHtml(item.id) + '">Add to WooCommerce</button>' +
            '<button type="button" class="pending-action pending-edit" data-id="' + escapeHtml(item.id) + '">Edit</button>' +
            '<button type="button" class="pending-action pending-delete" data-id="' + escapeHtml(item.id) + '">Delete</button>' +
            '</div></td>';
        html += '</tr>';
    });

    html += '</tbody></table></div>';
    html += '<div class="quick-add-mobile-list-wrap">' + renderMobileAccordionItems(pageItems, 'pending') + '</div>';

    pendingItemsBox.innerHTML = html;

    pendingItemsBox.querySelectorAll('.pending-edit').forEach(button => {
        button.addEventListener('click', () => editPendingItem(Number(button.dataset.id)));
    });

    pendingItemsBox.querySelectorAll('.pending-delete').forEach(button => {
        button.addEventListener('click', () => openDeleteModal(Number(button.dataset.id)));
    });

    pendingItemsBox.querySelectorAll('.pending-woocommerce').forEach(button => {
        button.addEventListener('click', () => addPendingItemToWooCommerce(Number(button.dataset.id), button));
    });

    bindMobileAccordionEvents(pendingItemsBox);
    bindPendingMobileActions(pendingItemsBox);

    pendingSearchInfo.textContent = pendingSearchTerm.trim()
        ? 'Showing ' + total + ' matching item' + (total === 1 ? '' : 's') + '.'
        : '';

    renderPagination(pendingPagination, pendingPage, totalPages, page => {
        pendingPage = page;
        renderPendingItems();
    });
}

/* -------------------------------------------------------
   Render Added Items
------------------------------------------------------- */

function renderAddedItems() {
    const filteredItems = filterItems(addedItems, addedSearchTerm);
    const total = filteredItems.length;

    addedCount.textContent = total + (total === 1 ? ' item' : ' items');

    if (!total) {
        addedItemsBox.innerHTML = '<div class="pending-empty">' +
            (addedSearchTerm.trim() ? 'No Added Items match your search.' : 'No items have been added to WooCommerce yet.') +
            '</div>';
        addedPagination.innerHTML = '';
        addedSearchInfo.textContent = addedSearchTerm.trim() ? 'No matching items found.' : '';
        return;
    }

    const totalPages = Math.ceil(total / addedPerPage);
    addedPage = Math.max(1, Math.min(addedPage, totalPages));
    const start = (addedPage - 1) * addedPerPage;
    const pageItems = filteredItems.slice(start, start + addedPerPage);

    let html = '<div class="pending-table-wrap quick-add-desktop-list"><table class="pending-table"><thead><tr>' +
        '<th>Product</th><th>Quantity</th><th>Price</th><th>Total</th><th>Category</th>' +
        '<th>Container</th><th>Added Date</th><th>Added By</th><th>Edited By</th><th>Status</th>' +
        '</tr></thead><tbody>';

    pageItems.forEach(item => {
        const quantity = Math.max(1, Number(item.quantity || 1));
        const price = Number(item.price || 0);
        const totalValue = quantity * price;

        html += '<tr>';
        html += '<td><span class="pending-product-name">' + escapeHtml(item.product_name || '') + '</span>' +
            ((item.batch_id || item.batch_mode) ? '<span class="pending-subtext">' + (item.batch_id ? 'Batch #' + escapeHtml(item.batch_id) : 'New batch price') + '</span>' : '') +
            (item.woocommerce_product_id ? '<span class="woocommerce-id">WooCommerce Product #' + escapeHtml(item.woocommerce_product_id) + '</span>' : '') + '</td>';
        html += '<td>' + quantity + '</td>';
        html += '<td>$' + price.toFixed(2) + '</td>';
        html += '<td>$' + totalValue.toFixed(2) + '</td>';
        html += '<td>' + escapeHtml(item.category_name || '-') + '</td>';
        html += '<td>' + escapeHtml(item.container_id || '-') + '</td>';
        html += '<td>' + escapeHtml(item.added_date || '-') + '</td>';
        html += '<td>' + escapeHtml(item.added_by || '-') + '</td>';
        html += '<td>' + escapeHtml(item.edited_by || '-') +
            (item.edited_at ? '<span class="woocommerce-id">' + escapeHtml(item.edited_at) + '</span>' : '') + '</td>';
        html += '<td><span class="added-status">Added</span>' +
            (item.added_at ? '<span class="woocommerce-id">' + escapeHtml(item.added_at) + '</span>' : '') + '</td>';
        html += '</tr>';
    });

    html += '</tbody></table></div>';
    html += '<div class="quick-add-mobile-list-wrap">' + renderMobileAccordionItems(pageItems, 'added') + '</div>';

    addedItemsBox.innerHTML = html;
    bindMobileAccordionEvents(addedItemsBox);

    addedSearchInfo.textContent = addedSearchTerm.trim()
        ? 'Showing ' + total + ' matching item' + (total === 1 ? '' : 's') + '.'
        : '';

    renderPagination(addedPagination, addedPage, totalPages, page => {
        addedPage = page;
        renderAddedItems();
    });
}

/* -------------------------------------------------------
   Render Deleted Items
------------------------------------------------------- */

function renderDeletedItems() {
    const filteredItems = filterItems(deletedItems, deletedSearchTerm);
    const total = filteredItems.length;

    deletedCount.textContent = total + (total === 1 ? ' item' : ' items');

    if (!total) {
        deletedItemsBox.innerHTML = '<div class="pending-empty">' +
            (deletedSearchTerm.trim() ? 'No Deleted Items match your search.' : 'No deleted Quick Add items.') +
            '</div>';
        deletedPagination.innerHTML = '';
        deletedSearchInfo.textContent = deletedSearchTerm.trim() ? 'No matching items found.' : '';
        return;
    }

    const totalPages = Math.ceil(total / deletedPerPage);
    deletedPage = Math.max(1, Math.min(deletedPage, totalPages));
    const start = (deletedPage - 1) * deletedPerPage;
    const pageItems = filteredItems.slice(start, start + deletedPerPage);

    let html = '<div class="pending-table-wrap quick-add-desktop-list"><table class="pending-table"><thead><tr>' +
        '<th>Product</th><th>Quantity</th><th>Price</th><th>Total</th><th>Category</th>' +
        '<th>Container</th><th>Added Date</th><th>Added By</th><th>Edited By</th>' +
        '<th>Deleted By</th><th>Deleted At</th><th>Status</th></tr></thead><tbody>';

    pageItems.forEach(item => {
        const quantity = Math.max(1, Number(item.quantity || 1));
        const price = Number(item.price || 0);
        const totalValue = quantity * price;

        html += '<tr>';
        html += '<td><span class="pending-product-name">' + escapeHtml(item.product_name || '') + '</span>' +
            ((item.batch_id || item.batch_mode) ? '<span class="pending-subtext">' + (item.batch_id ? 'Batch #' + escapeHtml(item.batch_id) : 'New batch price') + '</span>' : '') +
            (item.product_id ? '<span class="woocommerce-id">Product #' + escapeHtml(item.product_id) + '</span>' : '') + '</td>';
        html += '<td>' + quantity + '</td>';
        html += '<td>$' + price.toFixed(2) + '</td>';
        html += '<td>$' + totalValue.toFixed(2) + '</td>';
        html += '<td>' + escapeHtml(item.category_name || '-') + '</td>';
        html += '<td>' + escapeHtml(item.container_id || '-') + '</td>';
        html += '<td>' + escapeHtml(item.added_date || '-') + '</td>';
        html += '<td>' + escapeHtml(item.added_by || '-') + '</td>';
        html += '<td>' + escapeHtml(item.edited_by || '-') +
            (item.edited_at ? '<span class="woocommerce-id">' + escapeHtml(item.edited_at) + '</span>' : '') + '</td>';
        html += '<td>' + escapeHtml(item.deleted_by || '-') + '</td>';
        html += '<td>' + escapeHtml(item.deleted_at || '-') + '</td>';
        html += '<td><span class="deleted-status">Deleted</span></td>';
        html += '</tr>';
    });

    html += '</tbody></table></div>';
    html += '<div class="quick-add-mobile-list-wrap">' + renderMobileAccordionItems(pageItems, 'deleted') + '</div>';

    deletedItemsBox.innerHTML = html;
    bindMobileAccordionEvents(deletedItemsBox);

    deletedSearchInfo.textContent = deletedSearchTerm.trim()
        ? 'Showing ' + total + ' matching item' + (total === 1 ? '' : 's') + '.'
        : '';

    renderPagination(deletedPagination, deletedPage, totalPages, page => {
        deletedPage = page;
        renderDeletedItems();
    });
}

function switchQuickAddTab(tab) {
    const showAdded = tab === 'added';
    const showDeleted = tab === 'deleted';

    pendingSection.style.display = (!showAdded && !showDeleted) ? 'block' : 'none';
    addedSection.style.display = showAdded ? 'block' : 'none';
    deletedSection.style.display = showDeleted ? 'block' : 'none';

    pendingTab.classList.toggle('active', !showAdded && !showDeleted);
    addedTab.classList.toggle('active', showAdded);
    deletedTab.classList.toggle('active', showDeleted);
}

pendingTab.addEventListener(
    'click',
    () => switchQuickAddTab('pending')
);

addedTab.addEventListener(
    'click',
    () => switchQuickAddTab('added')
);

deletedTab.addEventListener(
    'click',
    () => switchQuickAddTab('deleted')
);

pendingSearch.addEventListener(
    'input',
    function() {
        pendingSearchTerm = this.value;
        pendingPage = 1;
        renderPendingItems();
    }
);

addedSearch.addEventListener(
    'input',
    function() {
        addedSearchTerm = this.value;
        addedPage = 1;
        renderAddedItems();
    }
);

deletedSearch.addEventListener(
    'input',
    function() {
        deletedSearchTerm = this.value;
        deletedPage = 1;
        renderDeletedItems();
    }
);

clearPendingSearch.addEventListener(
    'click',
    function() {
        pendingSearch.value = '';
        pendingSearchTerm = '';
        pendingPage = 1;
        renderPendingItems();
        pendingSearch.focus();
    }
);

clearAddedSearch.addEventListener(
    'click',
    function() {
        addedSearch.value = '';
        addedSearchTerm = '';
        addedPage = 1;
        renderAddedItems();
        addedSearch.focus();
    }
);

clearDeletedSearch.addEventListener(
    'click',
    function() {
        deletedSearch.value = '';
        deletedSearchTerm = '';
        deletedPage = 1;
        renderDeletedItems();
        deletedSearch.focus();
    }
);


/* -------------------------------------------------------
   Edit Pending Item
------------------------------------------------------- */

function populateEditCategories(selectedId) {

    editCategory.innerHTML =
        categorySelect.innerHTML;

    editCategory.value =
        selectedId || '';
}

function closeEditModal() {

    quickEditModal.classList.remove('show');
    quickEditModal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';

    editItemId.value = '';
    editingItemId = null;
}

function editPendingItem(id) {

    const item =
        pendingItems.find(
            row => Number(row.id) === Number(id)
        );

    if (!item) {
        showMessage(
            'Pending item could not be found.',
            'error'
        );
        return;
    }

    editingItemId = Number(item.id);
    editItemId.value = Number(item.id);
    editProductId.value = item.product_id || '';

    editProductName.value =
        item.product_name || '';

    editContainer.value =
        item.container_id || '';
    editContainer.dispatchEvent(new Event('input'));

    editQuantity.value =
        Math.max(1, Number(item.quantity || 1));

    editPrice.value =
        Number(item.price || 0).toFixed(2);

    editAddedDate.value =
        item.added_date || '';

    populateEditCategories(item.category_id || '');

    if (item.product_id) {

        editProductName.readOnly = true;
        editProductName.classList.add('woocommerce-filled');

        editProductInfo.innerHTML =
            '<strong>Existing WooCommerce product</strong>' +
            '<span class="quick-edit-product-meta">' +
            'WooCommerce Product ID: #' +
            escapeHtml(item.product_id) +
            '</span>';

        editProductInfo.style.display = 'block';

        editCategory.disabled = true;
        editCategory.classList.add('woocommerce-filled');
        editCategoryNote.classList.add('show');

        editPrice.readOnly = true;
        editPrice.classList.add('woocommerce-filled');
        editPriceNote.classList.add('show');

    } else {

        editProductName.readOnly = false;
        editProductName.classList.remove('woocommerce-filled');

        editProductInfo.style.display = 'none';
        editProductInfo.innerHTML = '';

        editCategory.disabled = false;
        editCategory.classList.remove('woocommerce-filled');
        editCategoryNote.classList.remove('show');

        editPrice.readOnly = false;
        editPrice.classList.remove('woocommerce-filled');
        editPriceNote.classList.remove('show');
    }

    window.dispatchEvent(new CustomEvent('quickadd:edit-item', {detail: item}));
    quickEditModal.classList.add('show');
    quickEditModal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';

    window.setTimeout(function() {
        if (!editProductName.readOnly) {
            editProductName.focus();
        } else {
            editContainer.focus();
        }
    }, 50);
}

function openEditModalForCurrentItem() {
    if (editingItemId) {
        editPendingItem(editingItemId);
    }
}

/* -------------------------------------------------------
   Delete Pending Item
------------------------------------------------------- */

function openDeleteModal(id) {

    const item =
        pendingItems.find(
            row => Number(row.id) === Number(id)
        );

    if (!item) {
        showMessage(
            'Pending item could not be found.',
            'error'
        );
        return;
    }

    deletingItemId = Number(item.id);

    quickDeleteItem.innerHTML =
        '<strong>' +
        escapeHtml(item.product_name || 'Unnamed product') +
        '</strong>' +
        '<span class="quick-delete-item-meta">' +
        'Quantity: ' + escapeHtml(item.quantity || 1) +
        ' &nbsp;•&nbsp; Price: $' +
        escapeHtml(Number(item.price || 0).toFixed(2)) +
        (item.container_id
            ? ' &nbsp;•&nbsp; Container: ' + escapeHtml(item.container_id)
            : '') +
        '</span>';

    quickDeleteConfirm.disabled = false;
    quickDeleteConfirm.textContent = 'Delete Item';

    quickDeleteModal.classList.add('show');
    quickDeleteModal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';

    window.setTimeout(function() {
        quickDeleteConfirm.focus();
    }, 50);
}

function closeDeleteModal() {

    quickDeleteModal.classList.remove('show');
    quickDeleteModal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';

    deletingItemId = null;

    quickDeleteItem.innerHTML = '';
    quickDeleteConfirm.disabled = false;
    quickDeleteConfirm.textContent = 'Delete Item';
}

async function confirmDeletePendingItem() {

    const id = Number(deletingItemId || 0);

    if (!id) {
        closeDeleteModal();
        return;
    }

    quickDeleteConfirm.disabled = true;
    quickDeleteConfirm.textContent = 'Deleting...';

    try {

        const result =
            await pendingApi(
                'delete',
                {
                    id: id
                }
            );

        closeDeleteModal();

        if (
            editingItemId &&
            Number(editingItemId) === id
        ) {
            closeEditModal();
            editingItemId = null;
        }

        showMessage(
            result.message ||
            'Pending item deleted successfully.',
            'success'
        );

        await Promise.all([
            loadPendingItems(),
            loadAddedItems(),
            loadDeletedItems()
        ]);

    } catch (error) {

        console.error(
            'Delete pending item error:',
            error
        );

        quickDeleteConfirm.disabled = false;
        quickDeleteConfirm.textContent = 'Delete Item';

        showMessage(
            error.message ||
            'Unable to delete pending item.',
            'error'
        );
    }
}


/* -------------------------------------------------------
   Add Pending Item To WooCommerce
------------------------------------------------------- */

async function addPendingItemToWooCommerce(
    id,
    button
) {

    const item =
        pendingItems.find(
            row =>
                Number(row.id) ===
                Number(id)
        );


    if (!item) {

        showMessage(
            'Pending item could not be found.',
            'error'
        );

        return;

    }


    const confirmed =
        window.confirm(
            'Add "' +
            (item.product_name || 'this item') +
            '" to WooCommerce?'
        );


    if (!confirmed) {

        return;

    }


    const originalText =
        button.textContent;


    button.disabled =
        true;

    button.textContent =
        'Adding...';


    try {

        /*
         * This API will be created separately.
         *
         * It will:
         * - update existing product stock OR
         * - create a new WooCommerce product
         * - delete the pending DB record after success
         */

        const response =
            await fetch(
                API_BASE +
                'add-to-woocommerce.php',
                {
                    method: 'POST',

                    credentials:
                        'same-origin',

                    headers: {
                        'Accept':
                            'application/json',

                        'Content-Type':
                            'application/json'
                    },

                    body:
                        JSON.stringify({
                            id: id,
                            csrf_token: QUICK_ADD_CSRF
                        })
                }
            );


        const result =
            await response.json();


        if (
            !response.ok ||
            !result.success
        ) {

            throw new Error(
                result.message ||
                result.error ||
                'Unable to add item to WooCommerce.'
            );

        }


        showMessage(
            result.message ||
            'Item successfully added to WooCommerce.',
            'success'
        );


        await Promise.all([
            loadPendingItems(),
            loadAddedItems(),
            loadDeletedItems()
        ]);


    } catch (error) {

        console.error(
            'Add to WooCommerce error:',
            error
        );


        showMessage(
            error.message ||
            'Unable to add item to WooCommerce.',
            'error'
        );


        button.disabled =
            false;

        button.textContent =
            originalText;

    }

}


/* -------------------------------------------------------
   Reset Form
------------------------------------------------------- */

function resetQuickAddForm() {

    quickAddForm.reset();


    editingItemId =
        null;


    productId.value =
        '';


    state.selectedProduct =
        null;


    categorySelect.disabled =
        false;

    categorySelect.classList.remove(
        'woocommerce-filled'
    );

    categoryReadonlyNote.classList.remove(
        'show'
    );


    priceInput.readOnly =
        false;

    priceInput.classList.remove(
        'woocommerce-filled'
    );

    priceReadonlyNote.classList.remove(
        'show'
    );


    selectedProductBox.classList.remove(
        'show'
    );


    quantityInput.value =
        1;


    document.getElementById(
        'added_date'
    ).value =
        new Date()
            .toISOString()
            .slice(
                0,
                10
            );


    addedByInput.value =
        <?php
        echo json_encode(
            $current_username,
            JSON_HEX_TAG |
            JSON_HEX_AMP |
            JSON_HEX_APOS |
            JSON_HEX_QUOT
        );
        ?>;


    productMode.textContent =
        'New WooCommerce product';

    productMode.className =
        'product-mode new';


    saveButton.textContent =
        'Save Quick Add Item';


    cancelEditButton.style.display =
        'none';


    closeProductDropdown();

}


/* -------------------------------------------------------
   Delete Modal Controls
------------------------------------------------------- */

quickDeleteClose.addEventListener(
    'click',
    closeDeleteModal
);

quickDeleteCancel.addEventListener(
    'click',
    closeDeleteModal
);

quickDeleteModal.addEventListener(
    'click',
    function(event) {
        if (event.target === quickDeleteModal) {
            closeDeleteModal();
        }
    }
);

quickDeleteConfirm.addEventListener(
    'click',
    confirmDeletePendingItem
);


/* -------------------------------------------------------
   Edit Modal Controls
------------------------------------------------------- */

quickEditClose.addEventListener(
    'click',
    closeEditModal
);

quickEditCancel.addEventListener(
    'click',
    closeEditModal
);

quickEditModal.addEventListener(
    'click',
    function(event) {
        if (event.target === quickEditModal) {
            closeEditModal();
        }
    }
);

document.addEventListener(
    'keydown',
    function(event) {
        if (
            event.key === 'Escape' &&
            quickDeleteModal.classList.contains('show')
        ) {
            closeDeleteModal();
            return;
        }

        if (
            event.key === 'Escape' &&
            quickEditModal.classList.contains('show')
        ) {
            closeEditModal();
        }
    }
);

quickEditForm.addEventListener(
    'submit',
    async function(event) {

        event.preventDefault();

        const id = Number(editItemId.value || editingItemId);
        const productName = editProductName.value.trim();
        const quantity = parseInt(editQuantity.value, 10);
        const price = editPrice.value.trim() === ''
            ? '0.00'
            : editPrice.value.trim();
        const categoryId = editCategory.value || '';
        const addedDate = editAddedDate.value;

        if (!id) {
            showMessage('No pending item is selected.', 'error');
            return;
        }

        if (!productName) {
            showMessage('Product name is required.', 'error');
            return;
        }

        if (!categoryId) {
            showMessage('Please select a category.', 'error');
            return;
        }

        if (!addedDate) {
            showMessage('Added date is required.', 'error');
            return;
        }

        if (isNaN(quantity) || quantity < 1) {
            showMessage('Quantity must be at least 1.', 'error');
            return;
        }

        if (isNaN(Number(price)) || Number(price) < 0) {
            showMessage('Price cannot be negative.', 'error');
            return;
        }

        const selectedOption =
            editCategory.options[editCategory.selectedIndex];

        const payload = {
            id: id,
            batch_mode: document.getElementById('editBatchMode').checked,
            product_id: editProductId.value || null,
            product_name: productName,
            category_id: categoryId,
            category_name:
                selectedOption?.dataset.categoryName ||
                selectedOption?.text.trim() || '',
            quantity: quantity,
            price: Number(price).toFixed(2),
            container_id: editContainer.value.trim(),
            added_date: addedDate
        };

        quickEditSave.disabled = true;
        quickEditSave.textContent = 'Saving...';

        try {

            const result =
                await pendingApi('update', payload);

            closeEditModal();

            showMessage(
                result.message || 'Pending item updated successfully.',
                'success'
            );

            await Promise.all([
                loadPendingItems(),
                loadAddedItems()
            ]);

        } catch (error) {

            console.error(
                'Edit pending item error:',
                error
            );

            showMessage(
                error.message ||
                'Unable to update pending item.',
                'error'
            );

        } finally {
            quickEditSave.disabled = false;
            quickEditSave.textContent = 'Save Changes';
        }
    }
);


/* -------------------------------------------------------
   Form Submit
------------------------------------------------------- */

quickAddForm.addEventListener(
    'submit',
    async function(event) {

        event.preventDefault();


        saveButton.disabled =
            true;


        try {

            let quantity =
                parseInt(
                    quantityInput.value,
                    10
                );


            if (
                isNaN(quantity) ||
                quantity < 1
            ) {

                quantity =
                    1;

                quantityInput.value =
                    1;

            }


            let price =
                priceInput.value.trim();


            if (
                price === ''
            ) {

                price =
                    '0.00';

            }


            const data = {

                batch_mode: document.getElementById('newBatchMode').checked,

                product_id:
                    productId.value ||
                    null,

                product_name:
                    productInput.value.trim(),

                category_id:
                    categorySelect.value || null,

                category_name:
                    categorySelect.options[
                        categorySelect.selectedIndex
                    ]?.dataset.categoryName ||
                    categorySelect.options[
                        categorySelect.selectedIndex
                    ]?.text.trim() || '',

                quantity:
                    quantity,

                price:
                    price,

                container_id:
                    document.getElementById(
                        'container_id'
                    ).value.trim(),

                added_date:
                    document.getElementById(
                        'added_date'
                    ).value

            };


            if (
                !data.product_name
            ) {

                throw new Error(
                    'Product name is required.'
                );

            }


            if (
                !data.category_id
            ) {

                throw new Error(
                    'Please select a category.'
                );

            }


            if (
                !data.added_date
            ) {

                throw new Error(
                    'Added date is required.'
                );

            }


            if (
                Number(data.quantity) < 1
            ) {

                throw new Error(
                    'Quantity must be at least 1.'
                );

            }


            if (
                Number(data.price) < 0
            ) {

                throw new Error(
                    'Price cannot be negative.'
                );

            }


            let result;


            if (
                editingItemId
            ) {

                result =
                    await pendingApi(
                        'update',
                        {
                            id:
                                editingItemId,

                            ...data
                        }
                    );


            } else {

                result =
                    await pendingApi(
                        'save',
                        data
                    );

            }


            showMessage(
                result.message ||
                (
                    editingItemId
                        ? 'Pending item updated.'
                        : 'Quick Add item saved as pending.'
                ),
                'success'
            );


            resetQuickAddForm();


            await Promise.all([
            loadPendingItems(),
            loadAddedItems(),
            loadDeletedItems()
        ]);


        } catch (error) {

            console.error(
                'Quick Add save error:',
                error
            );


            showMessage(
                error.message ||
                'Unable to save pending item.',
                'error'
            );


        } finally {

            saveButton.disabled =
                false;

        }

    }
);


/* -------------------------------------------------------
   Initialisation
------------------------------------------------------- */

loadCategories();

setNewProductMode();

Promise.all([
    loadPendingItems(),
    loadAddedItems(),
    loadDeletedItems()
]);



</script>

<script src="js/dims-containers.js?v=<?php echo filemtime(__DIR__ . '/js/dims-containers.js'); ?>" defer></script>
<script src="js/quick-add-batches.js" defer></script>

</body>

</html>
