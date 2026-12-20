<?php

class AzureAuthenticationException extends RuntimeException
{
}

function azureConfiguration()
{
    static $configuration = null;

    if ($configuration !== null) {
        return $configuration;
    }

    $environmentFile = __DIR__ . '/.env';
    $environment = file_exists($environmentFile)
        ? parse_ini_file($environmentFile, false, INI_SCANNER_RAW)
        : false;

    if (!is_array($environment)) {
        throw new AzureAuthenticationException('Azure authentication configuration is missing.');
    }

    $environmentName = strtolower(trim((string) ($environment['ADMIN_ENV'] ?? '')));
    $environmentPrefixes = [
        'local' => 'LOCAL',
        'sandbox' => 'SBX',
        'production' => 'PROD',
    ];
    if (!isset($environmentPrefixes[$environmentName])) {
        throw new AzureAuthenticationException('ADMIN_ENV must be local, sandbox or production.');
    }

    $redirectSetting = $environmentPrefixes[$environmentName] . '_AZURE_REDIRECT_URI';

    $requiredSettings = [
        'AZURE_TENANT_ID',
        'AZURE_CLIENT_ID',
        'AZURE_CLIENT_SECRET',
        $redirectSetting,
    ];

    foreach ($requiredSettings as $setting) {
        if (!isset($environment[$setting]) || trim((string) $environment[$setting]) === '') {
            throw new AzureAuthenticationException('Missing Azure setting: ' . $setting);
        }
    }

    $tenantId = strtolower(trim((string) $environment['AZURE_TENANT_ID']));
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $tenantId)) {
        throw new AzureAuthenticationException('AZURE_TENANT_ID must be a tenant GUID.');
    }

    $redirectUri = trim((string) $environment[$redirectSetting]);
    $redirectParts = parse_url($redirectUri);
    $isLocalHttp = is_array($redirectParts)
        && $environmentName === 'local'
        && ($redirectParts['scheme'] ?? '') === 'http'
        && in_array(strtolower((string) ($redirectParts['host'] ?? '')), ['localhost', '127.0.0.1'], true);

    if (!is_array($redirectParts) || (!$isLocalHttp && ($redirectParts['scheme'] ?? '') !== 'https')) {
        throw new AzureAuthenticationException($redirectSetting . ' must be HTTPS, except on localhost.');
    }

    $allowedUsers = array_values(array_unique(array_filter(array_map(
        static fn($user) => strtolower(trim($user)),
        explode(',', (string) ($environment['AZURE_ALLOWED_USERS'] ?? ''))
    ))));
    $allowedSalesUsers = array_values(array_unique(array_filter(array_map(
        static fn($user) => strtolower(trim($user)),
        explode(',', (string) ($environment['AZURE_ALLOWED_SALES_USERS'] ?? ''))
    ))));

    $tenantBase = 'https://login.microsoftonline.com/' . rawurlencode($tenantId);
    $authority = $tenantBase . '/v2.0';
    $configuration = [
        'tenant_id' => $tenantId,
        'client_id' => trim((string) $environment['AZURE_CLIENT_ID']),
        'client_secret' => (string) $environment['AZURE_CLIENT_SECRET'],
        'allowed_users' => $allowedUsers,
        'allowed_sales_users' => $allowedSalesUsers,
        'redirect_uri' => $redirectUri,
        'authority' => $authority,
        'authorization_endpoint' => $tenantBase . '/oauth2/v2.0/authorize',
        'token_endpoint' => $tenantBase . '/oauth2/v2.0/token',
        'metadata_endpoint' => $authority . '/.well-known/openid-configuration',
    ];

    return $configuration;
}

function azureBase64UrlDecode($value)
{
    if (!is_string($value) || !preg_match('/^[A-Za-z0-9_-]*$/', $value)) {
        throw new AzureAuthenticationException('Invalid token encoding.');
    }

    $padding = strlen($value) % 4;
    if ($padding !== 0) {
        $value .= str_repeat('=', 4 - $padding);
    }

    $decoded = base64_decode(strtr($value, '-_', '+/'), true);
    if ($decoded === false) {
        throw new AzureAuthenticationException('Invalid token encoding.');
    }

    return $decoded;
}

function azureBase64UrlEncode($value)
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function azureRandomValue($bytes = 32)
{
    return azureBase64UrlEncode(random_bytes($bytes));
}

