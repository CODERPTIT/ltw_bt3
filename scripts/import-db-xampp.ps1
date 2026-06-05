param(
    [string]$XamppPath = "C:\xampp",
    [int]$MysqlPort = 3310,
    [string]$DatabaseName = "busticket",
    [string]$MysqlUser = "root",
    [string]$MysqlPassword = ""
)

$ErrorActionPreference = "Stop"

$projectPath = Split-Path -Parent $PSScriptRoot
$mysqlExe = Join-Path $XamppPath "mysql\bin\mysql.exe"
$sqlFile = Join-Path $projectPath "database.sql"

if (-not (Test-Path $mysqlExe)) {
    throw "Khong tim thay mysql.exe tai $mysqlExe"
}

if (-not (Test-Path $sqlFile)) {
    throw "Khong tim thay database.sql tai $sqlFile"
}

$passwordArg = ""
if ($MysqlPassword -ne "") {
    $passwordArg = "-p$MysqlPassword"
}

Write-Host "Dang tao database $DatabaseName va import database.sql..."

if ($passwordArg -eq "") {
    & $mysqlExe -h 127.0.0.1 -P $MysqlPort -u $MysqlUser -e "CREATE DATABASE IF NOT EXISTS $DatabaseName CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    Get-Content $sqlFile -Raw | & $mysqlExe -h 127.0.0.1 -P $MysqlPort -u $MysqlUser $DatabaseName
} else {
    & $mysqlExe -h 127.0.0.1 -P $MysqlPort -u $MysqlUser $passwordArg -e "CREATE DATABASE IF NOT EXISTS $DatabaseName CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    Get-Content $sqlFile -Raw | & $mysqlExe -h 127.0.0.1 -P $MysqlPort -u $MysqlUser $passwordArg $DatabaseName
}

Write-Host "Da import database xong."
