# SPORTIF — Stop Cloudflare Quick Tunnel & Local Server
param(
    [switch]$StopMysql
)

$ProjectRoot = $PSScriptRoot
$pidFile = Join-Path $ProjectRoot "storage\logs\cloudflare-pids.json"

if (-not (Test-Path $pidFile)) {
    Write-Host "Tidak ada file PID aktif ($pidFile)." -ForegroundColor Yellow
    exit 0
}

$pids = Get-Content $pidFile -Raw | ConvertFrom-Json

foreach ($name in @("cloudflared", "laravel")) {
    $procId = $pids.$name
    if ($procId) {
        $proc = Get-Process -Id $procId -ErrorAction SilentlyContinue
        if ($proc) {
            Stop-Process -Id $procId -Force -ErrorAction SilentlyContinue
            Write-Host "Dihentikan: $name (PID $procId)" -ForegroundColor Green
        }
    }
}

if ($StopMysql -and $pids.mysql) {
    $proc = Get-Process -Id $pids.mysql -ErrorAction SilentlyContinue
    if ($proc) {
        Stop-Process -Id $pids.mysql -Force -ErrorAction SilentlyContinue
        Write-Host "Dihentikan: mysql (PID $($pids.mysql))" -ForegroundColor Green
    }
}

Remove-Item $pidFile -Force -ErrorAction SilentlyContinue
Write-Host "Selesai." -ForegroundColor Cyan
