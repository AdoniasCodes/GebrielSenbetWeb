-- 034_church_calendar.sql
-- Feasts now carry a rule instead of a typed date, so every year works itself out:
--   'fixed:MM-DD' an Ethiopian date, 'genna', or a movable day such as 'fasika'.
-- See api/church_calendar_lib.php. Rows without a rule are the school's own days.
-- Existing rows are matched by name, so who serves on them is kept.

SET NAMES utf8mb4;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'holidays' AND column_name = 'rule') = 0,
              'ALTER TABLE holidays ADD COLUMN rule VARCHAR(20) NULL AFTER name_am, ADD COLUMN active_guard TINYINT GENERATED ALWAYS AS (IF(is_archived = 0, 1, NULL)) STORED, ADD UNIQUE KEY uq_holiday_rule (rule, active_guard)',
              'SELECT 1');
PREPARE st FROM @ddl;
EXECUTE st;
DEALLOCATE PREPARE st;

UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am IN ('ጥምቀት', 'በዓለ ጥምቀት')) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'fixed:05-11') t ON 1 = 1
   SET h.rule = 'fixed:05-11' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am IN ('መስቀል', 'በዓለ መስቀል')) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'fixed:01-17') t ON 1 = 1
   SET h.rule = 'fixed:01-17' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am IN ('ገና', 'ልደት', 'ገና (ልደት)', 'በዓለ ልደት', 'ልደተ ክርስቶስ')) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'genna') t ON 1 = 1
   SET h.rule = 'genna' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am IN ('ቡሄ', 'ደብረ ታቦር', 'ደብረታቦር', 'ደብረ ታቦር (ቡሄ)')) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'fixed:12-13') t ON 1 = 1
   SET h.rule = 'fixed:12-13' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am IN ('ሕዳር ጽዮን', 'ኅዳር ጽዮን', 'ህዳር ጽዮን', 'ጽዮን ማርያም')) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'fixed:03-21') t ON 1 = 1
   SET h.rule = 'fixed:03-21' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am IN ('ትንሣኤ', 'ትንሳኤ', 'ፋሲካ', 'ትንሣኤ (ፋሲካ)', 'በዓለ ትንሣኤ')) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'fasika') t ON 1 = 1
   SET h.rule = 'fasika' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am IN ('ስቅለት')) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'siklet') t ON 1 = 1
   SET h.rule = 'siklet' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am IN ('ሆሳዕና', 'ሆሣዕና')) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'hosanna') t ON 1 = 1
   SET h.rule = 'hosanna' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am = 'ቅዱስ ገብርኤል' AND MONTH(holiday_date) = 7) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'fixed:11-19') t ON 1 = 1
   SET h.rule = 'fixed:11-19' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am = 'ቅዱስ ገብርኤል' AND MONTH(holiday_date) = 12) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'fixed:04-19') t ON 1 = 1
   SET h.rule = 'fixed:04-19' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am IN ('እንቁጣጣሽ', 'ዘመን መለወጫ', 'አዲስ ዓመት')) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'fixed:01-01') t ON 1 = 1
   SET h.rule = 'fixed:01-01' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am IN ('ደመራ', 'የመስቀል ደመራ')) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'fixed:01-16') t ON 1 = 1
   SET h.rule = 'fixed:01-16' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am IN ('ከተራ')) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'fixed:05-10') t ON 1 = 1
   SET h.rule = 'fixed:05-10' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am IN ('ዕርገት', 'እርገት')) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'erget') t ON 1 = 1
   SET h.rule = 'erget' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am IN ('ጰራቅሊጦስ', 'ጴራቅሊጦስ')) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'paraclete') t ON 1 = 1
   SET h.rule = 'paraclete' WHERE t.id IS NULL;
UPDATE holidays h JOIN (SELECT MIN(id) AS id FROM holidays WHERE is_archived = 0 AND rule IS NULL AND name_am IN ('ፍልሰታ', 'ፍልሰታ ለማርያም')) x ON x.id = h.id
  LEFT JOIN (SELECT id FROM holidays WHERE is_archived = 0 AND rule = 'fixed:12-16') t ON 1 = 1
   SET h.rule = 'fixed:12-16' WHERE t.id IS NULL;

