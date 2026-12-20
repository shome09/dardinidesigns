<?php
require_once dirname(__DIR__) . '/auth.php';
requireLogin();
require_once dirname(__DIR__) . '/wc_admin_api.php';
require_once dirname(__DIR__) . '/sale-dashboard-helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $search = $_GET['search'] ?? '';
        if (!is_string($search) || mb_strlen($search) > 255) throw new InvalidArgumentException('Enter a product name or SKU up to 255 characters.');
        $result = wc_admin_api_request('dardini-batches/manual-products', 'GET', ['search' => trim($search)]);
        if (empty($result['manual_sales']) || !isset($result['products'], $result['currency'])) {
            throw new WCAdminApiException('Install the updated manual-sale plugin before creating sales.');
        }
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_sale_admin_csrf();
        $input = json_decode($_POST['sale'] ?? '', true);
        if (!is_array($input)) throw new InvalidArgumentException('Invalid sale submission.');
        $operation = $input['operation_id'] ?? '';
        if (!is_string($operation) || !isset($_SESSION['manual_sale_operations'][$operation])) {
            throw new InvalidArgumentException('Reload the form to start a valid sale.');
        }
        $fingerprint = hash('sha256', json_encode($input));
        $previous = $_SESSION['manual_sale_operations'][$operation];
        if ($previous !== '' && !hash_equals($previous, $fingerprint)) {
            throw new InvalidArgumentException('Retry the original submission to confirm its result before starting another sale.');
        }
        $_SESSION['manual_sale_operations'][$operation] = $fingerprint;
        $result = wc_admin_api_request('dardini-batches/manual-orders', 'POST', $input);
        if (empty($result['id']) || empty($result['manual_sale'])) throw new WCAdminApiException('The sale could not be confirmed. Retry the same submission.');
        $_SESSION['sale_order_message'][(int) $result['id']] = ['type' => 'success', 'text' => 'Manual sale created. Confirmed total: ' . $result['currency'] . ' ' . $result['total']];
    } else {
        http_response_code(405);
        header('Allow: GET, POST');
        echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
        exit;
    }
    echo json_encode(['success' => true, 'data' => $result]);
} catch (InvalidArgumentException $error) {
    if (function_exists('admin_report_exception')) admin_report_exception($error);
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $error->getMessage(), 'retry' => false]);
} catch (WCAdminApiException $error) {
    if (function_exists('admin_report_exception')) admin_report_exception($error);
    $status = $error->getCode();
    $definite = in_array($status, [400, 401, 403, 404, 409], true);
    if (isset($operation) && in_array($status, [400, 409], true)) $_SESSION['manual_sale_operations'][$operation] = '';
    http_response_code($definite ? $status : 503);
    if ($status === 409 && (strpos($error->getMessage(), 'Insufficient available stock for ') !== false
        || strpos($error->getMessage(), 'Insufficient combined stock.') !== false)) {
        echo json_encode(['success' => false, 'message' => 'inventory not available to do this sale', 'retry' => false]);
        exit;
    }
    echo json_encode(['success' => false, 'message' => $status === 404
        ? 'Install the updated manual-sale plugin on the configured store.' : $error->getMessage(), 'retry' => !$definite]);
}
