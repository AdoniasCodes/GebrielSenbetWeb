-- 036_qr_attendance.sql
-- QR attendance. qr_secret signs the code on the teacher's screen and never leaves
-- the server. qr_status is what a scan records now; NULL means scanning is closed.

SET NAMES utf8mb4;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'attendance_sessions' AND column_name = 'qr_secret') = 0,
              'ALTER TABLE attendance_sessions ADD COLUMN qr_secret CHAR(64) NULL AFTER notes, ADD COLUMN qr_status ENUM(''present'',''late'') NULL AFTER qr_secret',
              'DO 0');
PREPARE st FROM @ddl;
EXECUTE st;
DEALLOCATE PREPARE st;

INSERT INTO app_settings (setting_key, setting_value)
VALUES ('migration_036_applied', '1')
ON DUPLICATE KEY UPDATE setting_value = '1';
