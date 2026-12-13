-- =====================================================================
--  Migration 005 - Session 7: Inventory management
--  MariaDB 10.4+ syntax (IF NOT EXISTS), safe to run more than once.
--  Run in phpMyAdmin (Import) or:  mysql.exe -u root wmsu_garment_shop < 005_inventory_management.sql
--
--  1. waitlist: staff follow-up status (waiting / contacted / fulfilled /
--     cancelled). The existing notified_at column is reused as "contacted at".
--  2. restock_schedule: adds the 'cancelled' status (the schema only had
--     scheduled / delivered / delayed). 'delivered' = received.
-- =====================================================================
USE wmsu_garment_shop;

ALTER TABLE waitlist
  ADD COLUMN IF NOT EXISTS status ENUM('waiting','contacted','fulfilled','cancelled') NOT NULL DEFAULT 'waiting' AFTER email,
  ADD COLUMN IF NOT EXISTS contacted_by INT UNSIGNED NULL AFTER notified_at,
  ADD COLUMN IF NOT EXISTS closed_at DATETIME NULL AFTER contacted_by,
  ADD COLUMN IF NOT EXISTS closed_by INT UNSIGNED NULL AFTER closed_at,
  ADD COLUMN IF NOT EXISTS staff_note VARCHAR(255) NULL AFTER closed_by;

ALTER TABLE waitlist
  ADD INDEX IF NOT EXISTS idx_waitlist_status (status, variant_id);

-- Rows that were already marked as notified before this migration
UPDATE waitlist SET status = 'contacted' WHERE status = 'waiting' AND notified_at IS NOT NULL;

ALTER TABLE restock_schedule
  MODIFY COLUMN status ENUM('scheduled','delivered','delayed','cancelled') NOT NULL DEFAULT 'scheduled';
