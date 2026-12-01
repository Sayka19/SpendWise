-- Run once on an existing SpendWise database (needs MariaDB, as shipped with XAMPP).
-- Until now these objects were created automatically while pages were being served, which required the web app's
-- database user to have CREATE/ALTER rights. They are now created here (and by install.sql for new installs),
-- so the app's user only needs ordinary SELECT/INSERT/UPDATE/DELETE rights.

ALTER TABLE `admin_logs` ADD COLUMN IF NOT EXISTS `ip` varchar(45) DEFAULT NULL;

CREATE TABLE IF NOT EXISTS `password_otps` (
  `user_id` int(11) NOT NULL,
  `otp_hash` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `sent_count` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `window_start` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`),
  CONSTRAINT `password_otps_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `budget_alert_log` (
  `user_id` int(11) NOT NULL,
  `category_id` int(11) NOT NULL,
  `year` smallint(6) NOT NULL,
  `month` tinyint(4) NOT NULL,
  `level` tinyint(4) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`category_id`,`year`,`month`,`level`),
  CONSTRAINT `budget_alert_log_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
