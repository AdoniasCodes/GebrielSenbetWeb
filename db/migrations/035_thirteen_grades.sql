-- 035_thirteen_grades.sql
-- The school has 13 levels: Kirkos, then grades 1 to 12. Admins add or archive
-- levels in admin > Class Levels; this runs once, so a level they archive stays archived.

SET NAMES utf8mb4;

INSERT INTO class_levels (track_id, name, name_am, sort_order)
SELECT t.id, v.name, v.name_am, v.sort_order
  FROM education_tracks t
  JOIN (SELECT 'Kirkos' AS name, 'ቂርቆስ' AS name_am, 0 AS sort_order
        UNION ALL SELECT 'Grade 12', '12ኛ ክፍል', 12) v
 WHERE t.name = 'Sunday School Curriculum' AND t.is_archived = 0
   AND NOT EXISTS (SELECT 1 FROM app_settings WHERE setting_key = 'migration_035_applied')
   AND NOT EXISTS (SELECT 1 FROM class_levels l WHERE l.track_id = t.id AND l.name = v.name AND l.is_archived = 0);

INSERT INTO app_settings (setting_key, setting_value)
VALUES ('migration_035_applied', '1')
ON DUPLICATE KEY UPDATE setting_value = '1';
