-- =====================================================================
--  Migration 011: toga rentals staff area, manager sign-off switch, view-only switch
--  Safe to run twice (INSERT IGNORE; MariaDB 10.4+).  No tables or columns are renamed or added:
--  everything this session needs was added by migration 010.
--  Run in phpMyAdmin: select wmsu_garment_shop, Import, choose this file.
-- =====================================================================
USE wmsu_garment_shop;

INSERT IGNORE INTO settings (setting_key, setting_value, value_type, description) VALUES
  ('require_manager_signoff', '0', 'bool',
   '1 = an order cannot be marked claimed until the OIC-Manager sign-off is set (the clerk may still issue the slip). 0 = clerk may claim without it.'),
  ('online_requests_open', '1', 'bool',
   '1 = online reservations, toga requests and waitlist are open. 0 = view-only mode: the public site shows a "please visit the shop" notice instead of those forms.');
