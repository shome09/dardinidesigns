<?php

/** Business tables only; operational queues, archives and duplicate histories are excluded. */
function dimsAuditTables() {
    return ['stock','sales','shipping_freight','shipping_freight_products','shipping_freight_suppliers',
        'shipping_freight_documents','shipping_freight_product_notes','shipping_freight_product_spec_values',
        'customers','suppliers','supplier_documents','projects','categories','subcategories',
        'category_custom_fields','product_custom_field_values','quick_add_items','freight_tracking_updates',
        'freight_tracking_expected_events','users','api_tokens','two_factor_auth',
        'woo_category_taxonomy_map','woo_product_taxonomy_map','woo_specification_taxonomy_map'];
}

function dimsAuditColumns($conn, $table) {
    $columns = [];
    foreach ($conn->query('SHOW COLUMNS FROM `' . $table . '`') as $column) {
        if (str_contains($column['Extra'], 'STORED GENERATED') || str_contains($column['Extra'], 'VIRTUAL GENERATED')) continue;
        if (in_array($column['Field'], ['created_at','updated_at','last_login','last_used_at','woo_last_synced_at','woo_sync_revision','last_margin_change_at'], true)) continue;
        $columns[] = $column['Field'];
    }
    return $columns;
}

function dimsAuditSqlValue($alias, $column, $columns) {
    $value = $alias . '.`' . $column . '`';
    if (preg_match('/password|secret|token|otp|authorization|cookie|recovery|credential/i', $column)) return "'[redacted]'";
    if (preg_match('/url|link|path/i', $column)) return "SUBSTRING_INDEX({$value},'?',1)";
    if (in_array($column, ['field_value','default_value'], true) && in_array('field_name', $columns, true)) {
        return "IF(LOWER({$alias}.field_name) REGEXP 'password|secret|token|otp|authorization|cookie|credential','[redacted]',{$value})";
    }
    return $value;
}

function dimsAuditSnapshotSql($alias, $columns) {
    $pairs = [];
    foreach ($columns as $column) {
        $pairs[] = "'{$column}'";
        $pairs[] = dimsAuditSqlValue($alias, $column, $columns);
    }
    return 'JSON_OBJECT(' . implode(',', $pairs) . ')';
}

/** Foreign-key cascades do not fire child triggers, so snapshot their trees first. */
function dimsAuditRelatedSql($conn, $table, $parentExpression, $visited = []) {
    $visited[] = $table;
    $pairs = [];
    $stmt = $conn->prepare("SELECT k.TABLE_NAME,k.COLUMN_NAME,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME WHERE k.REFERENCED_TABLE_SCHEMA=DATABASE() AND k.REFERENCED_TABLE_NAME=? AND k.REFERENCED_COLUMN_NAME='id'");
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $relations = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($relations as $relation) {
        $child = $relation['TABLE_NAME'];
        if (!in_array($child, dimsAuditTables(), true) || in_array($child, $visited, true)) continue;
        $alias = 'audit_related_' . count($visited);
        $columns = dimsAuditColumns($conn, $child);
        $snapshot = dimsAuditSnapshotSql($alias, $columns);
        if ($relation['DELETE_RULE'] === 'CASCADE' && in_array('id', $columns, true)) {
            $nested = dimsAuditRelatedSql($conn, $child, $alias . '.id', $visited);
            if ($nested) $snapshot = substr($snapshot, 0, -1) . ',' . implode(',', $nested) . ')';
        }
        $pairs[] = "'related_before_delete_{$child}_{$relation['COLUMN_NAME']}'";
        $pairs[] = '(SELECT JSON_ARRAYAGG(' . $snapshot . ') FROM `' . $child . '` ' . $alias . ' WHERE ' . $alias . '.`' . $relation['COLUMN_NAME'] . '`=' . $parentExpression . ')';
    }
    return $pairs;
}

