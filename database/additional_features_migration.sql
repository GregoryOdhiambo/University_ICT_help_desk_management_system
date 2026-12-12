-- One-time, data-preserving upgrade from the original UHMS schema.
-- Do not run this after importing ict_helpdesk.sql; that schema already includes these changes.
USE `ict_helpdesk`;

ALTER TABLE `tickets`
  MODIFY COLUMN `priority` ENUM('Low','Medium','High','Critical') NOT NULL DEFAULT 'Medium',
  ADD COLUMN `assigned_to` INT DEFAULT NULL AFTER `status`,
  ADD COLUMN `sla_due_at` DATETIME DEFAULT NULL AFTER `assigned_to`,
  ADD KEY `idx_tickets_status_priority` (`status`, `priority`),
  ADD KEY `idx_tickets_assigned_to` (`assigned_to`),
  ADD CONSTRAINT `fk_tickets_assignee` FOREIGN KEY (`assigned_to`)
    REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE;

CREATE TABLE `notifications` (
  `notification_id` INT NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `ticket_id` INT DEFAULT NULL,
  `message` VARCHAR(255) NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`notification_id`),
  KEY `idx_notifications_user_read` (`user_id`, `is_read`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notifications_ticket` FOREIGN KEY (`ticket_id`)
    REFERENCES `tickets` (`ticket_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `audit_logs` (
  `audit_id` INT NOT NULL AUTO_INCREMENT,
  `ticket_id` INT DEFAULT NULL,
  `actor_user_id` INT DEFAULT NULL,
  `action` VARCHAR(80) NOT NULL,
  `details` VARCHAR(500) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`audit_id`),
  KEY `idx_audit_ticket` (`ticket_id`),
  CONSTRAINT `fk_audit_actor` FOREIGN KEY (`actor_user_id`)
    REFERENCES `users` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `attachments` (
  `attachment_id` INT NOT NULL AUTO_INCREMENT,
  `ticket_id` INT NOT NULL,
  `original_name` VARCHAR(255) NOT NULL,
  `stored_name` VARCHAR(100) NOT NULL,
  `mime_type` VARCHAR(100) NOT NULL,
  `file_size` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`attachment_id`),
  KEY `idx_attachments_ticket` (`ticket_id`),
  CONSTRAINT `fk_attachments_ticket` FOREIGN KEY (`ticket_id`)
    REFERENCES `tickets` (`ticket_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `feedback` (
  `feedback_id` INT NOT NULL AUTO_INCREMENT,
  `ticket_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `rating` TINYINT UNSIGNED NOT NULL,
  `comments` VARCHAR(1000) NOT NULL DEFAULT '',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`feedback_id`),
  UNIQUE KEY `uq_feedback_ticket` (`ticket_id`),
  CONSTRAINT `fk_feedback_ticket` FOREIGN KEY (`ticket_id`)
    REFERENCES `tickets` (`ticket_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_feedback_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `knowledge_articles` (
  `article_id` INT NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(180) NOT NULL,
  `category` VARCHAR(50) NOT NULL,
  `keywords` VARCHAR(255) NOT NULL DEFAULT '',
  `content` TEXT NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`article_id`),
  FULLTEXT KEY `ft_knowledge_search` (`title`, `keywords`, `content`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `knowledge_articles` (`title`, `category`, `keywords`, `content`) VALUES
('Reconnect to campus Wi-Fi', 'Wi-Fi', 'wireless eduroam network password', 'Forget the campus network on your device, restart Wi-Fi, then connect using your university account. If prompted, accept the current campus certificate. Contact ICT if authentication still fails.'),
('Reset your university email password', 'Email', 'mail password account sign in', 'Use the university password reset page and verify your identity. After changing your password, update saved credentials on your phone and mail applications.'),
('Troubleshoot Moodle access', 'Moodle LMS', 'learning course login browser', 'Confirm you can sign in to the student portal, then open Moodle in a private browser window. Clear cached site data if course pages do not load. Report missing course enrolments to your department.'),
('Student portal and fee statements', 'Student Portal', 'portal fees statement download', 'Sign in using your student credentials and open the finance or statements section. Allow pop-ups for the portal and try downloading the statement again.'),
('Computer laboratory equipment support', 'Computer Lab', 'keyboard monitor hardware lab', 'Note the laboratory room and workstation number, and do not attempt to open or repair university equipment. Report the fault to ICT for assistance.'),
('Check an internet connection', 'Internet Connectivity', 'internet network connection browser', 'Check whether other campus devices have connectivity, reconnect to the approved network, and restart your browser. Include your location and the time the issue started when reporting a fault.');

UPDATE `tickets` t
SET t.assigned_to = (SELECT admin.user_id FROM `users` admin WHERE admin.role = 'admin' ORDER BY admin.user_id LIMIT 1),
    t.sla_due_at = CASE t.priority
      WHEN 'Critical' THEN DATE_ADD(t.created_at, INTERVAL 4 HOUR)
      WHEN 'High' THEN DATE_ADD(t.created_at, INTERVAL 24 HOUR)
      WHEN 'Low' THEN DATE_ADD(t.created_at, INTERVAL 72 HOUR)
      ELSE DATE_ADD(t.created_at, INTERVAL 48 HOUR)
    END;
