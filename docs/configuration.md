# Configuration

Arranger creates `config/arranger.php` beside the `arranger` script on first use. Environment variables override relevant settings. Keep credentials such as `GITHUB_TOKEN` in the environment.

Key options include:

* `repository_url` and `user_agent` for metadata requests. `repository_url` accepts one URL or an array of repository URLs; Arranger combines package versions from all configured repositories and fetches missing metadata in parallel when curl supports it.
* `update_check_interval` controls how often Arranger checks GitHub for a newer release (default: 43,200 seconds / 12 hours).
* `metadata_ttl` for the local metadata cache.
* `max_archive_bytes` to limit the total uncompressed size of downloaded ZIP archives (default: 1 GiB).
* `download_sub_dependencies` to include package requirements beyond the packages you directly declare.
* `security_check` and `security_allow_unlisted` for advisory checks.
* `store_source_code` to retain package source in the user cache.

Arranger stores paths under `extra.arranger.paths` in `composer.json`.

Project paths are stored under `extra.arranger.paths` in `composer.json`. `config.vendor-dir` and `ARRANGER_VENDOR_DIR` select the vendor directory.

The Composer schema validator is part of the single-file CLI. The installers place its JSON schema assets under `<vendor-dir>/.arranger/schemas`; the checked-in source copies live in `schemas/`.

Arranger keeps temporary files and staging directories in `<vendor-dir>/.arranger/tmp`. The update-check result is cached for the configured interval and does not block startup for more than 1.5 seconds when GitHub is unreachable.
