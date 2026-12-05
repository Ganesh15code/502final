CREATE TABLE request_rate_limits (
    scope ENUM('registration', 'checkout') NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    window_started_at BIGINT UNSIGNED NOT NULL,
    request_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (scope, ip_address, window_started_at),
    KEY idx_request_rate_limits_window (window_started_at)
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
