<#
.SYNOPSIS
  SafeSphere Recovery & Verification Script for Windows (Staging / Production Restore)
#>
param(
    [Parameter(Mandatory = $true)][string]$BackupDir,
    [string]$TargetDbName = "safesphere_staging",
    [string]$TargetStorageParent = "$PSScriptRoot\..\..\scratch\staging_storage_restore",
    [string]$DbHost = "127.0.0.1",
    [int]$DbPort = 3306,
    [string]$DbUser = "root",
    [string]$DbPass = ""
)

$ErrorActionPreference = "Stop"

$mysql = if (Get-Command mysql -ErrorAction SilentlyContinue) { "mysql" } `
    elseif (Test-Path "C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe") { "C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe" } `
    else { "C:\xampp\mysql\bin\mysql.exe" }
if (-not (Test-Path $mysql) -and -not (Get-Command mysql -ErrorAction SilentlyContinue)) {
    throw "mysql client not found."
}

# 1. Verify SHA-256 manifest
$sumsPath = Join-Path $BackupDir "SHA256SUMS"
if (-not (Test-Path $sumsPath)) { throw "SHA256SUMS not found in $BackupDir" }
foreach ($line in Get-Content $sumsPath) {
    if ([string]::IsNullOrWhiteSpace($line)) { continue }
    $parts = $line -split "\s+", 2
    $expectedHash = $parts[0].Trim().ToLower()
    $fileName = $parts[1].Trim()
    $actualHash = (Get-FileHash -Path (Join-Path $BackupDir $fileName) -Algorithm SHA256).Hash.ToLower()
    if ($actualHash -ne $expectedHash) {
        throw "Checksum mismatch for $fileName"
    }
}

# 2. Restore SQL into target database
$authArgs = @("-h", $DbHost, "-P", "$DbPort", "-u", $DbUser)
if ($DbPass -ne "") { $authArgs += "-p$DbPass" }

& $mysql @authArgs -e "CREATE DATABASE IF NOT EXISTS ``$TargetDbName`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
if ($LASTEXITCODE -ne 0) { throw "Failed to create target database $TargetDbName" }
$sqlFile = (Get-ChildItem -Path $BackupDir -Filter "db_*.sql" | Select-Object -First 1).FullName
if (-not $sqlFile) { throw "No db_*.sql dump found in $BackupDir" }

Get-Content -Path $sqlFile -Raw | & $mysql @authArgs $TargetDbName
if ($LASTEXITCODE -ne 0) { throw "mysql restore failed with exit code $LASTEXITCODE" }

# 3. Restore private_storage
$storageZip = Join-Path $BackupDir "private_storage.zip"
New-Item -ItemType Directory -Force -Path $TargetStorageParent | Out-Null
Expand-Archive -Path $storageZip -DestinationPath $TargetStorageParent -Force

Write-Output "RESTORE_OK:$TargetDbName"
