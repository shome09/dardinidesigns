<?php

/** Fetch public DIMS shipping details without exposing the integration token. */
function dimsContainerApiRequest($query) {
    $environment = parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW);
    $prefixes = ['local' => 'LOCAL', 'sandbox' => 'SBX', 'production' => 'PROD'];
    $name = strtolower(trim((string) ($environment['ADMIN_ENV'] ?? '')));
    $prefix = $prefixes[$name] ?? '';
    $url = trim((string) ($environment[$prefix . '_DIMS_API_URL'] ?? ''));
    $token = trim((string) ($environment[$prefix . '_DIMS_API_TOKEN'] ?? ''));
    $parts = parse_url($url);
    $localHttp = $name === 'local' && ($parts['scheme'] ?? '') === 'http'
        && in_array($parts['host'] ?? '', ['localhost', '127.0.0.1'], true);
    if ($prefix === '' || !filter_var($url, FILTER_VALIDATE_URL)
        || (!$localHttp && ($parts['scheme'] ?? '') !== 'https')
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
        || !preg_match('/^\S+$/D', $token)) {
        throw new RuntimeException('Container lookup is not configured. Enter a container number manually.', 503);
    }

    $curl = curl_init($url . '?' . http_build_query(array_intersect_key($query, array_flip(['q', 'page', 'limit']))));
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer ' . $token],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    $response = is_string($body) ? json_decode($body, true) : null;
    if ($status === 400) {
        throw new RuntimeException('Invalid container search parameters.', 400);
    }
    if ($status !== 200 || !is_array($response) || ($response['success'] ?? false) !== true
        || !is_array($response['data'] ?? null) || !array_is_list($response['data'])
        || !is_array($response['pagination'] ?? null)) {
        throw new RuntimeException('Container lookup is unavailable. Enter a container number manually.', 502);
    }
    foreach (['page', 'limit', 'total'] as $field) {
        if (!is_int($response['pagination'][$field] ?? null) || $response['pagination'][$field] < ($field === 'total' ? 0 : 1)) {
            throw new RuntimeException('Container lookup returned an invalid response.', 502);
        }
    }
    $fields = array_flip(['id', 'container_number', 'container_type', 'container_code', 'status',
        'origin_country', 'origin_port', 'country_port_origin', 'order_date', 'ship_date', 'eta']);
    $containers = [];
    foreach ($response['data'] as $row) {
        if (!is_array($row) || !is_int($row['id'] ?? null) || !is_string($row['container_number'] ?? null)) {
            throw new RuntimeException('Container lookup returned an invalid response.', 502);
        }
        foreach ($row as $field => $value) {
            if (isset($fields[$field]) && $field !== 'id' && $value !== null && !is_string($value)) {
                throw new RuntimeException('Container lookup returned an invalid response.', 502);
            }
        }
        $containers[] = array_intersect_key($row, $fields);
    }
    return ['success' => true, 'data' => $containers,
        'pagination' => array_intersect_key($response['pagination'], array_flip(['page', 'limit', 'total']))];
}
