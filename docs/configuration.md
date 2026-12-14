# Configuration

Arranger creates `config/arranger.php` beside the `arranger` script on first use. Environment variables override relevant settings. Keep credentials such as `GITHUB_TOKEN` in the environment.

Key options include:

* `repository_url` and `user_agent` for metadata requests.
* `metadata_ttl` for the local metadata cache.
* `max_archive_bytes` to limit the total uncompressed size of downloaded ZIP archives (default: 1 GiB).
* `download_sub_dependencies` to include package requirements beyond the packages you directly declare.
* `security_check` and `security_allow_unlisted` for advisory checks.
* `store_source_code` to retain package source in the user cache.

When Arranger creates `dependencies.php.json`, it records the current PHP constraint, default application paths, and `config.vendor-dir`. A project with `composer.json` keeps its requirements and autoload rules there. In both manifests, Arranger stores paths in `extra.arranger.paths`.

Project paths are stored under `extra.arranger.paths` in the active manifest, whether that is `dependencies.php.json` or `composer.json`. Arranger writes to `composer.json` when it exists and does not create a second dependency manifest. `config.vendor-dir` in either manifest and `ARRANGER_VENDOR_DIR` select the vendor directory.
