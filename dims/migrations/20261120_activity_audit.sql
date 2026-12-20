SET time_zone = '+00:00';

ALTER TABLE activity_logs
    DROP FOREIGN KEY activity_logs_ibfk_1,
    MODIFY user_id INT NULL,
    MODIFY entity_id BIGINT NULL,
    MODIFY created_at DATETIME NULL DEFAULT NULL,
    ADD actor_type VARCHAR(20) NOT NULL DEFAULT 'user',
    ADD actor_name VARCHAR(255) NULL,
    ADD source VARCHAR(100) NOT NULL DEFAULT 'legacy',
    ADD operation_id CHAR(32) NULL,
    ADD outcome VARCHAR(20) NOT NULL DEFAULT 'success',
    ADD related_context LONGTEXT NULL,
    ADD KEY idx_audit_actor_date (user_id,created_at,id),
    ADD KEY idx_audit_entity_date (entity_type,entity_id,created_at,id),
    ADD KEY idx_audit_operation (operation_id,id),
    ADD KEY idx_audit_date (created_at,id),
    ADD CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL;

UPDATE activity_logs a LEFT JOIN users u ON u.id=a.user_id
SET a.actor_name=COALESCE(u.username,'Deleted user');
