-- Optional maintenance migration for existing JSM installations (MySQL/MariaDB).
-- Replace #__ with the actual Joomla table prefix before executing manually.
-- Back up the database, stop concurrent writes and check available disk space.
-- Inspect existing indexes first. Skip ALTER if a usable index already starts
-- with import_match_id, round_id (in that order), regardless of its name.
-- If the name import_match_id is already used by another index, investigate
-- before executing. Do not drop existing indexes automatically.
-- DDL may lock/rebuild the table and commits implicitly; no rollback guarantee.
-- Not an automatic Joomla schema update.

SHOW INDEX FROM `#__sportsmanagement_match`;

-- Run the following statement separately only after reviewing SHOW INDEX.
-- ALTER TABLE `#__sportsmanagement_match`
--   ADD INDEX `import_match_id` (`import_match_id`, `round_id`);
