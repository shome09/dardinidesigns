<?php
require_once 'config.php';

$result = $conn->query("SHOW TABLES LIKE 'suppliers'");
if ($result && $result->num_rows > 0) {
    echo "✓ Suppliers table EXISTS\n";
} else {
    echo "✗ Suppliers table DOES NOT EXIST\n";
}

$result2 = $conn->query("SHOW COLUMNS FROM shipping_freight LIKE 'supplier_id'");
if ($result2 && $result2->num_rows > 0) {
    echo "✓ supplier_id column exists in shipping_freight\n";
} else {
    echo "✗ supplier_id column DOES NOT exist in shipping_freight\n";
}
?>
