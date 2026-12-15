CREATE TABLE IF NOT EXISTS `#__buchsmaintenance_observations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `identity` varchar(191) NOT NULL,
  `target_version` varchar(64) NOT NULL,
  `name` varchar(255) NOT NULL DEFAULT '',
  `installed_version` varchar(64) NOT NULL DEFAULT '',
  `extension_id` int NOT NULL DEFAULT 0,
  `is_core` tinyint NOT NULL DEFAULT 0,
  `severity` tinyint NOT NULL DEFAULT 0,
  `info_url` varchar(1024) DEFAULT NULL,
  `first_seen` datetime NOT NULL,
  `last_seen` datetime NOT NULL,
  `notified_severity` tinyint DEFAULT NULL,
  `security_notified_at` datetime DEFAULT NULL,
  `unknown_notified_at` datetime DEFAULT NULL,
  `notify_attempts` int NOT NULL DEFAULT 0,
  `last_attempt_at` datetime DEFAULT NULL,
  `last_error` varchar(255) DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_identity_target` (`identity`, `target_version`),
  KEY `idx_resolved` (`resolved_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `#__buchsmaintenance_state` (
  `name` varchar(100) NOT NULL,
  `value` text NOT NULL,
  `expires` bigint NOT NULL DEFAULT 0,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `#__buchsmaintenance_state` (`name`, `value`, `expires`) VALUES ('lock', '', 0);
