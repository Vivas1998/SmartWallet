$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$compose = Join-Path $root '.env'
$web = Join-Path $root 'web/.env'
$utf8 = New-Object System.Text.UTF8Encoding($false)

function Read-Setting($file, $name) {
    $line = Get-Content -LiteralPath $file | Where-Object { $_ -match "^$name=" } | Select-Object -Last 1
    if ($line) { return ($line -split '=', 2)[1].Trim().Trim('"', "'") }
}

function Save-Setting($file, $name, $value) {
    $source = [IO.File]::ReadAllText($file)
    $pattern = "(?m)^$name=[^\r\n]*"
    if ($source -match $pattern) {
        $source = [regex]::Replace($source, $pattern, { param($m) "$name=$value" })
    } else {
        $source += [Environment]::NewLine + "$name=$value" + [Environment]::NewLine
    }
    [IO.File]::WriteAllText($file, $source, $utf8)
}

function New-LocalPassword {
    $bytes = New-Object byte[] 32
    $random = [Security.Cryptography.RandomNumberGenerator]::Create()
    try { $random.GetBytes($bytes) } finally { $random.Dispose() }
    return [BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant()
}

foreach ($file in @($compose, $web)) {
    if (!(Test-Path -LiteralPath $file)) { Copy-Item -LiteralPath "$file.example" -Destination $file }
}
$appPassword = Read-Setting $compose 'SMARTWALLET_MYSQL_PASSWORD'
$adminPassword = Read-Setting $compose 'SMARTWALLET_MYSQL_ROOT_PASSWORD'
$existing = Read-Setting $web 'DB_PASSWORD'
if (!$appPassword -and !$adminPassword -and !$existing) {
    $project = if ($env:COMPOSE_PROJECT_NAME) { $env:COMPOSE_PROJECT_NAME } else { 'smartwallet' }
    $volumes = docker volume ls --filter "label=com.docker.compose.project=$project" --filter 'label=com.docker.compose.volume=mysql_data' --format '{{.Name}}'
    if ($LASTEXITCODE -ne 0) { throw 'No se pudieron comprobar los volúmenes locales.' }
    if ($volumes) { throw 'Ya existe el volumen de SmartWallet. Recupera las claves actuales en .env antes de iniciar.' }
    $appPassword = New-LocalPassword
    $adminPassword = New-LocalPassword
    Save-Setting $compose 'SMARTWALLET_MYSQL_PASSWORD' $appPassword
    Save-Setting $compose 'SMARTWALLET_MYSQL_ROOT_PASSWORD' $adminPassword
}
if (!$appPassword -or !$adminPassword -or ($existing -and $existing -cne $appPassword)) {
    throw 'Comprueba las claves privadas en .env y DB_PASSWORD en web/.env. Consulta SEGURIDAD_LOCAL.md. El volumen se conserva.'
}
if (!$existing) { Save-Setting $web 'DB_PASSWORD' $appPassword }
