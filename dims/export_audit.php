<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/includes/audit_query.php';
if (!isLoggedIn() || !hasRole('admin')) { http_response_code(403); exit('Admin access required.'); }
if ($_SERVER['REQUEST_METHOD'] !== 'GET') { http_response_code(405); exit; }
try {
    $filters = dimsAuditQuery($_GET);
    $cutoff = (int) $conn->query('SELECT COALESCE(MAX(id),0) FROM activity_logs')->fetch_row()[0];
    $recordedFilters = array_intersect_key($_GET, array_flip(['action','user','module','entity_id','actor_type','source','outcome','operation_id','date_from','date_to','search','sort','order']));
    dimsWriteAudit($conn, 'export_csv', 'activity_logs', null, null, 'Audit CSV export requested', null, null, 'requested', ['filters'=>$recordedFilters,'cutoff_id'=>$cutoff]);
    session_write_close();
    $conn->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $conn->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
    $rows = dimsAuditExportRows($conn, $filters, $cutoff);
    $rows->rewind();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="dims-audit-' . gmdate('Ymd-His') . '.csv"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    $output = fopen('php://output', 'wb');
    fwrite($output, "\xEF\xBB\xBF");
    $columns = ['id','created_at','user_id','display_actor','actor_type','source','entity_type','entity_id','action_type','outcome','description','operation_id','related_context','old_values','new_values','ip_address'];
    fputcsv($output, ['Audit ID','Timestamp (UTC)','User ID','Actor','Actor type','Source','Module','Entity ID','Action','Outcome','Description','Operation ID','Related context (JSON)','Old values (JSON)','New values (JSON)','IP address'], ',', '"', '');
    while ($rows->valid()) {
        $row = $rows->current();
        $values = [];
        foreach ($columns as $column) $values[] = dimsAuditCsvCell($row[$column]);
        fputcsv($output, $values, ',', '"', '');
        $rows->next();
    }
    fclose($output);
    $conn->commit();
} catch (Throwable $error) {
    $conn->rollback();
    error_log('Audit CSV export failed: ' . $error->getMessage());
    if (!headers_sent()) { http_response_code(500); echo 'Audit export failed.'; }
}
