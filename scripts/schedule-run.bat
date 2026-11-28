@echo off
REM Chay Laravel scheduler moi phut (Windows Scheduled Task "POS Scheduler").
REM Sua duong dan PHP neu doi phien ban.
cd /d "D:\www\pos.sieuthitrasua.vn"

REM Xoay vong log don gian: xoa khi vuot 5 MB
for %%A in ("storage\logs\schedule.log") do if %%~zA GTR 5242880 del "storage\logs\schedule.log"

"D:\Software\PHP\php-8.4.28-nts-Win32-vs17-x64\php.exe" artisan schedule:run >> "storage\logs\schedule.log" 2>&1
