@echo off
setlocal

cd /d "%~dp0.."
powershell -ExecutionPolicy Bypass -File ".\scripts\import-db-xampp.ps1"

echo.
echo Neu khong co loi, database da duoc import xong.
echo Mo website: http://transspeed.local:8089
echo.
pause
