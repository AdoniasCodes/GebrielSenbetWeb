-- 033_active_uniques_and_notice_expiry.sql
-- 1. The remaining plain UNIQUE keys counted archived rows, so anything archived
--    could never be added again (subject, class, term, payment, grade and so on).
--    Same active_guard pattern as migration 025. Index names are kept, because
--    the migration 003 probe looks for uq_grade_unique by name. Drop and add sit
--    in ONE ALTER per table: these keys also back foreign keys.
-- 2. One active roll-call per context and date, enforced by the database.
-- 3. Notices can expire.
-- 4. Students imported from CSV had no people row, and people rows were missing
--    phone, address and birth date held only on the student or teacher row. Fill
--    both in, because edits now copy people -> student/teacher.
--
-- Each ALTER is guarded, so a run that stops half way can be run again.

SET NAMES utf8mb4;

-- The parts the pages depend on come first. The key swaps come last, so a problem
-- with one key cannot leave the notices or the people rows half done.

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'notifications' AND column_name = 'expires_at') = 0,
              'ALTER TABLE notifications ADD COLUMN expires_at DATE NULL AFTER is_pinned',
              'SELECT 1');
PREPARE st FROM @ddl;
EXECUTE st;
DEALLOCATE PREPARE st;

-- The Pagume 1, 2018 EC assembly notice (migration 032) is over after that day.
UPDATE notifications SET expires_at = '2026-09-06'
 WHERE expires_at IS NULL AND title_am = 'ጠቅላላ ጉባኤ ስለተጠራ ትምህርት የለም';

INSERT INTO people (user_id, first_name, last_name)
SELECT s.user_id, s.first_name, s.last_name FROM students s
 WHERE s.person_id IS NULL AND NOT EXISTS (SELECT 1 FROM people p WHERE p.user_id = s.user_id);

INSERT INTO people (user_id, first_name, last_name)
SELECT t.user_id, t.first_name, t.last_name FROM teachers t
 WHERE t.person_id IS NULL AND NOT EXISTS (SELECT 1 FROM people p WHERE p.user_id = t.user_id);

UPDATE students s JOIN people p ON p.user_id = s.user_id SET s.person_id = p.id WHERE s.person_id IS NULL;

UPDATE teachers t JOIN people p ON p.user_id = t.user_id SET t.person_id = p.id WHERE t.person_id IS NULL;

UPDATE people p JOIN students s ON s.person_id = p.id
   SET p.phone = COALESCE(NULLIF(p.phone, ''), NULLIF(s.phone, '')),
       p.address = COALESCE(NULLIF(p.address, ''), NULLIF(s.address, '')),
       p.date_of_birth = COALESCE(p.date_of_birth, s.date_of_birth);

UPDATE people p JOIN teachers t ON t.person_id = p.id
   SET p.phone = COALESCE(NULLIF(p.phone, ''), NULLIF(t.phone, ''));

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'subjects' AND column_name = 'active_guard') = 0,
              'ALTER TABLE subjects ADD COLUMN active_guard TINYINT GENERATED ALWAYS AS (IF(is_archived = 0, 1, NULL)) STORED, DROP INDEX uq_subject_name, ADD UNIQUE KEY uq_subject_name (name, active_guard)',
              'SELECT 1');
PREPARE st FROM @ddl;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'education_tracks' AND column_name = 'active_guard') = 0,
              'ALTER TABLE education_tracks ADD COLUMN active_guard TINYINT GENERATED ALWAYS AS (IF(is_archived = 0, 1, NULL)) STORED, DROP INDEX name, ADD UNIQUE KEY name (name, active_guard)',
              'SELECT 1');
PREPARE st FROM @ddl;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'class_levels' AND column_name = 'active_guard') = 0,
              'ALTER TABLE class_levels ADD COLUMN active_guard TINYINT GENERATED ALWAYS AS (IF(is_archived = 0, 1, NULL)) STORED, DROP INDEX uq_track_level, ADD UNIQUE KEY uq_track_level (track_id, name, active_guard)',
              'SELECT 1');
PREPARE st FROM @ddl;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'classes' AND column_name = 'active_guard') = 0,
              'ALTER TABLE classes ADD COLUMN active_guard TINYINT GENERATED ALWAYS AS (IF(is_archived = 0, 1, NULL)) STORED, DROP INDEX uq_class, ADD UNIQUE KEY uq_class (level_id, academic_year, name, active_guard)',
              'SELECT 1');
