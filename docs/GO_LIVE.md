# Go-live checklist: WMSU Garment Shop

Do these in order, on the real shop computer, **after a full backup** (`tools\backup_db.bat`).
Tick each box. Anything marked [PLACEHOLDER] must be confirmed with the shop before opening.

## 1. Code and configuration
- [ ] `config/config.php`: set `'debug' => false`. (With debug on, error details are shown to visitors.)
- [ ] Delete `setup_check.php` and `styleguide.php` from the project folder.
- [ ] `config/config.php` > `shop`: replace the sample `phone` and `email` with the real ones. [PLACEHOLDER] (address and hours are already set: Normal Road, Baliwasan, Zamboanga City, 8 AM to 5 PM.)
- [ ] `config/config.php` > `db`: use a database user other than `root` with a password, if the computer is reachable from other computers.
- [ ] Open `http://localhost/garments/setup_check.php` once **before** deleting it and fix any Fail row.

## 2. Accounts (2 admin clerks, 1 manager, 1 admin)
- [ ] Sign in as `admin`, open **Users**, create the two clerk accounts (role Staff), the manager (role Manager) and a personal Administrator account.
- [ ] Give each person a password in person and ask them to change it (Change password).
- [ ] Change the sample passwords from the command line, for each remaining sample account (`admin`, `staff01`, `manager`):
      `C:\xampp\php\php.exe tools\set_password.php admin "NewPassword123"`
- [ ] **Deactivate** the sample accounts you no longer need (`staff01`, `manager`). Accounts are never deleted.
- [ ] The README sample password `ChangeMe#2026` must not work any more (check by trying it).

## 3. Remove sample data
Do this **after the backup**, in phpMyAdmin > SQL, on `wmsu_garment_shop`. It deletes every sample order, customer, student,
payment, rental, measurement, waitlist and restock row. It keeps the catalog (items and sizes), settings and users.
Orders cascade to their lines, measurements and rentals. If your `refunds` table exists, it is cleared first.

```sql
DELETE FROM refunds;            -- skip this line if you get "table doesn't exist"
DELETE FROM payments;
DELETE FROM orders;             -- also removes order_items, measurements, rentals
DELETE FROM waitlist;
DELETE FROM restock_schedule;
DELETE FROM students;
DELETE FROM customers;
DELETE FROM settings WHERE setting_key LIKE 'order_slip_seq_%';   -- slip numbers start again at 0001
DELETE FROM audit_logs WHERE entity_type IN ('orders','rentals','rate_limit');
```
- [ ] Review the catalog in **Inventory > Items**: sample prices, sizes and names are placeholders. [PLACEHOLDER]
- [ ] Count the real stock and enter it for every size with **Adjust stock > Correct a count** (each count is logged).
      The sample opening stock and the stock changes caused by the deleted sample orders are not real numbers.
- [ ] Check the academic period (current school year/semester) and the toga fees per degree. [PLACEHOLDER]
- [ ] **Graduation dates:** each department/course graduates on its own day. Enter them under Toga Rentals > Graduation dates by course (manager or admin) as soon as the shop knows them. Until then togas have no due date and no late fine is counted.
- [ ] Deposit amount for graduate school togas is still blank in the interview sheet. [PLACEHOLDER] Set it before graduate school togas are offered.
- [ ] Lost-toga price: not answered by the shop; the manager decides it on the return screen. [PLACEHOLDER]

## 4. Scheduled jobs
- [ ] Turn on the MySQL event scheduler: phpMyAdmin > SQL: `SET GLOBAL event_scheduler = ON;`
- [ ] Keep it on after a restart: in `C:\xampp\mysql\bin\my.ini`, under `[mysqld]`, add `event_scheduler=ON`, then restart MySQL in the XAMPP Control Panel.
- [ ] Check: `SHOW VARIABLES LIKE 'event_scheduler';` shows ON, and `SHOW EVENTS;` lists the 4 jobs.
      (Alternative if the scheduler cannot stay on: the PHP script in `cron/` run from Windows Task Scheduler.)
- [ ] XAMPP: set Apache and MySQL to start automatically with Windows (XAMPP Control Panel > Config > Autostart), or install them as services.

## 5. Daily backup (Windows Task Scheduler)
- [ ] Create a MySQL user for backups (phpMyAdmin > User accounts) with SELECT, LOCK TABLES, SHOW VIEW, EVENT, TRIGGER on `wmsu_garment_shop`.
- [ ] Copy `tools\backup.cnf.example` to `tools\backup.cnf` and enter that user and password.
- [ ] Open `tools\backup_db.bat`, set `BACKUP_DIR` to a drive that is not the main disk. [PLACEHOLDER] and `KEEP_DAYS` (default 30).
- [ ] Double-click it once; confirm a `.sql` file appears and is not empty.
- [ ] Task Scheduler > Create Basic Task > Daily, 5:30 PM (after closing) > Start a program > `C:\xampp\htdocs\garments\tools\backup_db.bat`.
      Tick "Run whether user is logged on or not" and "Run with highest privileges".
- [ ] **Restore test** on a spare database (phpMyAdmin > Import) so you know the backup works.
- [ ] Block web access to `tools\` and `docs\` (see "Folders that must not be public" below).

## 6. Last checks before opening
- [ ] Place one real test order online, approve it, issue the slip, record a test payment, claim it, then remove it (or cancel it as manager).
- [ ] Print an Order Slip and a Toga Rental Form and check them on paper.
- [ ] Graduation dates: set a test date for one course and check that a test toga of that course shows the due date (graduation + 1 day); then remove the test date.
- [ ] Toga rental: return a test toga on the Toga Rentals screen; confirm stock goes up by 1 (good) or stays (damaged).
- [ ] View-only switch works: `admin/online_mode.php` unchecked shows the "please visit the shop" notice on reserve/toga/waitlist pages.
- [ ] Decide whether `require_manager_signoff` should be 1 (the manager must sign before an order is claimed).
- [ ] Phone check: open the public site and the staff panel on a phone.

## Folders that must not be public
Add a `.htaccess` file containing `Require all denied` inside `tools/`, `docs/`, `database/`, `tests/` and `config/`,
or remove those folders from the live copy. `uploads/` must not run scripts (it already has an `index.php` guard).
