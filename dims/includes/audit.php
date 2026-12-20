<?php

/** Supply an authenticated API identity or a named integration identity. */
function dimsAuditActor($type, $id, $name, $source) {
    $GLOBALS['dims_audit_actor'] = ['type'=>$type,'id'=>$id,'name'=>$name,'source'=>$source];
}

/** Keep connection context current even when authentication happens after config. */
class DimsAuditConnection extends mysqli {
    public function auditContext(): void {
        static $operationId;
        $operationId ??= bin2hex(random_bytes(16));
        $actor = $GLOBALS['dims_audit_actor'] ?? null;
        $userId = $actor !== null ? $actor['id'] : ($_SESSION['user_id'] ?? null);
        $type = $actor['type'] ?? ($userId ? 'user' : 'system');
        $name = $actor['name'] ?? ($_SESSION['username'] ?? (PHP_SAPI === 'cli' ? 'Scheduled/CLI job' : 'Unauthenticated system'));
        $source = $actor['source'] ?? (PHP_SAPI === 'cli' ? 'cli:' . basename($_SERVER['SCRIPT_FILENAME'] ?? 'job') : ltrim((string) ($_SERVER['SCRIPT_NAME'] ?? 'web'), '/'));
        $values = [$type,$name,substr($source,0,100),$operationId,substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''),0,45),substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),0,1000)];
        $quoted = array_map(fn($value) => "'" . $this->real_escape_string($value) . "'", $values);
        if (!parent::query('SET @dims_audit_actor_id=' . ($userId ? (int) $userId : 'NULL') . ',@dims_audit_actor_type=' . $quoted[0] . ',@dims_audit_actor_name=' . $quoted[1] . ',@dims_audit_source=' . $quoted[2] . ',@dims_audit_operation=' . $quoted[3] . ',@dims_audit_ip=' . $quoted[4] . ',@dims_audit_agent=' . $quoted[5])) throw new RuntimeException('Unable to initialise audit context.');
    }

    public function query(string $query, int $result_mode = MYSQLI_STORE_RESULT): mysqli_result|bool {
        $this->auditContext();
        return parent::query($query, $result_mode);
    }

    public function prepare(string $query): mysqli_stmt|false {
        return new DimsAuditStatement($this, $query);
    }

    public function multi_query(string $query): bool {
        $this->auditContext();
        return parent::multi_query($query);
    }
}

class DimsAuditStatement extends mysqli_stmt {
    private DimsAuditConnection $auditConnection;

    public function __construct(DimsAuditConnection $connection, string $query) {
        $this->auditConnection = $connection;
        parent::__construct($connection, $query);
    }

    public function execute(?array $params = null): bool {
        $this->auditConnection->auditContext();
        return parent::execute($params);
    }
}

function dimsAuditSanitise($value) {
    if (is_string($value)) {
        $decoded = json_decode($value, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) return dimsAuditSanitise($decoded);
        return preg_replace('/(https?:\/\/[^\s?]+)\?[^\s]+/i', '$1?[redacted]', $value);
    }
    if (!is_array($value)) return $value;
    if (isset($value['key']) && preg_match('/password|secret|token|otp|authorization|credential/i', (string) $value['key'])) $value['value'] = '[redacted]';
    foreach ($value as $key => &$item) {
        if (preg_match('/password|secret|token|otp|authorization|cookie|recovery|credential/i', (string) $key)) $item = '[redacted]';
        else $item = dimsAuditSanitise($item);
    }
    unset($item);
    return $value;
}

/** Semantic events complement row events without duplicating existing callers. */
function dimsWriteAudit($conn, $action, $entity, $entityId, $sku, $description, $old = null, $new = null, $outcome = 'success', $related = null) {
    $oldJson = $old === null ? null : json_encode(dimsAuditSanitise($old), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $newJson = $new === null ? null : json_encode(dimsAuditSanitise($new), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $relatedJson = $related === null ? null : json_encode(dimsAuditSanitise($related), JSON_THROW_ON_ERROR);
    $description = (string) dimsAuditSanitise($description);
    $stmt = $conn->prepare("INSERT INTO activity_logs(user_id,actor_type,actor_name,source,operation_id,outcome,entity_type,entity_id,sku_code,action_type,description,old_values,new_values,related_context,ip_address,user_agent,created_at) VALUES(@dims_audit_actor_id,COALESCE(@dims_audit_actor_type,'system'),COALESCE(@dims_audit_actor_name,'System'),COALESCE(@dims_audit_source,'system'),@dims_audit_operation,?,?,?,?,?,?,?,?,?,@dims_audit_ip,@dims_audit_agent,UTC_TIMESTAMP())");
    $stmt->bind_param('ssissssss', $outcome, $entity, $entityId, $sku, $action, $description, $oldJson, $newJson, $relatedJson);
    if (!$stmt->execute()) throw new RuntimeException('The audit event could not be saved.');
    $stmt->close();
    return true;
}

/** Persist external intent independently of any open business transaction. */
function dimsAuditExternal($provider, $resource, $callback, $auditDatabase = null) {
    $audit = new DimsAuditConnection(DB_HOST, DB_USER, DB_PASS, $auditDatabase ?? DB_NAME);
    $audit->set_charset('utf8mb4');
    $externalId = bin2hex(random_bytes(16));
    $context = ['external_operation_id'=>$externalId,'provider'=>$provider,'resource'=>explode('?', $resource)[0]];
    dimsWriteAudit($audit, 'external_request', 'integration', null, null, $provider . ' request', null, null, 'pending', $context);
    try {
        $result = $callback();
    } catch (Throwable $error) {
        dimsWriteAudit($audit, 'external_result', 'integration', null, null, $provider . ' request failed', null, null, 'failed', $context);
        $audit->close();
        throw $error;
    }
    dimsWriteAudit($audit, 'external_result', 'integration', null, null, $provider . ($result === false ? ' request failed' : ' request completed'), null, null, $result === false ? 'failed' : 'success', $context);
    $audit->close();
    return $result;
}

function dimsMoveAuditedUpload($temporaryFile, $target) {
    return dimsAuditExternal('Filesystem upload', basename($target), static fn() => move_uploaded_file($temporaryFile, $target));
}

function dimsDeleteAuditedFile($path) {
    return dimsAuditExternal('Filesystem delete', basename($path), static fn() => unlink($path));
}