PREPARE st FROM @ddl;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'academic_terms' AND column_name = 'active_guard') = 0,
              'ALTER TABLE academic_terms ADD COLUMN active_guard TINYINT GENERATED ALWAYS AS (IF(is_archived = 0, 1, NULL)) STORED, DROP INDEX uq_term_name_year, ADD UNIQUE KEY uq_term_name_year (name, academic_year, active_guard)',
              'SELECT 1');
PREPARE st FROM @ddl;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'churches' AND column_name = 'active_guard') = 0,
              'ALTER TABLE churches ADD COLUMN active_guard TINYINT GENERATED ALWAYS AS (IF(is_archived = 0, 1, NULL)) STORED, DROP INDEX uq_church_name, ADD UNIQUE KEY uq_church_name (name, active_guard)',
              'SELECT 1');
PREPARE st FROM @ddl;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'department_levels' AND column_name = 'active_guard') = 0,
              'ALTER TABLE department_levels ADD COLUMN active_guard TINYINT GENERATED ALWAYS AS (IF(is_archived = 0, 1, NULL)) STORED, DROP INDEX uq_deplevel, ADD UNIQUE KEY uq_deplevel (department_id, name, active_guard)',
              'SELECT 1');
PREPARE st FROM @ddl;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'departments' AND column_name = 'active_guard') = 0,
              'ALTER TABLE departments ADD COLUMN active_guard TINYINT GENERATED ALWAYS AS (IF(is_archived = 0, 1, NULL)) STORED, DROP INDEX uq_department_slug, ADD UNIQUE KEY uq_department_slug (slug, active_guard)',
              'SELECT 1');
PREPARE st FROM @ddl;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'payments' AND column_name = 'active_guard') = 0,
              'ALTER TABLE payments ADD COLUMN active_guard TINYINT GENERATED ALWAYS AS (IF(is_archived = 0, 1, NULL)) STORED, DROP INDEX uq_payment_student_term, ADD UNIQUE KEY uq_payment_student_term (student_id, term_id, active_guard)',
              'SELECT 1');
PREPARE st FROM @ddl;
EXECUTE st;
DEALLOCATE PREPARE st;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'grades' AND column_name = 'active_guard') = 0,
              'ALTER TABLE grades ADD COLUMN active_guard TINYINT GENERATED ALWAYS AS (IF(is_archived = 0, 1, NULL)) STORED, DROP INDEX uq_grade_unique, ADD UNIQUE KEY uq_grade_unique (student_id, subject_id, class_id, term_id, active_guard)',
              'SELECT 1');
PREPARE st FROM @ddl;
EXECUTE st;
DEALLOCATE PREPARE st;

-- Merge duplicate roll-calls into the newest one before the key goes on.
INSERT IGNORE INTO attendance_records (session_id, person_id, status, notes)
SELECT d.keep_id, r.person_id, r.status, r.notes
  FROM attendance_records r
  JOIN attendance_sessions s ON s.id = r.session_id AND s.is_archived = 0
  JOIN (SELECT context_type, context_id, session_date, MAX(id) AS keep_id
          FROM attendance_sessions WHERE is_archived = 0
         GROUP BY context_type, context_id, session_date HAVING COUNT(*) > 1) d
    ON d.context_type = s.context_type AND d.context_id = s.context_id AND d.session_date = s.session_date
 WHERE s.id <> d.keep_id
 ORDER BY s.id DESC;

UPDATE attendance_sessions s
  JOIN (SELECT context_type, context_id, session_date, MAX(id) AS keep_id
          FROM attendance_sessions WHERE is_archived = 0
         GROUP BY context_type, context_id, session_date HAVING COUNT(*) > 1) d
    ON d.context_type = s.context_type AND d.context_id = s.context_id AND d.session_date = s.session_date
   SET s.is_archived = 1, s.archived_at = NOW()
 WHERE s.is_archived = 0 AND s.id <> d.keep_id;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.columns
               WHERE table_schema = DATABASE() AND table_name = 'attendance_sessions' AND column_name = 'active_guard') = 0,
              'ALTER TABLE attendance_sessions ADD COLUMN active_guard TINYINT GENERATED ALWAYS AS (IF(is_archived = 0, 1, NULL)) STORED, ADD UNIQUE KEY uq_attsess_active (context_type, context_id, session_date, active_guard)',
              'SELECT 1');
PREPARE st FROM @ddl;
EXECUTE st;
DEALLOCATE PREPARE st;

INSERT INTO app_settings (setting_key, setting_value)
VALUES ('migration_033_applied', '1')
ON DUPLICATE KEY UPDATE setting_value = '1';
