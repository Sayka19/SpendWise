-- Run once on an existing SpendWise database to enable the AI chat assistant.
-- (New installs get this from install.sql.)
ALTER TABLE `users` ADD COLUMN `ai_chat_consent` tinyint(1) NOT NULL DEFAULT 0 AFTER `last_login`;

CREATE TABLE IF NOT EXISTS `ai_chat_usage` (
  `user_id` int(11) NOT NULL,
  `day` date NOT NULL,
  `messages` smallint(5) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`user_id`,`day`),
  CONSTRAINT `ai_chat_usage_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
