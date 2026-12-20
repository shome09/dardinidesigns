<?php

require_once dirname(__DIR__) . '/wp_media_config.php';

header('Content-Type: application/json');

$url = 'https://staging.dardinidesigns.com/wp-json/wp/v2/users/me';

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,

    CURLOPT_USERPWD =>
        WP_API_USERNAME . ':' . WP_API_APP_PASSWORD,

    CURLOPT_HTTPAUTH => CURLAUTH_BASIC,

    CURLOPT_HTTPHEADER => [
        'Accept: application/json'
    ],

    CURLOPT_TIMEOUT => 30
]);

$response = curl_exec($ch);

$curlError = curl_error($ch);

$status = curl_getinfo(
    $ch,
    CURLINFO_HTTP_CODE
);

curl_close($ch);


echo json_encode([
    'http_status' => $status,
    'curl_error' => $curlError,
    'response' => json_decode($response, true) ?: $response
], JSON_PRETTY_PRINT);