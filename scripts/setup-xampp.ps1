param(
    [string]$XamppPath = "C:\xampp",
    [int]$ApachePort = 8089,
    [int]$MysqlPort = 3310,
    [string]$HostName = "transspeed.local"
)

$ErrorActionPreference = "Stop"

function Assert-Admin {
    $identity = [Security.Principal.WindowsIdentity]::GetCurrent()
    $principal = New-Object Security.Principal.WindowsPrincipal($identity)
    if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
        throw "Hay mo PowerShell bang quyen Administrator roi chay lai script."
    }
}

function Backup-File([string]$Path) {
    if (-not (Test-Path $Path)) {
        throw "Khong tim thay file: $Path"
    }

    $backup = "$Path.bak"
    if (-not (Test-Path $backup)) {
        Copy-Item $Path $backup
    }
}

function Replace-Or-Append([string]$Path, [string]$Pattern, [string]$Replacement) {
    $content = Get-Content $Path -Raw
    if ($content -match $Pattern) {
        $content = $content -replace $Pattern, $Replacement
    } else {
        $content = $content.TrimEnd() + "`r`n$Replacement`r`n"
    }
    Set-Content -Path $Path -Value $content -Encoding ASCII
}

Assert-Admin

$projectPath = Split-Path -Parent $PSScriptRoot
$documentRoot = $projectPath
$phpMyAdminPath = Join-Path $XamppPath "phpMyAdmin"

$httpdConf = Join-Path $XamppPath "apache\conf\httpd.conf"
$vhostsConf = Join-Path $XamppPath "apache\conf\extra\httpd-vhosts.conf"
$mysqlIni = Join-Path $XamppPath "mysql\bin\my.ini"
$phpmyadminConfig = Join-Path $XamppPath "phpMyAdmin\config.inc.php"
$xamppControlIni = Join-Path $XamppPath "xampp-control.ini"
$hostsFile = "$env:SystemRoot\System32\drivers\etc\hosts"

Backup-File $httpdConf
Backup-File $vhostsConf
Backup-File $mysqlIni
Backup-File $phpmyadminConfig
if (Test-Path $xamppControlIni) {
    Backup-File $xamppControlIni
}
Backup-File $hostsFile

Replace-Or-Append $httpdConf "(?m)^\s*Listen\s+\d+\s*$" "Listen $ApachePort"
Replace-Or-Append $httpdConf "(?m)^\s*#?\s*ServerName\s+localhost:\d+\s*$" "ServerName localhost:$ApachePort"
Replace-Or-Append $httpdConf "(?m)^\s*#\s*Include\s+conf/extra/httpd-vhosts\.conf\s*$" "Include conf/extra/httpd-vhosts.conf"

$vhostBlock = @"

# BEGIN ltw-bt3
<VirtualHost *:$ApachePort>
    DocumentRoot "$($documentRoot -replace "\\", "/")"
    ServerName $HostName
    ServerAlias localhost 127.0.0.1

    Alias /phpmyadmin "$($phpMyAdminPath -replace "\\", "/")"

    <Directory "$($documentRoot -replace "\\", "/")">
        AllowOverride All
        Require all granted
    </Directory>

    <Directory "$($phpMyAdminPath -replace "\\", "/")">
        AllowOverride AuthConfig
        Require all granted
    </Directory>
</VirtualHost>
# END ltw-bt3
"@

$vhostContent = Get-Content $vhostsConf -Raw
$vhostContent = $vhostContent -replace "(?s)\r?\n?# BEGIN ltw-bt3.*?# END ltw-bt3\r?\n?", ""
$vhostContent = $vhostContent.TrimEnd() + $vhostBlock + "`r`n"
Set-Content -Path $vhostsConf -Value $vhostContent -Encoding ASCII

$mysqlContent = Get-Content $mysqlIni -Raw
$mysqlContent = $mysqlContent -replace "(?m)^port\s*=\s*\d+\s*$", "port=$MysqlPort"
Set-Content -Path $mysqlIni -Value $mysqlContent -Encoding ASCII

