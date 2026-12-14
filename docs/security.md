# Security

Arranger checks selected package versions against Packagist's aggregated security advisory feed and blocks versions that match known affected ranges. `audit` checks the current lockfile.

When Packagist has no advisory record for a package, an interactive run shows the package source and asks whether you trust it. In non-interactive runs, the default is to stop; `security_allow_unlisted` can explicitly allow these packages. An absent advisory record is not evidence that a package is safe.

Arranger downloads and extracts third-party archives. PHP files declared under `autoload.files` execute when the generated autoloader is loaded. Review dependencies and Git revisions before trusting them. Keep `GITHUB_TOKEN` out of project config and source control.