function azureHttpJson($url, $postFields = null)
{
    $urlParts = parse_url($url);
    if (
        !is_array($urlParts)
        || ($urlParts['scheme'] ?? '') !== 'https'
        || strtolower((string) ($urlParts['host'] ?? '')) !== 'login.microsoftonline.com'
    ) {
        throw new AzureAuthenticationException('Refusing an unexpected Azure endpoint.');
    }

    $curl = curl_init($url);
    if ($curl === false) {
        throw new AzureAuthenticationException('Unable to initialise the Azure request.');
    }

    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ];

    if (is_array($postFields)) {
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = http_build_query($postFields, '', '&', PHP_QUERY_RFC3986);
        $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/x-www-form-urlencoded';
    }

    curl_setopt_array($curl, $options);
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);

    if ($body === false || $curlError !== '') {
        throw new AzureAuthenticationException('The Azure identity service could not be reached.');
    }

    if ($status < 200 || $status >= 300) {
        throw new AzureAuthenticationException('The Azure identity service returned HTTP ' . $status . '.');
    }

    try {
        $decoded = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        if (function_exists('admin_report_exception')) admin_report_exception($exception);
        throw new AzureAuthenticationException('The Azure identity service returned invalid JSON.', 0, $exception);
    }

    if (!is_array($decoded)) {
        throw new AzureAuthenticationException('The Azure identity service returned an invalid response.');
    }

    return $decoded;
}

function azureStartLogin($portal = 'admin')
{
    if (!in_array($portal, ['admin', 'sales'], true)) {
        throw new AzureAuthenticationException('Invalid Azure login portal.');
    }

    $configuration = azureConfiguration();
    $state = azureRandomValue();
    $nonce = azureRandomValue();
    $codeVerifier = azureRandomValue(64);

    $_SESSION['azure_oauth_state'] = $state;
    $_SESSION['azure_oauth_nonce'] = $nonce;
    $_SESSION['azure_oauth_code_verifier'] = $codeVerifier;
    $_SESSION['azure_oauth_started_at'] = time();
    $_SESSION['azure_oauth_portal'] = $portal;

    $parameters = [
        'client_id' => $configuration['client_id'],
        'response_type' => 'code',
        'redirect_uri' => $configuration['redirect_uri'],
        'response_mode' => 'query',
        'scope' => 'openid profile email',
        'state' => $state,
        'nonce' => $nonce,
        'code_challenge' => azureBase64UrlEncode(hash('sha256', $codeVerifier, true)),
        'code_challenge_method' => 'S256',
    ];

    return $configuration['authorization_endpoint'] . '?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
}

function azureConsumeLoginState()
{
    $expectedState = (string) ($_SESSION['azure_oauth_state'] ?? '');
    $nonce = (string) ($_SESSION['azure_oauth_nonce'] ?? '');
    $codeVerifier = (string) ($_SESSION['azure_oauth_code_verifier'] ?? '');
    $startedAt = (int) ($_SESSION['azure_oauth_started_at'] ?? 0);
    $portal = (string) ($_SESSION['azure_oauth_portal'] ?? '');

    unset(
        $_SESSION['azure_oauth_state'],
        $_SESSION['azure_oauth_nonce'],
        $_SESSION['azure_oauth_code_verifier'],
        $_SESSION['azure_oauth_started_at'],
        $_SESSION['azure_oauth_portal']
    );

    $receivedState = (string) ($_GET['state'] ?? '');
    if (
        $expectedState === ''
        || $receivedState === ''
        || !hash_equals($expectedState, $receivedState)
        || $nonce === ''
        || $codeVerifier === ''
        || $startedAt <= 0
        || (time() - $startedAt) > 600
        || !in_array($portal, ['admin', 'sales'], true)
    ) {
        throw new AzureAuthenticationException('The Azure login request is missing, expired or invalid.');
    }

    if (isset($_GET['error'])) {
        $errorCode = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string) $_GET['error']);
        throw new AzureAuthenticationException('Azure rejected the login request: ' . ($errorCode ?: 'unknown_error'));
    }

    $authorizationCode = (string) ($_GET['code'] ?? '');
    if ($authorizationCode === '') {
        throw new AzureAuthenticationException('Azure did not return an authorization code.');
    }

    return [$authorizationCode, $nonce, $codeVerifier, $portal];
}

