@echo off
setlocal

rem ==============================================================
rem  EcoWealth - General Harvest gate audit (Windows launcher)
rem
rem  Runs the same read-only job as `php bin/harvest_gate_audit.php`:
rem
rem    harvest_gate_audit.cmd                  the difference, with counts
rem    harvest_gate_audit.cmd --summary        counts only
rem    harvest_gate_audit.cmd --json           machine-readable payload
rem    harvest_gate_audit.cmd --limit=50        first 50 per-member rows
rem
rem  It writes nothing. Run it before 26A decides, and again after 26E.
rem
rem  Start in:  C:\laragon\www\ecowealth\system
rem
rem  PHP must be on PATH, or set it for the machine/user:
rem    setx PHP_EXE "C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64\php.exe"
rem
rem  The exit code is the audit's: 0 no difference, 1 a difference,
rem  2 environment (database down, missing tables).
rem ==============================================================

set "APP_ROOT=%~dp0.."

if not defined PHP_EXE set "PHP_EXE=php"

"%PHP_EXE%" "%APP_ROOT%\bin\harvest_gate_audit.php" %*

endlocal

exit /b %ERRORLEVEL%
