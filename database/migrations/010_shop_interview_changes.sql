-- =====================================================================
--  Migration 010: changes from the Garment Shop interview sheet
--  Run on MariaDB 10.4+ (XAMPP) in phpMyAdmin: select wmsu_garment_shop,
--  Import this file. Safe to run twice (idempotent).
--
--  VALUES MARKED [PLACEHOLDER] ARE NOT FROM THE SHOP. They are typical
--  figures used by other Philippine schools (refundable toga deposit
--  PHP 1,000; toga fees PHP 350-600). Replace them in Admin > Items
--  or Settings once the shop confirms. Everything else is from the sheet.
-- =====================================================================
USE wmsu_garment_shop;
SET NAMES utf8mb4;

-- 1. Settings ---------------------------------------------------------
-- From the sheet: claim period 10 days (Q3), late fine PHP 100 per day (Q16),
-- toga due the day after graduation (Q15), tailoring takes 10+ days (Q28).
INSERT INTO settings (setting_key, setting_value, value_type, description) VALUES
  ('claim_period_days',              '10',    'int',     'Days after payment before a paid, unclaimed order is flagged (shop: 10 days)'),
  ('toga_late_fine_per_day',         '100.00','decimal', 'Toga late-return fine per day (shop: PHP 100 per day)'),
  ('toga_due_days_after_graduation', '1',     'int',     'Toga is due this many days after the graduation date (shop: the day after)'),
  ('toga_rental_term',               'graduation_date_plus_1', 'string', 'Toga due date rule: day after graduation'),
  ('made_to_order_lead_days',        '10',    'int',     'Tailoring takes at least this many days (shop: 10 days or more)'),
  ('hold_unpaid_hours',              '48',    'int',     '[PLACEHOLDER] Hours an approved, unpaid reservation is held; shop left this blank')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), value_type = VALUES(value_type), description = VALUES(description);

-- Assumptions that never overwrite a value an admin already set.
INSERT IGNORE INTO settings (setting_key, setting_value, value_type, description) VALUES
  ('low_stock_default',   '5',                      'int',    '[PLACEHOLDER] Low-stock number when a size has no threshold of its own; shop left this blank'),
  ('order_slip_format',   '{prefix}-{year}-{seq:4}', 'string', '[PLACEHOLDER] Order slip number format; numbering restarts every year');

-- 2. Graduate school level and graduate programs (toga degrees, Q13, Q19) ---
INSERT IGNORE INTO education_levels (code, name, sort_order) VALUES ('graduate', 'Graduate School', 5);

INSERT IGNORE INTO courses (code, name, college) VALUES
  ('OTHER-UG',  'Other Bachelor''s Degree',           'Undergraduate programs'),
  ('MASTERS',   'Master''s Degree',                   'Graduate School'),
  ('DOCTORAL',  'Doctoral Degree',                    'Graduate School'),
  ('JD',        'Juris Doctor',                       'College of Law'),
  ('MD',        'Doctor of Medicine',                 'School of Medicine');

-- 3. Graduation date on the academic period (toga due date) ---------------
ALTER TABLE academic_periods ADD COLUMN IF NOT EXISTS graduation_date DATE NULL AFTER end_date;
-- Set it per period, for example:
--   UPDATE academic_periods SET graduation_date = '2027-06-20' WHERE is_current = 1;
-- While it is NULL the old rule (end of the academic period) is used.

-- 4. Items: deposit, tailoring lead time ------------------------------------
ALTER TABLE items ADD COLUMN IF NOT EXISTS deposit_amount  DECIMAL(10,2) NULL        AFTER max_qty_per_request;
ALTER TABLE items ADD COLUMN IF NOT EXISTS lead_time_days  SMALLINT UNSIGNED NULL    AFTER deposit_amount;

