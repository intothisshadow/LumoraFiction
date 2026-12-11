-- "Keep me signed in". One row per remembered browser: the cookie carries a selector and a secret, and only a hash of the
-- secret is stored. previous_hash and rotated_at let requests that were sent at the same moment with the same cookie all
-- succeed. users.sessions_revoked_at ends every session that began before it, for "Sign out everywhere".
-- Additive only. To undo this by hand, drop the table and the users column.
CREATE TABLE {prefix}remember_tokens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    selector CHAR(24) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    previous_hash CHAR(64) NULL,
    rotated_at DATETIME NULL,
    device VARCHAR(60) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    last_used_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    UNIQUE KEY uniq_selector (selector),
    KEY idx_user (user_id),
    KEY idx_expires_at (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE {prefix}users ADD COLUMN sessions_revoked_at DATETIME NULL AFTER password_changed_at;
