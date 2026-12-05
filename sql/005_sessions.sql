CREATE TABLE IF NOT EXISTS sessions (
    id VARBINARY(128) NOT NULL,
    data MEDIUMBLOB NOT NULL,
    last_activity BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_sessions_last_activity (last_activity)
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE sessions MODIFY COLUMN id VARBINARY(128) NOT NULL;
