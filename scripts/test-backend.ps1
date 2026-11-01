$ErrorActionPreference = "Stop"
Set-Location backend
if (!(Test-Path .env.testing)) { Copy-Item .env.testing.example .env.testing }
php vendor/bin/pest
if ($LASTEXITCODE -ne 0) { throw 'Backend tests failed.' }
