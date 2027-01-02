-- 037_email_optional.sql
-- Students sign in with a phone number, so an account no longer needs an email.
-- The unique key stays: it allows many NULLs and still blocks a repeated email.

SET NAMES utf8mb4;

ALTER TABLE users MODIFY email VARCHAR(190) NULL;

INSERT INTO app_settings (setting_key, setting_value)
VALUES ('migration_037_applied', '1')
ON DUPLICATE KEY UPDATE setting_value = '1';
