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
