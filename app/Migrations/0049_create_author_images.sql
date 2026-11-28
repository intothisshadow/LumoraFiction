-- Each author's own picture library. The files are the same ones story covers use (content/uploads/covers), so a story keeps
-- naming its file in cover_file and only gains the number of the library picture it came from. A cover with no number is a
-- cover as before. owner_id is not a foreign key, so deleting an account never removes a picture a kept story still shows.
-- size_bytes is the full-size and the thumbnail file together and is what counts against the author's allowance. News
-- pictures keep their own table: they belong to the site and are shared between editors, with different rules.
-- Additive only. To undo this by hand, drop the stories column (and its index) and this table; every cover stays.
CREATE TABLE {prefix}author_images (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_id INT UNSIGNED NOT NULL,
    file_name VARCHAR(48) NOT NULL,
    label VARCHAR(150) NOT NULL DEFAULT '',
    default_alt VARCHAR(250) NOT NULL DEFAULT '',
    width SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    height SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    thumb_width SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    thumb_height SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    size_bytes INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uniq_file_name (file_name),
    KEY idx_owner_created (owner_id, created_at),
    KEY idx_owner_label (owner_id, label),
    KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE {prefix}stories ADD COLUMN cover_image_id INT UNSIGNED NULL AFTER cover_alt;
ALTER TABLE {prefix}stories ADD KEY idx_cover_image (cover_image_id);
