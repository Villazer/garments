# HANDOFF: Toga Rentals area and go-live preparation

## Built
- includes/toga_returns.php: list/count/fetch helpers, `tret_return()` (own transaction, does not use sp_return_rental), `tret_assess_damage()`
- admin/rentals.php (list, tabs with counts, search, overdue highlight), admin/rental_return.php (return screen), admin/rental_form.php (printable form)
- includes/measurements.php + admin/_order_extras.php (tailoring measurements, rental links on the order page)
- includes/shop_switches.php (view-only switch, manager sign-off check), admin/online_mode.php (switch page)
- database/migrations/011_rentals_area_and_switches.sql, assets/css/rentals_area.css
- docs/GO_LIVE.md, docs/MANUAL_EDITS.md, tools/backup_db.bat, tools/backup.cnf.example
- tests/rentals (setup_db.sh, schema_010_stub.sql, stub.php, run_tests.php), tests/extras/run_tests.php

## Decisions
- A rental is "overdue" on screen when released and its due date is before today, even if the daily job has not flagged it yet.
- Late days = days after due_date; suggested fine = tog_late_fine(due, today) when it works, else days x toga_late_fine_per_day.
- A clerk may record a damaged/lost return with no amount; a manager/admin sets the amount later on the same screen (`tret_assess_damage`). penalty_amount is kept = late fine + damage.
- Damaged/lost: no restock, 'adjustment' movement with on_hand_delta 0 (the toga already left on_hand when it was rented out).
- deposit_returned is only stored when the rental has a deposit.
- Placeholders: lost-toga price (manager decides), real phone/email, backup folder, graduate deposit amount.

## Added: graduation dates per course (migration 012)
- Table `toga_graduation_dates` (period + course -> date), function `fn_toga_due_date_for_student`, triggers `trg_rentals_bi`, `trg_rentals_bu` (replaced) and `trg_students_au` (new).
- includes/toga_schedule.php (prefix tgs_), admin/toga_schedule.php; due-date-aware list/return/form.
- Lookup: course date, else academic_periods.graduation_date, else NULL ("to be confirmed"). Changing a date re-computes OPEN rentals only (reserved/released/overdue) and logs `rental_due_date_changed` per rental.
- Library renamed to includes/toga_returns.php (prefix tret_) because the Session 8 includes/rentals.php must stay.
- Tests: `sh tests/rentals/setup_db.sh <base.sql>` then `php tests/rentals/run_tests.php`, `php tests/extras/run_tests.php`, `php tests/schedule/run_tests.php`.
  The setup uses copies of the shop's real migration 010 and toga_rules.php (in tests/rentals).
