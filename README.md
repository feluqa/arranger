# Arranger

A Lightweight Explicit Dependency Manager for PHP for projects that use Composer's `composer.json` format. Arranger aims to make common dependency installs quick and easy to profile, without requiring Composer itself at runtime.

Arranger can read root `require` and autoload metadata from `composer.json`, resolve packages from Packagist, download distribution archives, install direct Git dependencies, write its own lockfile, and generate `vendor/autoload.php`.

> Arranger is not a drop-in Composer replacement. It supports a focused subset of Composer behavior and writes `dependencies.php.lock`, not `composer.lock`. Review the compatibility notes before using it on an existing Composer project.

## Requirements

- PHP 8.1 or newer
- `curl` or `wget` for package downloads
- `unzip` for distribution archives
- `git` for Git dependencies

## Quick start

Run Arranger from the root of the PHP project you want to manage:

```sh
cd /path/to/project
php /path/to/arranger-php/arranger.php require league/uri-components
php /path/to/arranger-php/arranger.php install
```

Or make the script executable and call it directly:

```sh
/path/to/arranger-php/arranger.php install
```

When the project has no `dependencies.php.json`, Arranger imports root `require` and `require-dev` entries from `composer.json` and writes its manifest to `dependencies.php.json`. It records the current PHP minor line as `require.php` unless `composer.json` already specifies PHP. Production requirements are active by default; pass `--dev` to include development requirements. Arranger uses `config.vendor-dir` from `composer.json` when present, with `ARRANGER_VENDOR_DIR` as an environment override.

## Explicit dependencies

Arranger does not scan application code to guess which packages are needed. You choose and declare your direct dependencies in `composer.json` or `dependencies.php.json`. It installs only those direct packages by default. Set `download_sub_dependencies` to `true` in `config/arranger.php` to also resolve and install their package requirements.

## Commands

```text
arranger.php add <local-file.php>...
arranger.php require [--dev] <package[:constraint] | platform | git-url[#ref]>...
arranger.php remove [--dev] <package>...
arranger.php install [--dev]
arranger.php update [--dev] [package...]
arranger.php audit
arranger.php self update
arranger.php version | --version
arranger.php autoload [-o]
arranger.php run [script] [args...]
arranger.php list
```

Examples:

```sh
php /path/to/arranger-php/arranger.php require psr/log:^3.0
php /path/to/arranger-php/arranger.php require ext-ctype
php /path/to/arranger-php/arranger.php require php:^8.5
# Shorthand for the Composer constraint php:^8.5:
php /path/to/arranger-php/arranger.php require php-8.5
php /path/to/arranger-php/arranger.php require github:vendor/library#v1.2.0
php /path/to/arranger-php/arranger.php require --dev phpunit/phpunit
php /path/to/arranger-php/arranger.php install --dev
php /path/to/arranger-php/arranger.php add app/bootstrap.php
php /path/to/arranger-php/arranger.php update psr/log
php /path/to/arranger-php/arranger.php audit
php /path/to/arranger-php/arranger.php self update
php /path/to/arranger-php/arranger.php --version
php /path/to/arranger-php/arranger.php autoload -o
```

`install` resolves from `dependencies.php.json` and `dependencies.php.lock`. It does not consume `composer.lock`. Development requirements are excluded unless `--dev` is passed.

`version` and `--version` show Arranger's tag, PHP CLI runtime, the project's PHP constraint, project root, and repository URL.

## Profiling

`--profile` reports total elapsed time to standard error in milliseconds. `ARRANGER_PROFILE=1` enables the same report.

```sh
php /path/to/arranger-php/arranger.php install --profile
ARRANGER_PROFILE=1 php /path/to/arranger-php/arranger.php update
```

The runtime constants `ARRANGER_START` and `ARRANGER_END` contain `hrtime(true)` values in nanoseconds. `DEPENDENCIES_START` and `DEPENDENCIES_END` remain available as aliases for existing instrumentation.

