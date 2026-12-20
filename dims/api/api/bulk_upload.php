<?php
/**
 * API Endpoint for Bulk Product Upload via CSV
 * Requires Bearer Token Authentication & Admin/Manager role
 */

require_once __DIR__ . '/auth.php';

// Set JSON content type
header('Content-Type: application/json');

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
}

// Authenticate user
$apiUser = requireApiAuth();

// Check permission
requireApiAnyRole(['admin', 'manager']);

// Check if file was uploaded
if (!isset($_FILES['csv_file'])) {
    jsonResponse(['success' => false, 'error' => 'CSV file is required'], 400);
}

$file = $_FILES['csv_file'];

// Validate file
if ($file['error'] !== UPLOAD_ERR_OK) {
    jsonResponse(['success' => false, 'error' => 'File upload error: ' . getUploadErrorMessage($file['error'])], 400);
}

// Check file size (max 5MB)
$maxSize = 5 * 1024 * 1024;
if ($file['size'] > $maxSize) {
    jsonResponse(['success' => false, 'error' => 'File size exceeds 5MB limit'], 400);
}

// Check file type
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

$allowedTypes = ['text/csv', 'text/plain', 'application/vnd.ms-excel'];
if (!in_array($mimeType, $allowedTypes)) {
    jsonResponse(['success' => false, 'error' => 'Invalid file type. Only CSV files are allowed'], 400);
}

// Parse CSV
$csvData = [];
if (($handle = fopen($file['tmp_name'], 'r')) !== false) {
    $headers = null;
    $rowNum = 0;

    while (($row = fgetcsv($handle, 0, ',')) !== false) {
        $rowNum++;

        if ($rowNum === 1) {
            // First row contains headers
            $headers = array_map('strtolower', $row);
            continue;
        }

        $csvData[] = array_combine($headers, $row);
    }
    fclose($handle);
}

if (empty($csvData)) {
    jsonResponse(['success' => false, 'error' => 'CSV file is empty'], 400);
}

// Validate and insert products
$uploaded = 0;
$failed = 0;
$errors = [];

global $conn;

foreach ($csvData as $idx => $product) {
    $lineNum = $idx + 2; // +2 because of header row and 0-based indexing

    // Validate required fields
    if (empty($product['product_name'] ?? null) || empty($product['sku'] ?? null)) {
        $failed++;
        $errors[] = "Line $lineNum: Missing product_name or sku";
        continue;
    }

    // Prepare data
    $product_name = trim($product['product_name']);
    $sku = trim($product['sku']);
    $category = trim($product['category'] ?? '');
    $quantity = (int)($product['quantity'] ?? 0);
    $reorder_level = (int)($product['reorder_level'] ?? 10);
    $price = (float)($product['price'] ?? 0);
    $supplier = trim($product['supplier'] ?? '');
    $location = trim($product['location'] ?? '');
    $description = trim($product['description'] ?? '');
    $performa_date = isset($product['performa_date']) && !empty(trim($product['performa_date'])) ? trim($product['performa_date']) : null;
    $ship_date = isset($product['ship_date']) && !empty(trim($product['ship_date'])) ? trim($product['ship_date']) : null;
    $eta = isset($product['eta']) && !empty(trim($product['eta'])) ? trim($product['eta']) : null;
    $vendor = trim($product['vendor'] ?? '');
    $units_ordered = (int)($product['units_ordered'] ?? 0);
    $deposit = (float)($product['deposit'] ?? 0);
    $created_by = $apiUser['id'];

    // Validate dates
    $dateFields = ['performa_date', 'ship_date', 'eta'];
    foreach ($dateFields as $dateField) {
        $dateValue = $$dateField;
        if ($dateValue && !isValidDate($dateValue)) {
            $failed++;
            $errors[] = "Line $lineNum: Invalid date format in $dateField. Use YYYY-MM-DD";
            continue 2; // Continue outer loop
        }
    }

    // Check quantity is not negative
    if ($quantity < 0 || $reorder_level < 0 || $units_ordered < 0) {
        $failed++;
        $errors[] = "Line $lineNum: Quantities cannot be negative";
        continue;
    }

    // Insert product
    $stmt = $conn->prepare("
        INSERT INTO stock (
            product_name, sku, category, quantity, reorder_level,
            price, supplier, location, description, performa_date,
            ship_date, eta, vendor, units_ordered, deposit, created_by
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    if (!$stmt) {
        $failed++;
        $errors[] = "Line $lineNum: Database error - " . $conn->error;
        continue;
    }

    $stmt->bind_param(
        'sssiidsssssssddi',
        $product_name, $sku, $category, $quantity, $reorder_level,
        $price, $supplier, $location, $description, $performa_date,
        $ship_date, $eta, $vendor, $units_ordered, $deposit, $created_by
    );

    if (!$stmt->execute()) {
        $failed++;
        $errors[] = "Line $lineNum: " . $stmt->error;
        continue;
    }

    $uploaded++;
}

// Return results
$successCode = $failed > 0 ? 207 : 201; // 207 Multi-Status if partial success
jsonResponse([
    'success' => $uploaded > 0,
    'summary' => [
        'total' => count($csvData),
        'uploaded' => $uploaded,
        'failed' => $failed
    ],
    'errors' => $errors
], $successCode);

// Helper functions
function getUploadErrorMessage($errorCode) {
    $errors = [
        UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize',
        UPLOAD_ERR_FORM_SIZE => 'File exceeds max_file_size',
        UPLOAD_ERR_PARTIAL => 'File was partially uploaded',
        UPLOAD_ERR_NO_FILE => 'No file was uploaded',
        UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
        UPLOAD_ERR_CANT_WRITE => 'Failed to write file',
        UPLOAD_ERR_EXTENSION => 'Upload blocked by extension'
    ];
    return $errors[$errorCode] ?? 'Unknown error';
}

function isValidDate($date) {
    $d = \DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

?>