$pmaContent = Get-Content $phpmyadminConfig -Raw
$pmaContent = $pmaContent -replace '\$cfg\[''Servers''\]\[\$i\]\[''auth_type''\]\s*=\s*''.*?'';', '$cfg[''Servers''][$i][''auth_type''] = ''config'';'
$pmaContent = $pmaContent -replace '\$cfg\[''Servers''\]\[\$i\]\[''host''\]\s*=\s*''.*?'';', '$cfg[''Servers''][$i][''host''] = ''127.0.0.1'';'
$pmaContent = $pmaContent -replace '(?m)^\s*\$cfg\[''Servers''\]\[\$i\]\[''user''\]\s*=.*?;\s*$', '$cfg[''Servers''][$i][''user''] = ''root'';'
$pmaContent = $pmaContent -replace '(?m)^\s*\$cfg\[''Servers''\]\[\$i\]\[''password''\]\s*=.*?;\s*$', '$cfg[''Servers''][$i][''password''] = '''';'
$pmaContent = $pmaContent -replace '(?m)^\s*\$cfg\[''Servers''\]\[\$i\]\[''controluser''\]\s*=.*?;\s*$', ''
$pmaContent = $pmaContent -replace '(?m)^\s*\$cfg\[''Servers''\]\[\$i\]\[''controlpass''\]\s*=.*?;\s*$', ''

if ($pmaContent -notmatch '\$cfg\[''Servers''\]\[\$i\]\[''user''\]') {
    $pmaContent = $pmaContent -replace '(\$cfg\[''Servers''\]\[\$i\]\[''auth_type''\]\s*=.*?;)', ('$1' + "`r`n" + '$cfg[''Servers''][$i][''user''] = ''root'';')
}

if ($pmaContent -notmatch '\$cfg\[''Servers''\]\[\$i\]\[''password''\]') {
    $pmaContent = $pmaContent -replace '(\$cfg\[''Servers''\]\[\$i\]\[''user''\]\s*=.*?;)', ('$1' + "`r`n" + '$cfg[''Servers''][$i][''password''] = '''';')
}

if ($pmaContent -notmatch '\$cfg\[''blowfish_secret''\]\s*=\s*''.+?'';') {
    $pmaContent = $pmaContent -replace '(\<\?php\s*)', ('$1' + "`r`n" + '$cfg[''blowfish_secret''] = ''ltw-bt3-local-xampp-secret-32'';' + "`r`n")
} elseif ($pmaContent -match '\$cfg\[''blowfish_secret''\]\s*=\s*'''';') {
    $pmaContent = $pmaContent -replace '\$cfg\[''blowfish_secret''\]\s*=\s*'''';', '$cfg[''blowfish_secret''] = ''ltw-bt3-local-xampp-secret-32'';'
}

$portPattern = '\$cfg\[''Servers''\]\[\$i\]\[''port''\]'
$portAssignPattern = '\$cfg\[''Servers''\]\[\$i\]\[''port''\]\s*=\s*''?\d+''?;'
$hostAssignPattern = '(\$cfg\[''Servers''\]\[\$i\]\[''host''\]\s*=\s*.*?;)'
$portLine = "`$cfg['Servers'][`$i]['port'] = '$MysqlPort';"
if ($pmaContent -match $portPattern) {
    $pmaContent = $pmaContent -replace $portAssignPattern, $portLine
} else {
    $pmaContent = $pmaContent -replace $hostAssignPattern, ('$1' + "`r`n" + $portLine)
}
Set-Content -Path $phpmyadminConfig -Value $pmaContent -Encoding ASCII

if (Test-Path $xamppControlIni) {
    $controlContent = Get-Content $xamppControlIni -Raw
    $controlContent = $controlContent -replace "(?m)^Apache\s*=\s*\d+\s*$", "Apache=$ApachePort"
    $controlContent = $controlContent -replace "(?m)^MySQL\s*=\s*\d+\s*$", "MySQL=$MysqlPort"
    Set-Content -Path $xamppControlIni -Value $controlContent -Encoding ASCII
}

$hostsContent = Get-Content $hostsFile -Raw
if ($hostsContent -notmatch "(?m)^\s*127\.0\.0\.1\s+$([regex]::Escape($HostName))\s*$") {
    Add-Content -Path $hostsFile -Value "127.0.0.1 $HostName"
}

$envExample = Join-Path $projectPath ".env.example"
$envFile = Join-Path $projectPath ".env"
if (Test-Path $envExample) {
    Copy-Item $envExample $envFile -Force
}

Write-Host ""
Write-Host "Da cau hinh XAMPP cho du an."
Write-Host "Apache:    http://$HostName`:$ApachePort"
Write-Host "phpMyAdmin: http://localhost:$ApachePort/phpmyadmin"
Write-Host "MySQL port: $MysqlPort"
Write-Host ""
Write-Host "Buoc tiep theo:"
Write-Host "1. Mo XAMPP Control Panel."
Write-Host "2. Stop roi Start lai Apache va MySQL."
Write-Host "3. Mo phpMyAdmin, tao database busticket va import database.sql."
