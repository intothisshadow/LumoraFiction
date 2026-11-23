-- Comments on news posts. A comment says what it is attached to: a chapter (story_id and chapter_id, as before) or a news
-- post (news_id, with story_id and chapter_id left at 0). Every existing query filters on a positive story or chapter number,
-- so a news comment can never appear in one, and no existing comment changes (news_id is 0 for all of them).
-- Additive only: a new column with a default, an index for listing a post's comments in order, and the post's own switch,
-- which is off so no existing post starts taking comments.
ALTER TABLE {prefix}comments ADD COLUMN news_id INT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE {prefix}comments ADD KEY idx_news_listing (news_id, status, created_at, id);
ALTER TABLE {prefix}news_posts ADD COLUMN allow_comments TINYINT(1) NOT NULL DEFAULT 0;
