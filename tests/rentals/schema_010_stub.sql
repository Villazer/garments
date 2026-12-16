-- TEST ONLY: a minimal stand-in for migration 010 (the real file was not visible).
-- It adds just the columns/settings the new code reads. Never run this on the real database.
ALTER TABLE rentals
  ADD COLUMN IF NOT EXISTS late_days INT NULL,
  ADD COLUMN IF NOT EXISTS late_fine_amount DECIMAL(10,2) NULL,
  ADD COLUMN IF NOT EXISTS damage_amount DECIMAL(10,2) NULL,
  ADD COLUMN IF NOT EXISTS damage_assessed_by INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS return_or_no VARCHAR(30) NULL;
ALTER TABLE items
  ADD COLUMN IF NOT EXISTS deposit_amount DECIMAL(10,2) NULL,
  ADD COLUMN IF NOT EXISTS lead_time_days SMALLINT UNSIGNED NULL;
UPDATE items SET lead_time_days = 10 WHERE item_type = 'made_to_order';
ALTER TABLE academic_periods ADD COLUMN IF NOT EXISTS graduation_date DATE NULL;
INSERT IGNORE INTO settings (setting_key, setting_value, value_type, description)
  VALUES ('toga_late_fine_per_day', '100', 'decimal', 'Late fine per day');