## Generated path helpers

`ArrangerGenerator` builds `vendor/autoload.php`, and `CommonFunctionsGenerator` adds these helpers when the autoloader is loaded:

```php
base_path();
vendor_path();
storage_path();
tmp_path();
cache_path();
logs_path();
config_path();
```

Each helper accepts an optional child path, for example `storage_path('sessions')`. If the project root differs from the one recorded when the autoloader was generated, the loader rebases its paths in memory before registering. Package maps stay relative to `vendor/`, so this check does not scan files or recursively include the autoloader.

## Configuration

On first run, Arranger creates `config/arranger.php` next to `arranger.php`. It contains manager settings only; the project’s `config/` directory is unrelated to this file:

```php
<?php
declare(strict_types=1);

return [
    'repository_url' => 'https://repo.packagist.org',
    'user_agent' => 'Arranger (+https://github.com/feluqa/arranger)',
    'metadata_ttl' => 3600,
    'store_source_code' => false,
    'download_sub_dependencies' => false,
    'security_check' => true,
    'security_allow_unlisted' => false,
];
```

Packagist metadata and security advisory responses are cached for one hour under `~/.feluqa/php-arranger/<project-hash>/`. If the user cache cannot be written, Arranger stores metadata in `arrange.metadatas` at the project root. Set `store_source_code` to `true` to also keep package source copies in that user cache. `require`, `install`, `update`, and `remove` print the temporary working directory they use; Arranger removes it when the command exits.

Before installing or updating packages, Arranger checks the selected versions against Packagist's aggregated security advisory feed and blocks affected versions. Run `arranger.php audit` to check the current lockfile. If Packagist has no data for a package, an interactive run shows its source, revision, and risks, then asks whether you trust it. Non-interactive runs stop unless `security_allow_unlisted` is enabled. Set `security_check` to `false` only to disable all advisory checks.

Composer’s `config.vendor-dir` sets the vendor directory. Arranger-specific application paths belong in `dependencies.php.json`, under `paths`; omitted entries use `storage`, `storage/tmp`, `storage/cache`, `storage/logs`, and `config` defaults. For example: `{"paths":{"storage":"var","tmp":"var/tmp"}}`.

Environment variables override the corresponding config values:

- `ARRANGER_VENDOR_DIR`
- `ARRANGER_REPO_URL`
- `ARRANGER_USER_AGENT`
- `NO_COLOR`
- `ARRANGER_PROFILE`

Set `GITHUB_TOKEN` in the environment for GitHub API authentication. Arranger never writes that token to its config file.

## Composer compatibility

Arranger currently supports a subset of Composer metadata:

- Root `require` and `require-dev` entries from `composer.json` (`require-dev` is opt-in with `--dev`)
- Common version constraints and Packagist package metadata
- Direct Git URLs and `github:`, `gitlab:`, or `bitbucket:` shorthand
- PSR-4, PSR-0, classmap, and `files` autoload rules
- Basic root scripts

It does not currently provide Composer's full version solver, read `composer.lock`, honor all Composer manifest fields or custom `repositories`, or reproduce Composer's plugin and script event APIs. Composer-managed `vendor/` directories are refused by default; set `ARRANGER_VENDOR_DIR` to a separate location if you need to keep both tools in one project.

Platform requirements such as `ext-ctype` and `php:^8.5` are stored in the manifest and checked against the running PHP environment; they are not downloaded as packages. Arranger checks PHP version constraints and whether requested extensions are loaded. `php-8.5` is a convenience alias for `php:^8.5`.

## Security

Only install packages you trust. Arranger downloads and extracts third-party archives, loads files listed in autoload metadata when the generated autoloader is required, and can execute project scripts through `run`. Git dependencies invoke the local `git` executable. Keep `GITHUB_TOKEN` in the environment; configure `config.vendor-dir` or `ARRANGER_VENDOR_DIR` if you need a dedicated vendor directory.
# arranger
