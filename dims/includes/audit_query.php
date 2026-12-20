<?php

/** Shared, validated filters for the admin viewer and export. */
function dimsAuditQuery($input) {
    $where = [];
    $params = [];
    $types = '';
    foreach (['action'=>'action_type','user'=>'user_id','module'=>'entity_type','entity_id'=>'entity_id','actor_type'=>'actor_type','source'=>'source','outcome'=>'outcome','operation_id'=>'operation_id'] as $key=>$column) {
        if (!isset($input[$key]) || !is_scalar($input[$key]) || (string) $input[$key] === '') continue;
        $value = (string) $input[$key];
        if ($key === 'outcome' && $value === 'unresolved') {
            $where[] = "al.action_type='external_request' AND NOT EXISTS (SELECT 1 FROM activity_logs result WHERE result.action_type='external_result' AND result.operation_id=al.operation_id AND JSON_UNQUOTE(JSON_EXTRACT(result.related_context,'$.external_operation_id'))=JSON_UNQUOTE(JSON_EXTRACT(al.related_context,'$.external_operation_id')))";
            continue;
        }
        if (in_array($key, ['user','entity_id'], true) && !ctype_digit($value)) throw new InvalidArgumentException('Invalid audit record or user ID.');
        $where[] = 'al.' . $column . '=?';
        $params[] = $value;
        $types .= 's';
    }
    foreach (['date_from'=>'>=','date_to'=>'<'] as $key=>$operator) {
        if (empty($input[$key])) continue;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $input[$key], new DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d') !== $input[$key]) throw new InvalidArgumentException('Invalid audit date.');
        if ($key === 'date_to') $date = $date->modify('+1 day');
        $where[] = 'al.created_at ' . $operator . ' ?';
        $params[] = $date->format('Y-m-d H:i:s');
        $types .= 's';
    }
    if (!empty($input['search'])) {
        $where[] = '(al.description LIKE ? OR al.sku_code LIKE ? OR COALESCE(al.actor_name,u.username) LIKE ?)';
        $needle = '%' . (string) $input['search'] . '%';
        array_push($params, $needle, $needle, $needle);
        $types .= 'sss';
    }
    $sort = in_array($input['sort'] ?? '', ['created_at','user_id','action_type','sku_code'], true) ? $input['sort'] : 'created_at';
    $order = strtoupper((string) ($input['order'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
    $sortExpression = $sort === 'user_id' ? 'COALESCE(al.user_id,-1)' : "COALESCE(al.{$sort},'')";
    return ['where'=>$where,'params'=>$params,'types'=>$types,'sort'=>$sort,'order'=>$order,'sort_expression'=>$sortExpression];
}

function dimsAuditCsvCell($value) {
    if (is_string($value) && preg_match('/^(?:[\x00-\x20]*[=+\-@]|[\t\r\n])/', $value)) return "'" . $value;
    return $value ?? '';
}

/** Keyset batches inside one repeatable-read snapshot; caller owns the transaction. */
function dimsAuditExportRows($conn, $filters, $cutoff, $batchSize = 500) {
    $cursor = null;
    $cursorId = null;
    do {
        $where = $filters['where'];
        $where[] = 'al.id<=?';
        $params = array_merge($filters['params'], [$cutoff]);
        $types = $filters['types'] . 'i';
        $expression = $filters['sort_expression'];
        $order = $filters['order'];
        if ($cursorId !== null) {
            $compare = $order === 'ASC' ? '>' : '<';
            $where[] = "({$expression} {$compare} ? OR ({$expression} = ? AND al.id {$compare} ?))";
            array_push($params, $cursor, $cursor, $cursorId);
            $types .= 'ssi';
        }
        $params[] = $batchSize;
        $types .= 'i';
        $sql = 'SELECT al.*,COALESCE(al.actor_name,u.username,\'Unknown\') display_actor,' . $expression . ' cursor_value FROM activity_logs al LEFT JOIN users u ON u.id=al.user_id WHERE ' . implode(' AND ', $where) . " ORDER BY {$expression} {$order},al.id {$order} LIMIT ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($rows as $row) {
            $cursor = $row['cursor_value'];
            $cursorId = (int) $row['id'];
            yield $row;
        }
    } while (count($rows) === $batchSize);
}
