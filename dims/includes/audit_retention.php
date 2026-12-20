<?php

/** Shared retention operation for the CLI and the protected admin form. */
function dimsPurgeAudit($conn, $apply = false, $referenceTime = null) {
    if ($referenceTime === null) $referenceTime = gmdate('Y-m-d H:i:s');
    $stmt = $conn->prepare('SELECT DATE_SUB(?,INTERVAL 3 YEAR)');
    $stmt->bind_param('s', $referenceTime);
    $stmt->execute();
    $cutoff = $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    $stmt = $conn->prepare('SELECT COUNT(*) FROM activity_logs WHERE created_at<?');
    $stmt->bind_param('s', $cutoff);
    $stmt->execute();
    $count = (int) $stmt->get_result()->fetch_row()[0];
    $stmt->close();
    $totalDeleted = 0;
    if ($apply) {
        do {
            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare('DELETE FROM activity_logs WHERE created_at<? ORDER BY created_at,id LIMIT 1000');
                $stmt->bind_param('s', $cutoff);
                $stmt->execute();
                $deleted = $stmt->affected_rows;
                $stmt->close();
                if ($deleted > 0 || $totalDeleted === 0) dimsWriteAudit($conn, 'purge', 'activity_logs', null, null, 'Expired audit history purged', null, ['cutoff_utc'=>$cutoff,'deleted_count'=>$deleted]);
                $conn->commit();
                $totalDeleted += $deleted;
            } catch (Throwable $error) {
                $conn->rollback();
                throw $error;
            }
        } while ($deleted === 1000);
    }
    return ['cutoff'=>$cutoff,'expired_count'=>$count,'deleted_count'=>$totalDeleted,'applied'=>$apply];
}
