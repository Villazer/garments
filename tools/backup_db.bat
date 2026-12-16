@echo off
REM ---------------------------------------------------------------------
REM  Daily database backup for the WMSU Garment Shop (XAMPP, Windows Task Scheduler).
REM  Creates  <BACKUP_DIR>\wmsu_garment_shop-YYYYMMDD-HHMM.sql  and deletes backups older than KEEP_DAYS.
REM
REM  SET UP ONCE
REM   1. Copy tools\backup.cnf.example to tools\backup.cnf and put the real database user/password in it
REM      (a dedicated backup user is better than root). tools\backup.cnf must NOT be on a public web path.
REM   2. Check the three settings below. [PLACEHOLDER] values must be confirmed by the shop.
REM   3. Test: double-click this file, then look for the .sql file in BACKUP_DIR.
REM   4. Task Scheduler > Create Basic Task > Daily (after closing time, e.g. 5:30 PM) >
REM      Start a program: C:\xampp\htdocs\garments\tools\backup_db.bat
REM ---------------------------------------------------------------------
setlocal
set "MYSQLDUMP=C:\xampp\mysql\bin\mysqldump.exe"
set "DB_NAME=wmsu_garment_shop"
set "BACKUP_DIR=D:\garment_backups"
REM [PLACEHOLDER] Use a drive that is NOT the computer's main disk (external drive or another PC's shared folder).
set "KEEP_DAYS=30"
set "CNF=%~dp0backup.cnf"

if not exist "%CNF%" (echo Missing %CNF% - copy backup.cnf.example and edit it. & exit /b 1)
if not exist "%BACKUP_DIR%" mkdir "%BACKUP_DIR%"

for /f %%i in ('powershell -NoProfile -Command "Get-Date -Format yyyyMMdd-HHmm"') do set "STAMP=%%i"
set "OUT=%BACKUP_DIR%\%DB_NAME%-%STAMP%.sql"

"%MYSQLDUMP%" --defaults-extra-file="%CNF%" --single-transaction --routines --events --triggers --default-character-set=utf8mb4 --result-file="%OUT%" %DB_NAME%
if errorlevel 1 (echo Backup FAILED. & del "%OUT%" 2>nul & exit /b 1)

REM remove backups older than KEEP_DAYS
forfiles /p "%BACKUP_DIR%" /m "%DB_NAME%-*.sql" /d -%KEEP_DAYS% /c "cmd /c del @path" 2>nul
echo Backup written to %OUT%
endlocal