UPDATE items SET lead_time_days = 10 WHERE item_type = 'made_to_order' AND lead_time_days IS NULL;
-- Q5: no per-person limit. 50 is the highest the staff form allows; stock still decides.
UPDATE items SET max_qty_per_request = 50 WHERE item_type IN ('ready_made', 'made_to_order');
-- Q29: only small alterations, paid at the cashier.
UPDATE items SET name = 'Minor Alteration - Hemming',
                 description = 'Small or minor alterations only (for example hemming). Pay through the cashier.'
 WHERE item_code = 'ALT-HEM';

-- 5. Toga items per degree (fee depends on degree, Q13) ----------------------
UPDATE items SET name = 'Undergraduate (Bachelor) Toga Set',
                 description = 'Graduation toga, cap and hood for a bachelor''s degree (rental)'
 WHERE item_code = 'TOGA-BACH';

INSERT IGNORE INTO items (category_id, education_level_id, item_code, name, description,
                          item_type, reservation_mode, max_qty_per_request, tracks_stock, deposit_amount)
SELECT (SELECT category_id FROM categories WHERE name = 'Togas'),
       (SELECT education_level_id FROM education_levels WHERE code = 'graduate'),
       t.code, t.name, t.descr, 'rental', 'approval', 1, 1, 1000.00
  FROM (SELECT 'TOGA-MASTERS'  AS code, 'Master''s Toga Set'       AS name, 'Graduation toga, hood and cap for a master''s degree (rental)'  AS descr
        UNION ALL SELECT 'TOGA-DOCTORAL', 'Doctoral Toga Set',        'Graduation toga, hood and cap for a doctoral degree (rental)'
        UNION ALL SELECT 'TOGA-JD',       'Juris Doctor Toga Set',    'Graduation toga, hood and cap for Juris Doctor (rental)'
        UNION ALL SELECT 'TOGA-MD',       'Doctor of Medicine Toga Set', 'Graduation toga, hood and cap for Doctor of Medicine (rental)') t;

-- [PLACEHOLDER] refundable deposit for graduate school togas (Q14 left the amount blank)
UPDATE items SET deposit_amount = 1000.00 WHERE item_code IN ('TOGA-MASTERS', 'TOGA-DOCTORAL', 'TOGA-JD', 'TOGA-MD') AND deposit_amount IS NULL;

-- [PLACEHOLDER] fees and sample stock per size
INSERT IGNORE INTO item_variants (item_id, size_label, sku, unit_price, quantity_on_hand, low_stock_threshold)
SELECT i.item_id, s.size_label, CONCAT(i.item_code, '-', s.size_label), p.price, 5, 2
  FROM items i
  JOIN (SELECT 'TOGA-MASTERS' AS code, 500.00 AS price
        UNION ALL SELECT 'TOGA-DOCTORAL', 600.00
        UNION ALL SELECT 'TOGA-JD',       600.00
        UNION ALL SELECT 'TOGA-MD',       600.00) p ON p.code = i.item_code
 CROSS JOIN (SELECT 'S' AS size_label UNION ALL SELECT 'M' UNION ALL SELECT 'L' UNION ALL SELECT 'XL') s;

INSERT INTO inventory_movements (variant_id, movement_type, on_hand_delta, reserved_delta, user_id, reason)
SELECT v.variant_id, 'restock', v.quantity_on_hand, 0, NULL, 'Opening stock (migration 010 sample)'
  FROM item_variants v JOIN items i ON i.item_id = v.item_id
 WHERE i.item_code IN ('TOGA-MASTERS', 'TOGA-DOCTORAL', 'TOGA-JD', 'TOGA-MD')
   AND v.quantity_on_hand > 0
   AND NOT EXISTS (SELECT 1 FROM inventory_movements m WHERE m.variant_id = v.variant_id);

-- 6. Rentals: return details (Q16, Q17) ------------------------------------
ALTER TABLE rentals ADD COLUMN IF NOT EXISTS late_days          SMALLINT UNSIGNED NULL AFTER penalty_amount;
ALTER TABLE rentals ADD COLUMN IF NOT EXISTS late_fine_amount   DECIMAL(10,2) NULL     AFTER late_days;
ALTER TABLE rentals ADD COLUMN IF NOT EXISTS damage_amount      DECIMAL(10,2) NULL     AFTER late_fine_amount;
ALTER TABLE rentals ADD COLUMN IF NOT EXISTS damage_assessed_by INT UNSIGNED NULL      AFTER damage_amount;
ALTER TABLE rentals ADD COLUMN IF NOT EXISTS return_or_no       VARCHAR(30) NULL       AFTER damage_assessed_by;
ALTER TABLE rentals ADD CONSTRAINT fk_rentals_damage_by FOREIGN KEY IF NOT EXISTS (damage_assessed_by) REFERENCES users (user_id);

