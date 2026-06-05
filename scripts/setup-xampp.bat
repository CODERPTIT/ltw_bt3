@echo off
setlocal

net session >nul 2>&1
if %errorlevel% neq 0 (
    echo Dang yeu cau quyen Administrator...
    powershell -NoProfile -ExecutionPolicy Bypass -Command "Start-Process -FilePath '%~f0' -Verb RunAs"
    exit /b
)

cd /d "%~dp0.."
powershell -NoProfile -ExecutionPolicy Bypass -File ".\scripts\setup-xampp.ps1"

echo.
echo Neu script bao thanh cong:
echo 1. Mo XAMPP Control Panel.
echo 2. Stop roi Start lai Apache va MySQL.
echo 3. Chay tiep file scripts\import-db-xampp.bat.
echo.
pause
