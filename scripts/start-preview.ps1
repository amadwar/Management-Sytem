$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$logRoot = Join-Path $projectRoot 'tmp/preview-logs'
New-Item -ItemType Directory -Force -Path $logRoot | Out-Null
if (!(Test-Path (Join-Path $projectRoot 'backend/.env.preview'))) { throw 'Preview environment is missing. See docs/PHASE3_VALIDATION_REPORT.md.' }
function Start-PreviewProcess($name, $port, $executable, $arguments, $directory) {
    if (Get-NetTCPConnection -State Listen -LocalAddress '127.0.0.1' -LocalPort $port -ErrorAction SilentlyContinue) {
        Write-Output "$name already has a listener on port $port."
        return
    }
    $process = Start-Process -FilePath $executable -ArgumentList $arguments -WorkingDirectory $directory -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $logRoot "$name.out.log") -RedirectStandardError (Join-Path $logRoot "$name.err.log")
    $process.Id | Set-Content (Join-Path $logRoot "$name.pid")
    Write-Output "$name started (PID $($process.Id))."
}
Start-PreviewProcess 'postgres' 55432 (Get-Command node).Source 'tmp/postgres/start.mjs' $projectRoot
Start-PreviewProcess 'backend' 8000 (Get-Command php).Source 'artisan serve --env=preview --no-reload --host=127.0.0.1 --port=8000' (Join-Path $projectRoot 'backend')
Start-PreviewProcess 'frontend' 4200 (Get-Command node).Source 'node_modules/@angular/cli/bin/ng.js serve --host 127.0.0.1' (Join-Path $projectRoot 'frontend')
Write-Output 'Preview: http://127.0.0.1:4200 . Logs: tmp/preview-logs'