-- 7. Refunds (Q26: the client writes a letter) -------------------------------
CREATE TABLE IF NOT EXISTS refunds (
  refund_id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id           BIGINT UNSIGNED NOT NULL,
  refund_type        ENUM('order_cancelled','toga_deposit','other') NOT NULL,
  amount             DECIMAL(10,2) NOT NULL,
  letter_received_on DATE NOT NULL,                 -- date of the client's refund letter
  refund_ref_no      VARCHAR(30) NULL,              -- cashier refund voucher / reference
  reason             VARCHAR(255) NOT NULL,
  approved_by        INT UNSIGNED NOT NULL,         -- manager
  created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (refund_id),
  KEY idx_refunds_order (order_id),
  CONSTRAINT fk_refunds_order FOREIGN KEY (order_id) REFERENCES orders (order_id),
  CONSTRAINT fk_refunds_user  FOREIGN KEY (approved_by) REFERENCES users (user_id),
  CONSTRAINT chk_refunds_amount CHECK (amount > 0)
) ENGINE=InnoDB;

-- 8. Toga due date and default deposit, applied by the database itself -------
--    so sp_approve_order, the PHP request page and staff pages all agree.
DELIMITER $$

DROP FUNCTION IF EXISTS fn_toga_due_date$$
CREATE FUNCTION fn_toga_due_date(p_period INT UNSIGNED) RETURNS DATE
READS SQL DATA
BEGIN
  DECLARE v_grad DATE;
  SELECT graduation_date INTO v_grad FROM academic_periods WHERE academic_period_id = p_period;
  IF v_grad IS NULL THEN
    RETURN NULL;     -- no graduation date set: callers keep their own due date
  END IF;
  RETURN DATE_ADD(v_grad, INTERVAL fn_setting_int('toga_due_days_after_graduation', 1) DAY);
END$$

DROP TRIGGER IF EXISTS trg_rentals_bi$$
CREATE TRIGGER trg_rentals_bi BEFORE INSERT ON rentals FOR EACH ROW
BEGIN
  DECLARE v_due DATE;
  SET v_due = fn_toga_due_date(NEW.academic_period_id);
  IF v_due IS NOT NULL THEN
    SET NEW.due_date = v_due;
  END IF;
  IF NEW.deposit_amount IS NULL THEN
    SET NEW.deposit_amount = (SELECT i.deposit_amount FROM item_variants v JOIN items i ON i.item_id = v.item_id
                               WHERE v.variant_id = NEW.variant_id);
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_rentals_bu$$
CREATE TRIGGER trg_rentals_bu BEFORE UPDATE ON rentals FOR EACH ROW
BEGIN
  DECLARE v_due DATE;
  IF OLD.status = 'cancelled' AND NEW.status = 'reserved' THEN   -- order re-approved after a revert
    SET v_due = fn_toga_due_date(NEW.academic_period_id);
    IF v_due IS NOT NULL THEN
      SET NEW.due_date = v_due;
    END IF;
  END IF;
END$$

DELIMITER ;

-- Open rentals follow the graduation date too (does nothing while it is NULL).
UPDATE rentals SET due_date = fn_toga_due_date(academic_period_id)
 WHERE status IN ('reserved', 'released') AND fn_toga_due_date(academic_period_id) IS NOT NULL;

-- 9. Q7 / Q1 (view-only website): the sheet says "walk-in only" for every item.
--    Leave this commented until the shop confirms online requests are NOT wanted.
--    It switches off online reservation and toga requests for every item:
-- UPDATE items SET reservation_mode = 'none';
