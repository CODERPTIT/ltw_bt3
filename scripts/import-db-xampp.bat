@echo off
setlocal

cd /d "%~dp0.."

set /p MYSQL_PASSWORD=Nhap mat khau root MySQL neu co, khong co thi bam Enter: 

if "%MYSQL_PASSWORD%"=="" (
    powershell -NoProfile -ExecutionPolicy Bypass -File ".\scripts\import-db-xampp.ps1"
) else (
    powershell -NoProfile -ExecutionPolicy Bypass -File ".\scripts\import-db-xampp.ps1" -MysqlPassword "%MYSQL_PASSWORD%"
)

if errorlevel 1 (
    echo.
    echo Import database bi loi. Hay kiem tra lai mat khau root MySQL.
    echo.
    pause
    exit /b 1
)

echo.
echo Neu khong co loi, database da duoc import xong.
echo Mo website: http://transspeed.local:8089
echo.
pause
