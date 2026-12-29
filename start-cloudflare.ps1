# SPORTIF — Cloudflare Quick Tunnel Launcher (Windows PowerShell)
param(
    [int]$Port = 8000,
    [string]$CloudflaredPath = "",
    [switch]$KeepAlive
)

$ErrorActionPreference = "Stop"
$ProjectRoot = $PSScriptRoot
Set-Location $ProjectRoot

$LogDir = Join-Path $ProjectRoot "storage\logs"
if (-not (Test-Path $LogDir)) {
    New-Item -ItemType Directory -Path $LogDir -Force | Out-Null
}

function Test-LocalPort {
    param([int]$TargetPort)
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $iar = $client.BeginConnect("127.0.0.1", $TargetPort, $null, $null)
        $ok = $iar.AsyncWaitHandle.WaitOne(300, $false)
        if ($ok -and $client.Connected) {
            $client.EndConnect($iar)
            return $true
        }
        return $false
    } catch {
        return $false
    } finally {
        $client.Dispose()
    }
}

function Resolve-Cloudflared {
    param([string]$PreferredPath)
    if ($PreferredPath -and (Test-Path $PreferredPath)) { return $PreferredPath }
    $cmd = Get-Command cloudflared -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    $candidates = @(
        (Join-Path $env:USERPROFILE "Downloads\cloudflared-windows-amd64.exe"),
        "C:\cloudflared\cloudflared.exe",
        "C:\Program Files\cloudflared\cloudflared.exe"
    )
    foreach ($candidate in $candidates) {
        if (Test-Path $candidate) { return $candidate }
    }
    throw "cloudflared executable tidak ditemukan. Letakkan di PATH atau Downloads\cloudflared-windows-amd64.exe."
}

$cfExe = Resolve-Cloudflared -PreferredPath $CloudflaredPath
$pidFile = Join-Path $LogDir "cloudflare-pids.json"
$pids = @{}

# 1. Start XAMPP MySQL if port 3306 is not listening
if (-not (Test-LocalPort -TargetPort 3306)) {
    $mysqld = "C:\xampp\mysql\bin\mysqld.exe"
    $myIni = "C:\xampp\mysql\bin\my.ini"
    if (-not (Test-Path $mysqld)) {
        throw "MySQL tidak berjalan di port 3306 dan $mysqld tidak ditemukan."
    }
    Write-Host "[1/3] Menyalakan MySQL XAMPP..." -ForegroundColor Cyan
    $mysqlProc = Start-Process -FilePath $mysqld -ArgumentList "--defaults-file=`"$myIni`"" -WindowStyle Hidden -PassThru
    $pids["mysql"] = $mysqlProc.Id

    $ready = $false
    for ($i = 0; $i -lt 30; $i++) {
        if (Test-LocalPort -TargetPort 3306) { $ready = $true; break }
        Start-Sleep -Milliseconds 500
    }
    if (-not $ready) {
        throw "MySQL gagal siap pada port 3306 dalam 15 detik."
    }
    Write-Host "      MySQL aktif di 127.0.0.1:3306" -ForegroundColor Green
} else {
    Write-Host "[1/3] MySQL sudah berjalan di 127.0.0.1:3306" -ForegroundColor Green
}

# 2. Clear config cache and start Laravel server if port is free
Write-Host "[2/3] Membersihkan config cache Laravel..." -ForegroundColor Cyan
& php artisan config:clear | Out-Null

if (-not (Test-LocalPort -TargetPort $Port)) {
    Write-Host "      Menyalakan Laravel server di http://127.0.0.1:$Port..." -ForegroundColor Cyan
    $serveOut = Join-Path $LogDir "laravel-serve.out.log"
    $serveErr = Join-Path $LogDir "laravel-serve.err.log"
    $phpProc = Start-Process -FilePath "php" -ArgumentList "artisan", "serve", "--host=127.0.0.1", "--port=$Port" -WorkingDirectory $ProjectRoot -RedirectStandardOutput $serveOut -RedirectStandardError $serveErr -WindowStyle Hidden -PassThru
    $pids["laravel"] = $phpProc.Id

    $ready = $false
    for ($i = 0; $i -lt 20; $i++) {
        if (Test-LocalPort -TargetPort $Port) { $ready = $true; break }
        Start-Sleep -Milliseconds 500
    }
    if (-not $ready) {
        throw "Laravel server gagal listen pada 127.0.0.1:$Port."
    }
    Write-Host "      Laravel aktif di http://127.0.0.1:$Port" -ForegroundColor Green
} else {
    Write-Host "      Laravel server sudah berjalan di port $Port" -ForegroundColor Green
}

# 3. Stop old tracked cloudflared process (if any) and launch Quick Tunnel
if (Test-Path $pidFile) {
    try {
        $oldPids = Get-Content $pidFile -Raw | ConvertFrom-Json
        if ($oldPids.cloudflared) {
            Stop-Process -Id $oldPids.cloudflared -Force -ErrorAction SilentlyContinue
        }
    } catch {}
}

$cfOut = Join-Path $LogDir "cloudflared.out.log"
$cfErr = Join-Path $LogDir "cloudflared.log"
Remove-Item $cfOut, $cfErr -Force -ErrorAction SilentlyContinue

Write-Host "[3/3] Membuka Cloudflare Quick Tunnel ke http://127.0.0.1:$Port..." -ForegroundColor Cyan
$cfProc = Start-Process -FilePath $cfExe -ArgumentList "tunnel", "--url", "http://127.0.0.1:$Port", "--no-autoupdate" -WorkingDirectory $ProjectRoot -RedirectStandardOutput $cfOut -RedirectStandardError $cfErr -WindowStyle Hidden -PassThru
$pids["cloudflared"] = $cfProc.Id

$pids | ConvertTo-Json | Set-Content -Path $pidFile -Encoding UTF8

$tunnelUrl = $null
for ($i = 0; $i -lt 50; $i++) {
    if (Test-Path $cfErr) {
        $logText = Get-Content $cfErr -Raw -ErrorAction SilentlyContinue
        if ($logText -match '(https://[a-z0-9-]+\.trycloudflare\.com)') {
            $tunnelUrl = $matches[1]
            break
        }
    }
    Start-Sleep -Milliseconds 500
}

if (-not $tunnelUrl) {
    Write-Host "Peringatan: URL tunnel belum muncul dalam 25 detik. Cek log: $cfErr" -ForegroundColor Yellow
    exit 1
}

Write-Host ""
Write-Host "==========================================================" -ForegroundColor Green
Write-Host " SPORTIF ONLINE VIA CLOUDFLARE TUNNEL" -ForegroundColor Green
Write-Host " URL Publik : $tunnelUrl" -ForegroundColor Yellow
Write-Host " URL Admin  : $tunnelUrl/admin/login" -ForegroundColor Yellow
Write-Host " Log Tunnel : $cfErr" -ForegroundColor Gray
Write-Host " Hentikan   : .\stop-cloudflare.ps1" -ForegroundColor Gray
Write-Host "==========================================================" -ForegroundColor Green

if ($KeepAlive) {
    Write-Host "Menjaga tunnel tetap aktif (mode daemon)..." -ForegroundColor Cyan
    Wait-Process -Id $cfProc.Id
}
