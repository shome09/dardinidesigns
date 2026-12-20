<?php
require_once 'auth.php';
requireLogin();
handleLogout();
require_once 'sale-dashboard-helpers.php';
$operation = bin2hex(random_bytes(16));
$_SESSION['manual_sale_operations'][$operation] = '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Make a Sale - Dardini Designs</title>
    <link rel="stylesheet" href="css/sale-create.css">
    <script src="js/sale-create.js" defer></script>
</head>
<body>
<main class="container">
    <header class="panel header"><div><h1>Make a Sale</h1><p>Create a manual WooCommerce order.</p></div><a class="btn secondary" href="sale-dashboard.php">Back to Sale Dashboard</a></header>
    <p id="saleMessage" role="alert" hidden></p>
    <form id="manualSale" data-operation="<?php echo $operation; ?>" data-csrf="<?php echo htmlspecialchars(sale_admin_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
        <fieldset class="panel" id="saleFields">
            <legend>Sale details</legend>
            <h2>Products</h2>
            <label for="productSearch">Search by product name or SKU</label>
            <input id="productSearch" type="search" maxlength="255" autocomplete="off" aria-describedby="searchStatus">
            <p id="searchStatus" role="status">Enter at least two characters.</p>
            <div id="searchResults"></div>
            <p>Prices apply to this order only. Stock is taken from the oldest available batches automatically.</p>
            <div class="table-wrap"><table><caption class="sr-only">Sale line items</caption><thead><tr><th>Product</th><th>Price tier</th><th>Unit price</th><th>Quantity</th><th>Line total</th><th>Action</th></tr></thead><tbody id="saleItems"></tbody></table></div>
            <p id="emptyCart">Search for a product to add your first line.</p>
            <p class="subtotal">Subtotal: <output id="saleSubtotal">0.00</output></p>
            <h2>Customer billing information</h2>
            <p>Shipping will use the same address.</p>
            <div class="grid">
            <?php foreach (['first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'phone' => 'Phone', 'address_1' => 'Street address', 'city' => 'City', 'state' => 'Province / State', 'postcode' => 'Postal code', 'country' => 'Country code'] as $field => $label): ?>
                <div><label for="billing_<?php echo $field; ?>"><?php echo $label; ?></label><input id="billing_<?php echo $field; ?>" name="billing[<?php echo $field; ?>]" data-billing="<?php echo $field; ?>" type="<?php echo $field === 'email' ? 'email' : ($field === 'phone' ? 'tel' : 'text'); ?>" maxlength="<?php echo $field === 'country' ? '2' : '255'; ?>" value="<?php echo $field === 'country' ? 'US' : ''; ?>" <?php echo $field === 'country' ? 'pattern="[A-Za-z]{2}"' : ''; ?> required></div>
            <?php endforeach; ?>
            </div>
            <h2>Order and payment</h2>
            <div class="grid"><div><label for="saleRep">Sale Rep</label><input id="saleRep" name="sale_rep" maxlength="255" required></div><div><label for="paymentState">Payment</label><select id="paymentState"><option value="unpaid">Unpaid / On hold</option><option value="paid">Paid / Processing</option></select></div></div>
            <p>No payment gateway will be charged.</p>
            <label for="saleNote">Private order note (optional)</label><textarea id="saleNote" maxlength="5000" rows="3"></textarea>
        </fieldset>
        <div class="actions"><button class="btn" id="createSale" type="submit" disabled>Create Sale</button><a class="btn secondary" href="sale-dashboard.php">Cancel</a></div>
        <noscript><p>Enable JavaScript to search products and create a sale.</p></noscript>
    </form>
</main>
</body>
</html>
