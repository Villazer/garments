-- Session 6: settings used by staff order processing (data only, no schema change).
-- Safe to run more than once. The yearly slip counters (order_slip_seq_YYYY) are
-- created automatically the first time a slip is issued in a year.
INSERT IGNORE INTO settings (setting_key, setting_value, value_type, description) VALUES
  ('order_slip_format',   '{prefix}-{year}-{seq:4}', 'string', 'Official Order Slip No. format. Tokens: {prefix} {year} {yy} {seq:N} (N = zero padding). Max 20 characters.'),
  ('expiring_soon_hours', '24', 'int', 'Orders list: highlight unpaid holds ending within this many hours'),
  ('claim_warning_days',  '3',  'int', 'Orders list: highlight paid orders whose claim period ends within this many days');
