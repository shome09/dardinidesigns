<?php

require_once 'auth.php';

requireLogin();
handleLogout();

$message = '';
$messageType = '';


/*
|--------------------------------------------------------------------------
| Pricing Roles
|--------------------------------------------------------------------------
*/

$roles = [
    'fabricator' => [
        'label'       => 'Fabricator',
        'description' => 'Fabricator - 15% Discount + Special Offer',
    ],

    'designer' => [
        'label'       => 'Designer',
        'description' => 'Designer - 5% Discount',
    ],

    'builder' => [
        'label'       => 'Builder',
        'description' => 'Builder - 10% Discount',
    ],

    'trade' => [
        'label'       => 'Sales Commission',
        'description' => 'Sales Professional - 20% Discount',
    ],

    'homeowner' => [
        'label'       => 'Homeowner',
        'description' => 'Homeowner - Regular Pricing',
    ],
];


/*
|--------------------------------------------------------------------------
| API URL
|--------------------------------------------------------------------------
*/

$pricingApiUrl = 'https://dardinidesigns.com/wp-json/dardini/v1/pricing-matrix';




/*
|--------------------------------------------------------------------------
| API FUNCTIONS
|--------------------------------------------------------------------------
*/

function fetchPricingMatrix($apiUrl) {

    $ch = curl_init($apiUrl);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
        ],
    ]);

    $response = curl_exec($ch);

    if ($response === false) {

        $error = curl_error($ch);

        curl_close($ch);

        throw new Exception(
            'Pricing API request failed: ' . $error
        );
    }

    $httpCode = curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    curl_close($ch);

    if ($httpCode < 200 || $httpCode >= 300) {

        throw new Exception(
            'Pricing API returned HTTP ' . $httpCode
        );
    }

    $data = json_decode(
        $response,
        true
    );

    if (
        !is_array($data) ||
        empty($data['success']) ||
        !isset($data['pricing'])
    ) {

        throw new Exception(
            'Invalid pricing API response.'
        );
    }

    return $data['pricing'];
}

try {

    $apiPricing = fetchPricingMatrix(
        $pricingApiUrl
    );

} catch (Exception $e) {
    if (function_exists('admin_report_exception')) admin_report_exception($e);

    $apiPricing = [];

    $message =
        'Unable to load pricing: ' .
        $e->getMessage();

    $messageType = 'error';
}


function buildPricingMatrix($roles, $apiPricing)
{
    $pricingMatrix = [];

    foreach ($roles as $roleKey => $roleData) {

        $discount = isset($apiPricing[$roleKey])
            ? (float) $apiPricing[$roleKey]
            : 0;

        $pricingMatrix[] = [
            'role_key' => $roleKey,
            'role' => $roleData['label'],
            'description' => $roleData['description'],
            'discount_percentage' => $discount,
        ];
    }

    return $pricingMatrix;
}


function updatePricingMatrix(
    $apiUrl,
    $role,
    $discount
) {

    $payload = json_encode([
        'role'     => $role,
        'discount' => (float) $discount,
    ]);

    $ch = curl_init($apiUrl);

    curl_setopt_array($ch, [

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_POST => true,

        CURLOPT_POSTFIELDS => $payload,

        CURLOPT_TIMEOUT => 15,

        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
        ],
    ]);

    $response = curl_exec($ch);

    if ($response === false) {

        $error = curl_error($ch);

        curl_close($ch);

        throw new Exception(
            'Pricing update failed: ' . $error
        );
    }

    $httpCode = curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

    curl_close($ch);

    $data = json_decode(
        $response,
        true
    );

    if (
        $httpCode < 200 ||
        $httpCode >= 300 ||
        empty($data['success'])
    ) {

        throw new Exception(
            $data['message'] ??
            'Unable to update pricing.'
        );
    }

    return $data;
}


