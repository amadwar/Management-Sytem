$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
Push-Location $projectRoot
try {
    $changes = git status --porcelain
    if ($LASTEXITCODE -ne 0 -or $changes) { throw 'Commit the reviewed release files before packaging.' }
    $revision = (git rev-parse HEAD).Trim()
    Push-Location (Join-Path $projectRoot 'frontend')
    try { npm run build; if ($LASTEXITCODE -ne 0) { throw 'Frontend build failed.' } } finally { Pop-Location }
    $releaseRoot = [IO.Path]::GetFullPath((Join-Path $projectRoot 'output/releases'))
    if (!$releaseRoot.StartsWith([IO.Path]::GetFullPath($projectRoot) + [IO.Path]::DirectorySeparatorChar, [StringComparison]::OrdinalIgnoreCase)) { throw 'Invalid release directory.' }
    New-Item -ItemType Directory -Force -Path $releaseRoot | Out-Null
    $archivePath = Join-Path $releaseRoot ('MDR-Furniture-Pilot-' + $revision.Substring(0,7) + '.zip')
    if (Test-Path -LiteralPath $archivePath) { throw 'Release already exists. It was not overwritten.' }
    Add-Type -AssemblyName System.IO.Compression
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $archive = [IO.Compression.ZipFile]::Open($archivePath, [IO.Compression.ZipArchiveMode]::Create)
    try {
        $files = git -c core.quotepath=false ls-files
        foreach ($relative in $files) {
            if ($relative -match '(^|/)(node_modules|vendor|tmp|\.git)(/|$)|^backend/(bootstrap/cache/.*\.php|storage/)|^output/releases/|\.(mdrbackup|sqlite|db|pem|key|log)$') { continue }
            if ([IO.Path]::GetFileName($relative).StartsWith('.env') -and !$relative.EndsWith('.example')) { continue }
            [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, (Join-Path $projectRoot $relative), $relative, [IO.Compression.CompressionLevel]::Optimal) | Out-Null
        }
        $buildRoot = [IO.Path]::GetFullPath((Join-Path $projectRoot 'frontend/dist/web'))
        foreach ($file in Get-ChildItem -LiteralPath $buildRoot -File -Recurse) {
            $relative = [IO.Path]::GetRelativePath($projectRoot, $file.FullName).Replace('\','/')
            [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, $file.FullName, $relative, [IO.Compression.CompressionLevel]::Optimal) | Out-Null
        }
        $entry = $archive.CreateEntry('release-manifest.json')
        $writer = [IO.StreamWriter]::new($entry.Open())
        try { $writer.Write((@{ source_commit=$revision; created_utc=[DateTime]::UtcNow.ToString('o'); kind='local-furniture-pilot'; languages=@('ar','en','de'); excludes=@('credentials','database','backups','uploaded-files','dependencies') } | ConvertTo-Json)) } finally { $writer.Dispose() }
        foreach ($directory in @('backend/storage/app/private/', 'backend/storage/app/public/', 'backend/storage/app/mpdf/', 'backend/storage/framework/cache/data/', 'backend/storage/framework/sessions/', 'backend/storage/framework/views/', 'backend/storage/logs/')) { $archive.CreateEntry($directory) | Out-Null }
    } finally { $archive.Dispose() }
    $hash = (Get-FileHash -LiteralPath $archivePath -Algorithm SHA256).Hash
    [IO.File]::WriteAllText($archivePath + '.sha256', $hash + '  ' + [IO.Path]::GetFileName($archivePath) + [Environment]::NewLine)
    Write-Output $archivePath
    Write-Output ('SHA256: ' + $hash)
} finally { Pop-Location }
