-- 038_app_keys.sql
-- Sign-in keys for the phone app, one row per signed-in phone. Only the sha256 of a
-- key is kept. pw_mark ties it to the password it was made with, so a password
-- change ends it the same way it ends a web session (see src/Session.php).

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS app_keys (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  key_hash CHAR(64) NOT NULL,
  pw_mark CHAR(16) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_app_keys_hash (key_hash),
  CONSTRAINT fk_app_keys_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

INSERT INTO app_settings (setting_key, setting_value)
VALUES ('migration_038_applied', '1')
ON DUPLICATE KEY UPDATE setting_value = '1';
