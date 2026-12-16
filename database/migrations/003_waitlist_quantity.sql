-- Migration 003: quantity wanted on the waitlist (Session 5)
-- Why: the public waitlist form asks "how many do you need?" so staff know how
-- much of a restock to set aside. The base schema has no column for it.
-- Run it while the wmsu_garment_shop database is selected (phpMyAdmin -> Import).
-- MariaDB syntax (XAMPP). Safe to run twice. The pages still work without it:
-- the quantity field is simply hidden until the column exists.

ALTER TABLE waitlist
  ADD COLUMN IF NOT EXISTS quantity_wanted TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER email;
