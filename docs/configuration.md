# Configuration

Arranger creates `config/arranger.php` beside the `arranger.php` script on first use. Environment variables override relevant settings. Keep credentials such as `GITHUB_TOKEN` in the environment.

Key options include:

* `repository_url` and `user_agent` for metadata requests.
* `metadata_ttl` for the local metadata cache.
* `download_sub_dependencies` to include package requirements beyond the packages you directly declare.
* `security_check` and `security_allow_unlisted` for advisory checks.
* `store_source_code` to retain package source in the user cache.

Project paths are configured in `dependencies.php.json` under `paths`. `config.vendor-dir` in `composer.json` and `ARRANGER_VENDOR_DIR` select the vendor directory.
