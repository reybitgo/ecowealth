@echo off
setlocal

rem ==============================================================
rem  EcoWealth - General Harvest launch (Windows launcher)
rem
rem  Runs the same job as `php bin/general_harvest_launch.php`:
rem
rem    general_harvest_launch.cmd --dry-run    print the launch, write nothing
rem    general_harvest_launch.cmd              seed -> arm -> switch on
rem
rem  Use it for a board the installer did not arm (an upgrade, a
rem  restore, a reset). A fresh install is already armed at N0 = 0 with
rem  the stream off, and an armed board refuses a second launch.
rem
rem  Start in:  C:\laragon\www\ecowealth\system
rem
rem  PHP must be on PATH, or set it for the machine/user:
rem    setx PHP_EXE "C:\laragon\bin\php\php-8.3.16-Win32-vs16-x64\php.exe"
rem
rem  The exit code is the job's: 0 success (or a clean dry run), 1 refused
rem  (already armed, stream on, seed blocked, invalid ladder, legacy
rem  queue), 2 environment (database down, missing tables).
rem
rem  It moves no money: every row it writes is `baseline` with no wallet
rem  reference.
rem ==============================================================

set "APP_ROOT=%~dp0.."

if not defined PHP_EXE set "PHP_EXE=php"

"%PHP_EXE%" "%APP_ROOT%\bin\general_harvest_launch.php" %*

endlocal

exit /b %ERRORLEVEL%