function azureDecodeJwtPart($part)
{
    try {
        $decoded = json_decode(azureBase64UrlDecode($part), true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        if (function_exists('admin_report_exception')) admin_report_exception($exception);
        throw new AzureAuthenticationException('The Azure ID token contains invalid JSON.', 0, $exception);
    }

    if (!is_array($decoded)) {
        throw new AzureAuthenticationException('The Azure ID token is malformed.');
    }

    return $decoded;
}

function azureSigningCertificate($keys, $keyId)
{
    foreach (($keys['keys'] ?? []) as $key) {
        if (
            is_array($key)
            && ($key['kid'] ?? null) === $keyId
            && ($key['kty'] ?? null) === 'RSA'
            && isset($key['x5c'][0])
            && is_string($key['x5c'][0])
            && base64_decode($key['x5c'][0], true) !== false
        ) {
            return "-----BEGIN CERTIFICATE-----\n"
                . chunk_split($key['x5c'][0], 64, "\n")
                . "-----END CERTIFICATE-----\n";
        }
    }

    return null;
}

function azureValidateIdToken($idToken, $expectedNonce, $metadata, $configuration)
{
    $parts = explode('.', $idToken);
    if (count($parts) !== 3) {
        throw new AzureAuthenticationException('The Azure ID token is malformed.');
    }

    [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
    $header = azureDecodeJwtPart($encodedHeader);
    $claims = azureDecodeJwtPart($encodedPayload);

    if (($header['alg'] ?? null) !== 'RS256' || !isset($header['kid']) || !is_string($header['kid'])) {
        throw new AzureAuthenticationException('The Azure ID token uses an unsupported signing algorithm.');
    }

    $jwksUri = (string) ($metadata['jwks_uri'] ?? '');
    $certificate = null;
    for ($attempt = 0; $attempt < 2 && $certificate === null; $attempt++) {
        $certificate = azureSigningCertificate(azureHttpJson($jwksUri), $header['kid']);
    }

    if ($certificate === null) {
        throw new AzureAuthenticationException('The Azure signing key was not found.');
    }

    $publicKey = openssl_pkey_get_public($certificate);
    if ($publicKey === false) {
        throw new AzureAuthenticationException('The Azure signing certificate is invalid.');
    }

    $verified = openssl_verify(
        $encodedHeader . '.' . $encodedPayload,
        azureBase64UrlDecode($encodedSignature),
        $publicKey,
        OPENSSL_ALGO_SHA256
    );

    if ($verified !== 1) {
        throw new AzureAuthenticationException('The Azure ID token signature is invalid.');
    }

    $expectedIssuer = (string) ($metadata['issuer'] ?? '');
    $now = time();
    $clockSkew = 300;
    if (
        $expectedIssuer !== $configuration['authority']
        || ($claims['iss'] ?? null) !== $expectedIssuer
        || ($claims['aud'] ?? null) !== $configuration['client_id']
        || !isset($claims['exp'], $claims['iat'], $claims['nonce'], $claims['tid'])
        || !is_numeric($claims['exp'])
        || !is_numeric($claims['iat'])
        || (int) $claims['exp'] < ($now - $clockSkew)
        || (int) $claims['iat'] > ($now + $clockSkew)
        || (isset($claims['nbf']) && (!is_numeric($claims['nbf']) || (int) $claims['nbf'] > ($now + $clockSkew)))
        || !is_string($claims['nonce'])
        || !hash_equals($expectedNonce, $claims['nonce'])
        || !is_string($claims['tid'])
        || strtolower($claims['tid']) !== $configuration['tenant_id']
    ) {
        throw new AzureAuthenticationException('The Azure ID token claims are invalid.');
    }

    return $claims;
}

function azureIdentityFromClaims($claims, $configuration, $portal = 'admin')
{
    $email = '';
    foreach (['preferred_username', 'email', 'upn'] as $claim) {
        if (isset($claims[$claim]) && is_string($claims[$claim]) && trim($claims[$claim]) !== '') {
            $email = strtolower(trim($claims[$claim]));
            break;
        }
    }

    $allowedUsers = $portal === 'sales'
        ? $configuration['allowed_sales_users']
        : $configuration['allowed_users'];
    if ($email === '' || !in_array($email, $allowedUsers, true)) {
        throw new AzureAuthenticationException('The Azure user is not permitted to access the requested portal.');
    }

    return [
        'tenant_id' => $configuration['tenant_id'],
        'object_id' => isset($claims['oid']) && is_string($claims['oid']) ? $claims['oid'] : '',
        'name' => isset($claims['name']) && is_string($claims['name']) ? $claims['name'] : $email,
        'email' => $email,
    ];
}

function azureCompleteLogin()
{
    $configuration = azureConfiguration();
    [$authorizationCode, $nonce, $codeVerifier, $portal] = azureConsumeLoginState();
    $tokenResponse = azureHttpJson($configuration['token_endpoint'], [
        'client_id' => $configuration['client_id'],
        'client_secret' => $configuration['client_secret'],
        'grant_type' => 'authorization_code',
        'code' => $authorizationCode,
        'redirect_uri' => $configuration['redirect_uri'],
        'code_verifier' => $codeVerifier,
        'scope' => 'openid profile email',
    ]);

    if (!isset($tokenResponse['id_token']) || !is_string($tokenResponse['id_token'])) {
        throw new AzureAuthenticationException('Azure did not return an ID token.');
    }

    $metadata = azureHttpJson($configuration['metadata_endpoint']);
    return [
        'identity' => azureIdentityFromClaims(
            azureValidateIdToken($tokenResponse['id_token'], $nonce, $metadata, $configuration),
            $configuration,
            $portal
        ),
        'portal' => $portal,
    ];
}