/*
|--------------------------------------------------------------------------
| Handle Pricing Update
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['update_pricing'])
) {

    try {

        /*
        |--------------------------------------------------------------------------
        | Get role
        |--------------------------------------------------------------------------
        */

        $role = $_POST['role'] ?? '';

        if (!isset($roles[$role])) {

            throw new Exception(
                'Invalid pricing role.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Get discount
        |--------------------------------------------------------------------------
        */

        $discount = isset($_POST['discount_percentage'])
            ? (float) $_POST['discount_percentage']
            : 0;


        /*
        |--------------------------------------------------------------------------
        | Validate discount
        |--------------------------------------------------------------------------
        */

        if ($discount < 0 || $discount > 100) {

            throw new Exception(
                'Discount must be between 0 and 100.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Update WordPress through API
        |--------------------------------------------------------------------------
        */

        updatePricingMatrix(
            $pricingApiUrl,
            $role,
            $discount
        );


        /*
        |--------------------------------------------------------------------------
        | Success message
        |--------------------------------------------------------------------------
        */

        $message =
            'Pricing updated successfully for ' .
            $roles[$role]['label'] . '!';

        $messageType = 'success';

    } catch (Exception $e) {
        if (function_exists('admin_report_exception')) admin_report_exception($e);

        $message =
            'Error: ' . $e->getMessage();

        $messageType = 'error';
    }
}


/*
|--------------------------------------------------------------------------
| ALWAYS FETCH FRESH PRICING FROM API
|--------------------------------------------------------------------------
|
| This happens AFTER the POST update.
| Therefore the values displayed by the HTML
| are always the latest values from WordPress.
|
*/

try {

    $apiPricing = fetchPricingMatrix(
        $pricingApiUrl
    );

} catch (Exception $e) {
    if (function_exists('admin_report_exception')) admin_report_exception($e);

    $apiPricing = [];

    $message =
        'Unable to load pricing: ' .
        $e->getMessage();

    $messageType = 'error';
}


/*
|--------------------------------------------------------------------------
| Build Pricing Matrix
|--------------------------------------------------------------------------
*/

$pricingMatrix = [];

foreach ($roles as $roleKey => $roleData) {

    $discount = isset($apiPricing[$roleKey])
        ? (float) $apiPricing[$roleKey]
        : 0;

    $pricingMatrix[] = [

        'role_key' => $roleKey,

        'role' => $roleData['label'],

        'description' =>
            $roleData['description'],

        'discount_percentage' =>
            $discount,
    ];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php if (function_exists('admin_error_reporter_script')) admin_error_reporter_script(); ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pricing Matrix - Dardini Designs Admin</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Athena Light', Arial, sans-serif;
            background: #f2f0eb;
            color: #333;
        }

        .admin-container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .admin-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .admin-header h1 {
            font-size: 2rem;
            color: #b3a08e;
        }

        .admin-header a {
            display: inline-block;
            padding: 10px 20px;
            background: #b3a08e;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: all 0.3s ease;
        }

        .admin-header a:hover {
            background: #a58877;
        }

        .message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 5px;
            font-weight: 500;
        }

        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .info-box {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .info-box h2 {
            color: #b3a08e;
            margin-bottom: 20px;
            font-size: 1.5rem;
        }

        .pricing-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }

        .pricing-card {
            background: #f9f9f9;
            padding: 20px;
            border-radius: 8px;
            border: 2px solid #eee;
            transition: all 0.3s ease;
        }

        .pricing-card:hover {
            border-color: #b3a08e;
            box-shadow: 0 4px 12px rgba(179, 160, 142, 0.2);
        }

        .pricing-card h3 {
            color: #b3a08e;
            margin-bottom: 15px;
            font-size: 1.2rem;
            text-transform: capitalize;
        }

        .pricing-card p {
            color: #666;
            margin-bottom: 15px;
            font-size: 0.9rem;
        }

        .form-group {
            margin-bottom: 15px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
        }

        input[type="number"],
        input[type="text"] {
            width: 100%;
            padding: 10px;
            border: 2px solid #ddd;
            border-radius: 5px;
            font-size: 1rem;
            font-family: 'Athena Light', Arial, sans-serif;
            transition: border-color 0.3s ease;
        }

        input[type="number"]:focus,
        input[type="text"]:focus {
            outline: none;
            border-color: #b3a08e;
        }

        .discount-display {
            background: white;
            padding: 10px 15px;
            border-radius: 5px;
            margin-bottom: 10px;
            font-weight: 600;
            color: #b3a08e;
            text-align: center;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 0.95rem;
            font-weight: 600;
            transition: all 0.3s ease;
            width: 100%;
        }

        .btn-primary {
            background: #28a745;
            color: white;
        }

        .btn-primary:hover {
            background: #218838;
        }

        .btn-secondary {
            background: #b3a08e;
            color: white;
        }

        .btn-secondary:hover {
            background: #a58877;
        }

        .role-badge {
            display: inline-block;
            padding: 5px 10px;
            background: #b3a08e;
            color: white;
            border-radius: 20px;
            font-size: 0.85rem;
            margin-bottom: 10px;
        }

        .description {
            font-size: 0.85rem;
            color: #666;
            margin-bottom: 15px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        table thead {
            background: #b3a08e;
            color: white;
        }

        table th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
        }

        table td {
            padding: 15px;
            border-bottom: 1px solid #eee;
        }

        table tbody tr:hover {
            background: #f9f9f9;
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <div class="admin-header">
            <h1>Pricing Matrix</h1>
            <a href="products.php">← Back to Dashboard</a>
        </div>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="info-box">
            <h2>Manage Role-Based Discounts</h2>
            <p style="color: #666; margin-bottom: 20px;">
                Configure discount percentages for each user role. These discounts will be automatically applied to quoted prices.
            </p>

            <div class="pricing-grid">
                <?php foreach ($pricingMatrix as $pricing): ?>
                    <div class="pricing-card">
                        <h3><?php echo htmlspecialchars($pricing['role']); ?></h3>
                        <p class="description"><?php echo htmlspecialchars($pricing['description']); ?></p>

                        <form method="POST" style="display: contents;">

                            <input
                                type="hidden"
                                name="role"
                                value="<?php echo htmlspecialchars($pricing['role_key']); ?>"
                            >
                            <div class="form-group">
                                <label>Current Discount</label>
                                <div class="discount-display">
                                    <?php echo number_format($pricing['discount_percentage'], 2); ?>%
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="discount_<?php echo htmlspecialchars($pricing['role']); ?>">
                                    New Discount (%):
                                </label>
                                <input
                                    type="number"
                                    id="discount_<?php echo htmlspecialchars($pricing['role']); ?>"
                                    name="discount_percentage"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    value="<?php echo number_format(
                                        (float) $pricing['discount_percentage'],
                                        2,
                                        '.',
                                        ''
                                    ); ?>"
                                    required
                                >
                            </div>
                            <input type="hidden" name="update_pricing" value="1">
                            <button type="submit" class="btn btn-primary">Update Discount</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="info-box">
            <h2>Pricing Summary</h2>
            <table>
                <thead>
                    <tr>
                        <th>Role</th>
                        <th>Description</th>
                        <th>Discount %</th>
                        <th>Example (Base $5000)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pricingMatrix as $pricing): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($pricing['role']); ?></strong></td>
                            <td><?php echo htmlspecialchars($pricing['description']); ?></td>
                            <td><?php echo number_format($pricing['discount_percentage'], 2); ?>%</td>
                            <td>
                                $<?php
                                $basePrice = 5000;
                                $discount = ($basePrice * $pricing['discount_percentage']) / 100;
                                $finalPrice = $basePrice - $discount;
                                echo number_format($finalPrice, 2);
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>
