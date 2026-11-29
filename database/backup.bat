@echo off
rem SpendWise database backup. Double-click to run, or schedule it with Windows Task Scheduler (daily is a good start).
rem Creates backups\spendwise_YYYY-MM-DD_HHMM.sql next to this file and keeps the newest 14.
setlocal
set "MYSQLDUMP=C:\xampp\mysql\bin\mysqldump.exe"
set "DBNAME=spendwise"
set "DBUSER=root"
set "DBPASS="
cd /d "%~dp0"
if not exist backups mkdir backups

for /f %%a in ('powershell -NoProfile -Command "Get-Date -Format yyyy-MM-dd_HHmm"') do set "STAMP=%%a"
set "OUT=backups\%DBNAME%_%STAMP%.sql"

if "%DBPASS%"=="" (
  "%MYSQLDUMP%" -u %DBUSER% --single-transaction --routines %DBNAME% > "%OUT%"
) else (
  "%MYSQLDUMP%" -u %DBUSER% -p%DBPASS% --single-transaction --routines %DBNAME% > "%OUT%"
)
if errorlevel 1 (
  echo Backup FAILED. Check that MySQL is running and the settings at the top of this file.
  del "%OUT%" 2>nul
  pause
  exit /b 1
)
echo Backup saved: %CD%\%OUT%

rem keep only the newest 14 backups
powershell -NoProfile -Command "Get-ChildItem 'backups\%DBNAME%_*.sql' | Sort-Object LastWriteTime -Descending | Select-Object -Skip 14 | Remove-Item -Force"
pause
