-- =====================================================================
--  Migration 012: graduation date per course (department), toga due dates follow it
--  Run on MariaDB 10.4+ (XAMPP) in phpMyAdmin: select wmsu_garment_shop, Import. Safe to run twice.
--  Run AFTER 010 and 011.
--
--  RULE (lookup order for a student's toga):
--    1. toga_graduation_dates row for (academic period, the student's course)
--    2. academic_periods.graduation_date (the old single date, now the default)
--    3. none known  ->  rentals.due_date stays NULL ("to be confirmed")
--  Due date = graduation date + setting toga_due_days_after_graduation (shop: 1 day).
--
--  BEHAVIOUR CHANGE: migration 010 kept the end of the academic period as the due date while no graduation
--  date was set. That date was a guess and flagged togas overdue wrongly, so now the due date stays NULL until a
--  date is entered; the overdue job and late fines skip rentals without a due date.
--  Dates are entered on admin/toga_schedule.php (manager or admin).
-- =====================================================================
USE wmsu_garment_shop;
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS toga_graduation_dates (
  toga_grad_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  academic_period_id  INT UNSIGNED NOT NULL,
  course_id           SMALLINT UNSIGNED NOT NULL,       -- department / degree as listed in `courses`
  graduation_date     DATE NOT NULL,
  note                VARCHAR(255) NULL,
  updated_by          INT UNSIGNED NULL,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (toga_grad_id),
  UNIQUE KEY uq_toga_grad_period_course (academic_period_id, course_id),
  KEY idx_toga_grad_course (course_id),
  CONSTRAINT fk_toga_grad_period FOREIGN KEY (academic_period_id) REFERENCES academic_periods (academic_period_id),
  CONSTRAINT fk_toga_grad_course FOREIGN KEY (course_id) REFERENCES courses (course_id),
  CONSTRAINT fk_toga_grad_user   FOREIGN KEY (updated_by) REFERENCES users (user_id)
) ENGINE=InnoDB;

DELIMITER $$

DROP FUNCTION IF EXISTS fn_toga_due_date_for_student$$
CREATE FUNCTION fn_toga_due_date_for_student(p_period INT UNSIGNED, p_student BIGINT UNSIGNED) RETURNS DATE
READS SQL DATA
BEGIN
  DECLARE v_grad DATE DEFAULT NULL;
  DECLARE v_course SMALLINT UNSIGNED DEFAULT NULL;
  SELECT course_id INTO v_course FROM students WHERE student_id = p_student;
  IF v_course IS NOT NULL THEN
    SELECT graduation_date INTO v_grad FROM toga_graduation_dates
     WHERE academic_period_id = p_period AND course_id = v_course;
  END IF;
  IF v_grad IS NULL THEN
    SELECT graduation_date INTO v_grad FROM academic_periods WHERE academic_period_id = p_period;
  END IF;
  IF v_grad IS NULL THEN
    RETURN NULL;
  END IF;
  RETURN DATE_ADD(v_grad, INTERVAL fn_setting_int('toga_due_days_after_graduation', 1) DAY);
END$$

DROP TRIGGER IF EXISTS trg_rentals_bi$$
CREATE TRIGGER trg_rentals_bi BEFORE INSERT ON rentals FOR EACH ROW
BEGIN
  SET NEW.due_date = fn_toga_due_date_for_student(NEW.academic_period_id, NEW.student_id);
  IF NEW.deposit_amount IS NULL THEN
    SET NEW.deposit_amount = (SELECT i.deposit_amount FROM item_variants v JOIN items i ON i.item_id = v.item_id
                               WHERE v.variant_id = NEW.variant_id);
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_rentals_bu$$
CREATE TRIGGER trg_rentals_bu BEFORE UPDATE ON rentals FOR EACH ROW
BEGIN
  IF OLD.status = 'cancelled' AND NEW.status = 'reserved' THEN   -- order re-approved after a revert
    SET NEW.due_date = fn_toga_due_date_for_student(NEW.academic_period_id, NEW.student_id);
  END IF;
END$$

-- A student whose course is filled in or corrected: their open rentals follow that course's date.
DROP TRIGGER IF EXISTS trg_students_au$$
CREATE TRIGGER trg_students_au AFTER UPDATE ON students FOR EACH ROW
BEGIN
  IF NOT (OLD.course_id <=> NEW.course_id) THEN
    UPDATE rentals SET due_date = fn_toga_due_date_for_student(academic_period_id, NEW.student_id)
     WHERE student_id = NEW.student_id AND status IN ('reserved', 'released', 'overdue');
  END IF;
END$$

DELIMITER ;

-- Open rentals follow the new rule now (due date NULL where no date is known), and an 'overdue' flag that no
-- longer fits (no date, or a date still ahead) goes back to 'released'.
UPDATE rentals SET due_date = fn_toga_due_date_for_student(academic_period_id, student_id)
 WHERE status IN ('reserved', 'released', 'overdue');
UPDATE rentals SET status = 'released'
 WHERE status = 'overdue' AND (due_date IS NULL OR due_date >= CURDATE());