INSERT INTO holidays (name, name_am, rule, scale, is_recurring_annually)
SELECT n.name, n.name_am, n.rule, n.scale, 1 FROM (
        SELECT 'Ethiopian New Year (Enkutatash)' AS name, 'እንቁጣጣሽ / ቅዱስ ዮሐንስ' AS name_am, 'fixed:01-01' AS rule, 'major' AS scale
  UNION ALL SELECT 'Demera (eve of Meskel)', 'የመስቀል ደመራ', 'fixed:01-16', 'minor'
  UNION ALL SELECT 'Meskel (Finding of the True Cross)', 'መስቀል', 'fixed:01-17', 'major'
  UNION ALL SELECT 'Abune Aregawi', 'አቡነ አረጋዊ', 'fixed:02-14', 'minor'
  UNION ALL SELECT 'Hidar Tsion', 'ኅዳር ጽዮን', 'fixed:03-21', 'major'
  UNION ALL SELECT 'Saint Gabriel (Tahsas)', 'ቅዱስ ገብርኤል (ታኅሳስ)', 'fixed:04-19', 'major'
  UNION ALL SELECT 'Genna (Christmas)', 'ገና (ልደት)', 'genna', 'major'
  UNION ALL SELECT 'Ketera (eve of Timket)', 'ከተራ', 'fixed:05-10', 'minor'
  UNION ALL SELECT 'Timket (Epiphany)', 'ጥምቀት', 'fixed:05-11', 'major'
  UNION ALL SELECT 'Kana ZeGelila', 'ቃና ዘገሊላ', 'fixed:05-12', 'minor'
  UNION ALL SELECT 'Holy Cross', 'መስቀለ ክርስቶስ', 'fixed:07-10', 'minor'
  UNION ALL SELECT 'Medhane Alem', 'መድኃኔ ዓለም', 'fixed:07-27', 'minor'
  UNION ALL SELECT 'Debre Zeit (mid-Lent)', 'ደብረ ዘይት', 'debre_zeit', 'minor'
  UNION ALL SELECT 'Hosanna (Palm Sunday)', 'ሆሳዕና', 'hosanna', 'major'
  UNION ALL SELECT 'Siklet (Good Friday)', 'ስቅለት', 'siklet', 'major'
  UNION ALL SELECT 'Fasika (Easter)', 'ትንሣኤ (ፋሲካ)', 'fasika', 'major'
  UNION ALL SELECT 'Rikbe Kahnat', 'ርክበ ካህናት', 'rikbe_kahnat', 'minor'
  UNION ALL SELECT 'Erget (Ascension)', 'ዕርገት', 'erget', 'major'
  UNION ALL SELECT 'Paraclete (Pentecost)', 'ጰራቅሊጦስ', 'paraclete', 'major'
  UNION ALL SELECT 'Lideta Mariam', 'ልደታ ለማርያም', 'fixed:09-01', 'major'
  UNION ALL SELECT 'Petros and Paulos', 'ጴጥሮስና ጳውሎስ', 'fixed:11-05', 'minor'
  UNION ALL SELECT 'Saint Gabriel (Hamle)', 'ቅዱስ ገብርኤል (ሐምሌ)', 'fixed:11-19', 'major'
  UNION ALL SELECT 'Debre Tabor (Buhe)', 'ደብረ ታቦር (ቡሄ)', 'fixed:12-13', 'major'
  UNION ALL SELECT 'Filseta (Assumption of Mary)', 'ፍልሰታ ለማርያም', 'fixed:12-16', 'major'
) n
 WHERE NOT EXISTS (SELECT 1 FROM app_settings WHERE setting_key = 'migration_034_applied')
   AND NOT EXISTS (SELECT 1 FROM holidays h WHERE h.is_archived = 0 AND h.rule = n.rule);

INSERT INTO app_settings (setting_key, setting_value)
VALUES ('migration_034_applied', '1')
ON DUPLICATE KEY UPDATE setting_value = '1';
