-- A signed-in person's own time zone, an IANA name such as Europe/Helsinki, or NULL for "use the site's time zone".
-- Additive, so an older copy of the code runs against it and no existing account changes.
ALTER TABLE {prefix}users ADD COLUMN time_zone VARCHAR(64) NULL DEFAULT NULL;
