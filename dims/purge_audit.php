<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/audit_retention.php';
$apply = in_array('--apply', $argv, true);
$result = dimsPurgeAudit($conn, $apply);
echo ($apply ? 'Purged ' : 'Would purge ') . ($apply ? $result['deleted_count'] : $result['expired_count']) . ' audit records before ' . $result['cutoff'] . " UTC.\n";
