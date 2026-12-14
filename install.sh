#!/bin/sh
set -eu

# Install the tagged single-file Arranger CLI into the current project.
# Override ARRANGER_VERSION to install another tag or the main branch.

version=${ARRANGER_VERSION:-0.1.0}
case "$version" in
    ''|*[!A-Za-z0-9._-]*)
        printf '%s\n' 'Error: ARRANGER_VERSION may contain only letters, digits, dots, underscores, and hyphens.' >&2
        exit 2
        ;;
esac

if ! command -v php >/dev/null 2>&1; then
    printf '%s\n' 'Error: PHP CLI is required to install Arranger.' >&2
    exit 1
fi

destination=./arranger.php
temporary=./.arranger.php.tmp.$$
metadata=./arranger.version.json
metadata_temporary=./.arranger.version.json.tmp.$$
url="https://raw.githubusercontent.com/feluqa/arranger/$version/arranger.php"
cleanup() {
    rm -f "$temporary" "$metadata_temporary"
}
trap cleanup 0
trap 'exit 1' HUP INT TERM

printf 'Downloading Feluqa Arranger %s into %s...\n' "$version" "$PWD"
if command -v curl >/dev/null 2>&1; then
    curl -fsSL --connect-timeout 10 --max-time 60 "$url" -o "$temporary"
elif command -v wget >/dev/null 2>&1; then
    wget -q --timeout=60 --tries=2 -O "$temporary" "$url"
else
    printf '%s\n' 'Error: install curl or wget to download Arranger.' >&2
    exit 1
fi

if ! grep -Fq 'const BASE_PATH = __DIR__;' "$temporary" || ! grep -Fq 'declare(strict_types=1);' "$temporary"; then
    printf '%s\n' 'Error: the downloaded file does not look like an Arranger PHP source.' >&2
    exit 1
fi

if ! php -l "$temporary"; then
    printf '%s\n' 'Error: downloaded Arranger source failed PHP syntax validation.' >&2
    exit 1
fi

source_hash=$(php -r 'echo hash_file("sha256", $argv[1]);' "$temporary")
printf '{"version":"%s","source_sha256":"%s"}\n' "$version" "$source_hash" > "$metadata_temporary"
mv -f "$temporary" "$destination"
mv -f "$metadata_temporary" "$metadata"
chmod +x "$destination" 2>/dev/null || true

printf 'Arranger %s installed. Try: php arranger.php require vendor/package\n' "$version"
