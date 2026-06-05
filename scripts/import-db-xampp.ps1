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
$phpmyadminConfig = Join-Path $XamppPath "phpMyAdmin\config.inc.php"

if (-not (Test-Path $mysqlExe)) {
    throw "Khong tim thay mysql.exe tai $mysqlExe"
}

if (-not (Test-Path $sqlFile)) {
    throw "Khong tim thay database.sql tai $sqlFile"
}

function Invoke-MysqlChecked {
    param(
        [string[]]$Arguments,
        [string]$InputText = ""
    )

    if ($InputText -eq "") {
        & $mysqlExe @Arguments
    } else {
        $InputText | & $mysqlExe @Arguments
    }

    if ($LASTEXITCODE -ne 0) {
        throw "Lenh MySQL bi loi. Hay kiem tra MySQL da Start, dung cong 3310 va mat khau root co dung khong."
    }
}

Write-Host "Dang reset database $DatabaseName va import database.sql..."

$baseArgs = @("-h", "127.0.0.1", "-P", "$MysqlPort", "-u", $MysqlUser)
if ($MysqlPassword -ne "") {
    $baseArgs += "-p$MysqlPassword"
}

$createSql = "DROP DATABASE IF EXISTS $DatabaseName; CREATE DATABASE $DatabaseName CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
Invoke-MysqlChecked -Arguments ($baseArgs + @("-e", $createSql))

$sqlContent = Get-Content $sqlFile -Raw
Invoke-MysqlChecked -Arguments ($baseArgs + @($DatabaseName)) -InputText $sqlContent

$envFile = Join-Path $projectPath ".env"
if (Test-Path $envFile) {
    $envContent = Get-Content $envFile -Raw
    if ($envContent -match "(?m)^DB_PASS=.*$") {
        $envContent = $envContent -replace "(?m)^DB_PASS=.*$", "DB_PASS=$MysqlPassword"
    } else {
        $envContent = $envContent.TrimEnd() + "`r`nDB_PASS=$MysqlPassword`r`n"
    }
    Set-Content -Path $envFile -Value $envContent -Encoding ASCII
}

if (Test-Path $phpmyadminConfig) {
    $pmaContent = Get-Content $phpmyadminConfig -Raw
    $pmaContent = $pmaContent -replace '\$cfg\[''Servers''\]\[\$i\]\[''auth_type''\]\s*=\s*''.*?'';', '$cfg[''Servers''][$i][''auth_type''] = ''config'';'
    $pmaContent = $pmaContent -replace '\$cfg\[''Servers''\]\[\$i\]\[''user''\]\s*=\s*''.*?'';', '$cfg[''Servers''][$i][''user''] = ''root'';'
    $passwordLine = "`$cfg['Servers'][`$i]['password'] = '$MysqlPassword';"

    if ($pmaContent -match '\$cfg\[''Servers''\]\[\$i\]\[''password''\]') {
        $pmaContent = $pmaContent -replace '\$cfg\[''Servers''\]\[\$i\]\[''password''\]\s*=\s*''.*?'';', $passwordLine
    } else {
        $pmaContent = $pmaContent -replace '(\$cfg\[''Servers''\]\[\$i\]\[''user''\]\s*=.*?;)', ('$1' + "`r`n" + $passwordLine)
    }

    Set-Content -Path $phpmyadminConfig -Value $pmaContent -Encoding ASCII
}

Write-Host "Da import database xong."
