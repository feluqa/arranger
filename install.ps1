param()

$ErrorActionPreference = 'Stop'
$version = if ($env:ARRANGER_VERSION) { $env:ARRANGER_VERSION } else { 'main' }
if ($version -notmatch '^[A-Za-z0-9._-]+$') {
    throw 'ARRANGER_VERSION may contain only letters, digits, dots, underscores, and hyphens.'
}

if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    throw 'PHP CLI is required to install Arranger.'
}

$destination = Join-Path (Get-Location).Path 'arranger'
$metadata = Join-Path (Get-Location).Path 'arranger.version.json'
$temporary = "$destination.tmp-$PID"
$metadataTemporary = "$metadata.tmp-$PID"
$schemaTemporary = Join-Path (Get-Location).Path ".arranger.schemas.tmp-$PID"
$sourceRef = if ($version -eq 'main') { 'refs/heads/main' } else { "refs/tags/$version" }
$sourceUrl = "https://raw.githubusercontent.com/feluqa/arranger/$sourceRef/arranger"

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

    if ($env:ARRANGER_VENDOR_DIR) {
        $vendorDirectory = $env:ARRANGER_VENDOR_DIR
    } else {
        $vendorDirectory = & php -r '$m = is_file("composer.json") ? json_decode(file_get_contents("composer.json"), true) : []; echo is_string($m["config"]["vendor-dir"] ?? null) ? $m["config"]["vendor-dir"] : "vendor";'
        if ($LASTEXITCODE -ne 0) { throw 'Could not read the Composer vendor directory.' }
    }
    if (-not $vendorDirectory -or $vendorDirectory -in @('.', '/', '\')) {
        throw 'Refusing to install schemas into an invalid vendor directory.'
    }
    $schemaDestination = Join-Path $vendorDirectory '.arranger/schemas'
    New-Item -ItemType Directory -Force -Path $schemaTemporary | Out-Null
    foreach ($schema in @('composer-lock-schema', 'composer-repository-schema', 'composer-schema')) {
        $schemaUrl = "https://raw.githubusercontent.com/feluqa/arranger/$sourceRef/schemas/$schema.json"
        $schemaPath = Join-Path $schemaTemporary "$schema.json"
        Invoke-WebRequest -Uri $schemaUrl -OutFile $schemaPath -UseBasicParsing
        & php -r '$d = json_decode(file_get_contents($argv[1])); exit(is_object($d) ? 0 : 1);' $schemaPath
        if ($LASTEXITCODE -ne 0) { throw "Invalid Composer schema: $schema" }
    }

    $sourceHash = (Get-FileHash -Path $temporary -Algorithm SHA256).Hash.ToLowerInvariant()
    $metadataJson = @{ version = $version; source_sha256 = $sourceHash } | ConvertTo-Json -Compress
    $utf8WithoutBom = [System.Text.UTF8Encoding]::new($false)
    [System.IO.File]::WriteAllText($metadataTemporary, $metadataJson + [Environment]::NewLine, $utf8WithoutBom)

    Move-Item -Force $temporary $destination
    Move-Item -Force $metadataTemporary $metadata
    New-Item -ItemType Directory -Force -Path $schemaDestination | Out-Null
    foreach ($schema in @('composer-lock-schema', 'composer-repository-schema', 'composer-schema')) {
        Move-Item -Force (Join-Path $schemaTemporary "$schema.json") (Join-Path $schemaDestination "$schema.json")
    }
Write-Host "Arranger $version installed with Composer schemas in $schemaDestination. Try: php arranger require vendor/package"
}
finally {
    if (Test-Path $temporary) { Remove-Item -Force $temporary }
    if (Test-Path $metadataTemporary) { Remove-Item -Force $metadataTemporary }
    if (Test-Path $schemaTemporary) { Remove-Item -Recurse -Force $schemaTemporary }
}
