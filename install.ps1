param()

$ErrorActionPreference = 'Stop'
$version = if ($env:ARRANGER_VERSION) { $env:ARRANGER_VERSION } else { '0.1.0' }
if ($version -notmatch '^[A-Za-z0-9._-]+$') {
    throw 'ARRANGER_VERSION may contain only letters, digits, dots, underscores, and hyphens.'
}

if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    throw 'PHP CLI is required to install Arranger.'
}

$destination = Join-Path (Get-Location).Path 'arranger.php'
$metadata = Join-Path (Get-Location).Path 'arranger.version.json'
$temporary = "$destination.tmp-$PID"
$metadataTemporary = "$metadata.tmp-$PID"
$sourceUrl = "https://raw.githubusercontent.com/feluqa/arranger/$version/arranger.php"

try {
    Write-Host "Downloading Feluqa Arranger $version into $((Get-Location).Path)..."
    Invoke-WebRequest -Uri $sourceUrl -OutFile $temporary -UseBasicParsing

    $source = [System.IO.File]::ReadAllText($temporary)
    if ($source -notmatch 'const BASE_PATH = __DIR__;' -or $source -notmatch 'declare\(strict_types=1\);') {
        throw 'The downloaded file does not look like an Arranger PHP source.'
    }

    & php -l $temporary
    if ($LASTEXITCODE -ne 0) {
        throw 'Downloaded Arranger source failed PHP syntax validation.'
    }

    $sourceHash = (Get-FileHash -Path $temporary -Algorithm SHA256).Hash.ToLowerInvariant()
    $metadataJson = @{ version = $version; source_sha256 = $sourceHash } | ConvertTo-Json -Compress
    $utf8WithoutBom = [System.Text.UTF8Encoding]::new($false)
    [System.IO.File]::WriteAllText($metadataTemporary, $metadataJson + [Environment]::NewLine, $utf8WithoutBom)

    Move-Item -Force $temporary $destination
    Move-Item -Force $metadataTemporary $metadata
    Write-Host "Arranger $version installed. Try: php arranger.php require vendor/package"
}
finally {
    if (Test-Path $temporary) { Remove-Item -Force $temporary }
    if (Test-Path $metadataTemporary) { Remove-Item -Force $metadataTemporary }
}