function dimsAuditTriggerSql($conn, $table, $event) {
    $columns = dimsAuditColumns($conn, $table);
    $alias = $event === 'DELETE' ? 'OLD' : 'NEW';
    $primary = [];
    foreach ($conn->query('SHOW KEYS FROM `' . $table . '` WHERE Key_name=\'PRIMARY\'') as $key) $primary[] = $key['Column_name'];
    $id = count($primary) === 1 ? $alias . '.`' . $primary[0] . '`' : 'NULL';
    $old = $event === 'INSERT' ? 'NULL' : dimsAuditSnapshotSql('OLD', $columns);
    $new = $event === 'DELETE' ? 'NULL' : dimsAuditSnapshotSql('NEW', $columns);
    $condition = '1';
    if ($event === 'UPDATE') {
        $diffOld = [];
        $diffNew = [];
        $conditions = [];
        foreach ($columns as $column) {
            $changed = "NOT(OLD.`{$column}` <=> NEW.`{$column}`)";
            $conditions[] = $changed;
            $diffOld[] = "IF({$changed},JSON_OBJECT('{$column}'," . dimsAuditSqlValue('OLD', $column, $columns) . '),JSON_OBJECT())';
            $diffNew[] = "IF({$changed},JSON_OBJECT('{$column}'," . dimsAuditSqlValue('NEW', $column, $columns) . '),JSON_OBJECT())';
        }
        $condition = implode(' OR ', $conditions);
        $old = 'JSON_MERGE_PRESERVE(JSON_OBJECT(),' . implode(',', $diffOld) . ')';
        $new = 'JSON_MERGE_PRESERVE(JSON_OBJECT(),' . implode(',', $diffNew) . ')';
    }
    $context = [];
    foreach (array_unique(array_merge($primary, ['freight_id','stock_id','product_id','supplier_id','customer_id','user_id','woocommerce_category_id','woocommerce_product_id','source','sync_run_id'])) as $column) {
        if (in_array($column, $columns, true)) { $context[] = "'{$column}'"; $context[] = $alias . '.`' . $column . '`'; }
    }
    if ($event === 'DELETE' && $id !== 'NULL') {
        $context = array_merge($context, dimsAuditRelatedSql($conn, $table, $id));
    }
    $contextJson = 'JSON_OBJECT(' . implode(',', $context) . ')';
    $name = 'dims_audit_' . substr(hash('sha256', $table), 0, 12) . '_' . strtolower($event);
    $timing = $event === 'DELETE' ? 'BEFORE' : 'AFTER';
    $action = strtolower($event);
    return ['name'=>$name,'sql'=>"CREATE TRIGGER `{$name}` {$timing} {$event} ON `{$table}` FOR EACH ROW BEGIN IF {$condition} THEN INSERT INTO activity_logs(user_id,actor_type,actor_name,source,operation_id,outcome,entity_type,entity_id,action_type,description,old_values,new_values,related_context,ip_address,user_agent,created_at) VALUES((SELECT id FROM users WHERE id=@dims_audit_actor_id),COALESCE(@dims_audit_actor_type,'system'),COALESCE(@dims_audit_actor_name,'Database/system'),COALESCE(@dims_audit_source,'database'),@dims_audit_operation,'success','{$table}',{$id},'{$action}','{$action} {$table}',{$old},{$new},{$contextJson},@dims_audit_ip,@dims_audit_agent,UTC_TIMESTAMP()); END IF; END"];
}

function dimsInstallAuditTriggers($conn) {
    $installed = [];
    foreach (dimsAuditTables() as $table) {
        $exists = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
        if (!$exists->num_rows) throw new RuntimeException('Required audit table missing: ' . $table);
        foreach (['INSERT','UPDATE','DELETE'] as $event) {
            $trigger = dimsAuditTriggerSql($conn, $table, $event);
            $conn->query('DROP TRIGGER IF EXISTS `' . $trigger['name'] . '`');
            if (!$conn->query($trigger['sql'])) throw new RuntimeException('Could not install audit trigger: ' . $trigger['name']);
            $installed[] = $trigger['name'];
        }
    }
    return $installed;
}
