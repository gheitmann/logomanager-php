-- Run once with a database installation account. Existing users are opted out by default.
ALTER TABLE users ADD COLUMN IF NOT EXISTS notify_pending TINYINT UNSIGNED NOT NULL DEFAULT 0;
