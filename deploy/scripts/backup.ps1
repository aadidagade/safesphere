<#
.SYNOPSIS
  SafeSphere Backup Script for Windows (MySQL dump + private_storage zip + SHA-256 manifest)
#>
param(
    [string]$BackupRoot = "$PSScriptRoot\..\..\storage\backups",
    [string]$DbHost = "127.0.0.1",
    [int]$DbPort = 3306,
    [string]$DbName = "safesphere",
    [string]$DbUser = "root",
    [string]$DbPass = "",
    [string]$PrivateStorageDir = "$PSScriptRoot\..\..\private_storage"
)

$ErrorActionPreference = "Stop"

$mysqldump = if (Get-Command mysqldump -ErrorAction SilentlyContinue) { "mysqldump" } `
    elseif (Test-Path "C:\Program Files\MySQL\MySQL Server 8.0\bin\mysqldump.exe") { "C:\Program Files\MySQL\MySQL Server 8.0\bin\mysqldump.exe" } `
    else { "C:\xampp\mysql\bin\mysqldump.exe" }
if (-not (Test-Path $mysqldump) -and -not (Get-Command mysqldump -ErrorAction SilentlyContinue)) {
    throw "mysqldump not found."
}

$stamp = (Get-Date).ToUniversalTime().ToString("yyyyMMdd_HHmmssZ")
$targetDir = Join-Path $BackupRoot $stamp
New-Item -ItemType Directory -Force -Path $targetDir | Out-Null

$sqlFile = Join-Path $targetDir "db_${DbName}.sql"
$dumpArgs = @("-h", $DbHost, "-P", "$DbPort", "-u", $DbUser, "--single-transaction", "--routines", "--triggers", "--result-file=$sqlFile", $DbName)
if ($DbPass -ne "") { $dumpArgs += "-p$DbPass" }

& $mysqldump @dumpArgs
if ($LASTEXITCODE -ne 0) { throw "mysqldump failed with exit code $LASTEXITCODE" }

$storageZip = Join-Path $targetDir "private_storage.zip"
if (Test-Path $PrivateStorageDir) {
    Compress-Archive -Path $PrivateStorageDir -DestinationPath $storageZip -Force
} else {
    New-Item -ItemType Directory -Force -Path $PrivateStorageDir | Out-Null
    Compress-Archive -Path $PrivateStorageDir -DestinationPath $storageZip -Force
}

$manifest = @()
foreach ($f in @($sqlFile, $storageZip)) {
    $hash = (Get-FileHash -Path $f -Algorithm SHA256).Hash.ToLower()
    $manifest += "$hash  $(Split-Path $f -Leaf)"
}
$manifest | Out-File -FilePath (Join-Path $targetDir "SHA256SUMS") -Encoding ascii

Write-Output $targetDir
