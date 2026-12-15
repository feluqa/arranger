#!/bin/sh
set -eu

# Install the single-file Arranger CLI into the current project.
# Use ARRANGER_VERSION=latest for the newest stable tag or a tag to pin a release.
# ARRANGER_VERSION=main is retained as an alias for latest; it never downloads the branch.

version=${ARRANGER_VERSION:-latest}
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

destination=./arranger
temporary=./.arranger.tmp.$$
metadata=./arranger.version.json
metadata_temporary=./.arranger.version.json.tmp.$$
schema_temporary=./.arranger.schemas.tmp.$$
tags_temporary=./.arranger.tags.tmp.$$
cleanup() {
    rm -f "$temporary" "$metadata_temporary" "$tags_temporary"
    rm -rf "$schema_temporary"
}
trap cleanup 0
trap 'exit 1' HUP INT TERM

download_file() {
    download_url=$1
    download_destination=$2
    if command -v curl >/dev/null 2>&1; then
        curl -fsSL --connect-timeout 10 --max-time 60 -A 'Feluqa Arranger Installer' -- "$download_url" -o "$download_destination"
    elif command -v wget >/dev/null 2>&1; then
        wget -q --timeout=60 --tries=2 --user-agent='Feluqa Arranger Installer' -O "$download_destination" "$download_url"
    else
        printf '%s\n' 'Error: install curl or wget to download Arranger.' >&2
        return 1
    fi
}

case "$version" in
    latest|main)
        printf '%s\n' 'Resolving the latest stable Arranger tag...'
        download_file 'https://api.github.com/repos/feluqa/arranger/tags?per_page=100' "$tags_temporary"
        resolved_version=$(php -r '$tags = json_decode(file_get_contents($argv[1]), true); $names = []; if (is_array($tags)) { foreach ($tags as $tag) { $name = $tag["name"] ?? null; if (is_string($name) && preg_match("~^v?\\d+(?:\\.\\d+){1,3}$~i", $name)) $names[] = $name; } } usort($names, static fn($a, $b) => version_compare(ltrim($b, "vV"), ltrim($a, "vV"))); echo $names[0] ?? "";' "$tags_temporary")
        if [ -z "$resolved_version" ]; then
            printf '%s\n' 'Error: GitHub returned no stable Arranger release tags.' >&2
            exit 1
        fi
        version=$resolved_version
        ;;
esac

source_ref="refs/tags/$version"
url="https://raw.githubusercontent.com/feluqa/arranger/$source_ref/arranger"

printf 'Downloading Feluqa Arranger %s into %s...\n' "$version" "$PWD"
download_file "$url" "$temporary"

if ! grep -Fq 'const BASE_PATH = __DIR__;' "$temporary" || ! grep -Fq 'declare(strict_types=1);' "$temporary"; then
    printf '%s\n' 'Error: the downloaded file does not look like an Arranger PHP source.' >&2
    exit 1
fi

if ! php -l "$temporary"; then
    printf '%s\n' 'Error: downloaded Arranger source failed PHP syntax validation.' >&2
    exit 1
fi

vendor_dir=${ARRANGER_VENDOR_DIR:-$(php -r '$m = is_file("composer.json") ? json_decode(file_get_contents("composer.json"), true) : []; echo is_string($m["config"]["vendor-dir"] ?? null) ? $m["config"]["vendor-dir"] : "vendor";')}
case "$vendor_dir" in ''|.|/)
    printf '%s\n' 'Error: refusing to install schemas into an invalid vendor directory.' >&2
    exit 2
    ;;
esac
schema_destination="$vendor_dir/.arranger/schemas"
mkdir -p "$schema_temporary"
for schema in composer-lock-schema composer-repository-schema composer-schema; do
    schema_url="https://raw.githubusercontent.com/feluqa/arranger/$source_ref/schemas/$schema.json"
    download_file "$schema_url" "$schema_temporary/$schema.json"
    if ! php -r '$d = json_decode(file_get_contents($argv[1])); exit(is_object($d) ? 0 : 1);' "$schema_temporary/$schema.json"; then
        printf 'Error: invalid Composer schema: %s\n' "$schema" >&2
        exit 1
    fi
done

source_hash=$(php -r 'echo hash_file("sha256", $argv[1]);' "$temporary")
printf '{"version":"%s","source_sha256":"%s"}\n' "$version" "$source_hash" > "$metadata_temporary"
mv -f "$temporary" "$destination"
mv -f "$metadata_temporary" "$metadata"
mkdir -p "$schema_destination"
for schema in composer-lock-schema composer-repository-schema composer-schema; do
    mv -f "$schema_temporary/$schema.json" "$schema_destination/$schema.json"
done
chmod +x "$destination" 2>/dev/null || true

printf 'Arranger %s installed with Composer schemas in %s. Try: php arranger require vendor/package\n' "$version" "$schema_destination"
