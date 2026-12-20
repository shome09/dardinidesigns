<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/audit_schema.php';
try {
    $conn->query('SELECT actor_type,operation_id FROM activity_logs LIMIT 0');
    $triggers = dimsInstallAuditTriggers($conn);
    echo 'Installed ' . count($triggers) . " business audit triggers.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
