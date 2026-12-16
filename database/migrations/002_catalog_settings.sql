-- Migration 002 (Session 3): data only, new rows in `settings`. Safe to run more than once.
-- Session 9 (Settings page) lets the admin edit these. Until then, edit them here or in phpMyAdmin.
-- Note: settings.setting_value holds at most 255 characters, so keep the announcement short.
USE wmsu_garment_shop;

INSERT IGNORE INTO settings (setting_key, setting_value, value_type, description) VALUES
  ('announcement_enabled', '0',    'bool',   'Show the announcement box on the home page (1 = yes, 0 = no)'),
  ('announcement_text',    '',     'string', 'Home page announcement text (max 255 characters)'),
  ('announcement_style',   'info', 'string', 'Announcement colour: info, warning or success'),
  ('low_stock_default',    '5',    'int',    'Low-stock threshold for sizes whose own threshold is 0'),
  ('catalog_page_size',    '12',   'int',    'Items per page in the catalog (4 to 48)');
