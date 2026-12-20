<?php
/**
 * Upload Freight Documents API
 * Handles document and image uploads for freight records
 *
 * POST /api/upload_freight_documents.php
 * Request: FormData with freight_id and files[]
 *
 * @package dims-api
 * @subpackage freight
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');

// Capture errors as JSON
ini_set('display_errors', 0);
error_reporting(E_ALL);
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => "$errstr in $errfile:$errline"]);
    exit;
});

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once '../config.php';
require_once '../auth.php';

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

if (empty($_POST['freight_id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing freight_id']);
    exit;
}

$freight_id = intval($_POST['freight_id']);

// Verify freight exists
$check = $conn->prepare("SELECT id FROM shipping_freight WHERE id = ?");
$check->bind_param('i', $freight_id);
$check->execute();
if ($check->get_result()->num_rows === 0) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Freight not found']);
    $check->close();
    exit;
}
$check->close();

// Check if files were uploaded
if (empty($_FILES['files'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No files uploaded']);
    exit;
}

/**
 * Sanitize file name for safe storage
 */
function sanitizeFileName($filename) {
    // Remove any path components
    $filename = basename($filename);
    // Replace spaces and special chars with underscores
    $filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);
    // Remove multiple consecutive underscores
    $filename = preg_replace('/_+/', '_', $filename);
    return $filename;
}

try {
    $upload_dir = "../uploads/freight_{$freight_id}/";

    // Create directory if it doesn't exist
    if (!is_dir($upload_dir)) {
        if (!mkdir($upload_dir, 0755, true)) {
            throw new Exception("Failed to create upload directory");
        }
    }

    $allowed_extensions = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'];
    $uploaded_files = [];
    $errors = [];

    // Handle multiple files
    $files = $_FILES['files'];
    $file_count = count($files['name']);

    for ($i = 0; $i < $file_count; $i++) {
        // Skip if no file uploaded in this slot
        if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        // Check for upload errors
        if ($files['error'][$i] !== UPLOAD_ERR_OK) {
            $errors[] = "Upload error for file {$files['name'][$i]}: " . $files['error'][$i];
            continue;
        }

        // Validate file extension
        $file_extension = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
        if (!in_array($file_extension, $allowed_extensions)) {
            $errors[] = "Invalid file type for {$files['name'][$i]}. Allowed: " . implode(', ', $allowed_extensions);
            continue;
        }

        // Sanitize filename
        $original_name = $files['name'][$i];
        $sanitized_name = sanitizeFileName(pathinfo($original_name, PATHINFO_FILENAME)) . '.' . $file_extension;

        // Make filename unique if it already exists
        $target_file = $upload_dir . $sanitized_name;
        $counter = 1;
        while (file_exists($target_file)) {
            $sanitized_name = sanitizeFileName(pathinfo($original_name, PATHINFO_FILENAME)) . "_{$counter}." . $file_extension;
            $target_file = $upload_dir . $sanitized_name;
            $counter++;
        }

        // Move uploaded file
        if (!dimsMoveAuditedUpload($files['tmp_name'][$i], $target_file)) {
            $errors[] = "Failed to save file: {$original_name}";
            continue;
        }

        // Insert into database
        $stmt = $conn->prepare("
            INSERT INTO shipping_freight_documents
            (freight_id, document_type, document_name, file_path, file_size, uploaded_by)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $relative_path = "uploads/freight_{$freight_id}/{$sanitized_name}";
        $doc_type = 'custom';
        $file_size = filesize($target_file);
        $user_id = $_SESSION['user_id'] ?? 1;
        $stmt->bind_param('isssii', $freight_id, $doc_type, $sanitized_name, $relative_path, $file_size, $user_id);

        if (!$stmt->execute()) {
            // Delete uploaded file if DB insert fails
            unlink($target_file);
            $errors[] = "Database error for {$original_name}: " . $stmt->error;
            continue;
        }

        $uploaded_files[] = [
            'id' => $stmt->insert_id,
            'file_name' => $sanitized_name,
            'file_path' => $relative_path,
            'file_type' => $file_extension,
            'original_name' => $original_name
        ];

        $stmt->close();
    }

    // Prepare response
    if (empty($uploaded_files) && !empty($errors)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => 'No files uploaded successfully',
            'errors' => $errors
        ]);
    } else {
        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => count($uploaded_files) . ' file(s) uploaded successfully',
            'uploaded_files' => $uploaded_files,
            'errors' => $errors
        ]);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
