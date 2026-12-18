-- Izbiratel - base schema (structure only, no data).
-- Run once on an empty MySQL/MariaDB database. Every other table
-- (poll_votes, analyses, analysis_polls, subscriber_videos, user_subscriptions,
-- video_play_views, e-mail queues, ...) and the extra users columns
-- (OAuth ids, avatar, verification/remember/reset tokens, account deletion)
-- are created automatically by the app on first use.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL,
    email VARCHAR(191) NOT NULL,
    password VARCHAR(255) NULL,
    user_type VARCHAR(20) NOT NULL DEFAULT 'user', -- 'user' or 'admin'
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS polls (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    question VARCHAR(500) NOT NULL,
    description TEXT NULL,
    image_url VARCHAR(500) NULL,
    total_votes INT UNSIGNED NOT NULL DEFAULT 0,
    archived ENUM('no','yes') NOT NULL DEFAULT 'no',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_polls_archived (archived, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS poll_answers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    poll_id INT UNSIGNED NOT NULL,
    label VARCHAR(255) NOT NULL,
    color_hex VARCHAR(7) NULL,
    votes INT UNSIGNED NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    KEY idx_poll_answers_poll (poll_id, sort_order),
    CONSTRAINT fk_poll_answers_poll FOREIGN KEY (poll_id) REFERENCES polls (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Make your own account an admin after registering:
-- UPDATE users SET user_type = 'admin' WHERE email = 'you@example.com';
