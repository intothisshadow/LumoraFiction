-- Kudos: one click from a reader meaning "I liked this", kept per story. A signed-in reader's row carries the account; a
-- guest's row carries only guest_key, a keyed hash of the address and browser that cannot be turned back into either.
-- ip_key is a keyed hash of the address alone, kept to limit how fast one place can give kudos. Neither key is ever shown.
-- No id is a foreign key: the application removes a story's or an account's rows when it removes the story or account.
-- Only a new table and a column with a default, so existing stories behave as before and an older copy of the code runs
-- against this schema unharmed.
CREATE TABLE {prefix}kudos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    story_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    guest_key CHAR(64) NULL,
    ip_key CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uniq_story_user (story_id, user_id),
    UNIQUE KEY uniq_story_guest (story_id, guest_key),
    KEY idx_user (user_id),
    KEY idx_ip_recent (ip_key, created_at),
    KEY idx_user_recent (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 1 means the story's writer allows kudos (the default); 0 hides the button and the count and stops new kudos, and the
-- rows are kept.
ALTER TABLE {prefix}stories ADD COLUMN kudos_allowed TINYINT(1) NOT NULL DEFAULT 1;
