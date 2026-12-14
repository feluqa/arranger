<p align="center">
	<img src="art/arranger-banner.png" alt="Feluqa Arranger Banner">
</p>

## About Arranger

Arranger (`arranger.php`) is a zero-framework, single-file PHP CLI utility under `feluqa/arranger` that resolves Packagist `p2` metadata and Git repositories, verifies platform constraints, audits packages against Packagist security advisories, and caches metadata and source snapshots in userland.

Unlike full-featured package managers with heavy dependency graphs, Arranger favors explicitness and low overhead:

* **Single-file execution** with `declare(strict_types=1);` and nanosecond-resolution profiling (`hrtime(true)` via `--profile` or `ARRANGER_PROFILE=1`).
* **Packagist v2 (`p2`) support** including minified diff decoding and optional `~dev` metadata queries.
* **Git & archive sources** supporting `github:`, `gitlab:`, `bitbucket:`, HTTPS/SSH/Git URLs, shallow checkouts, and `composer.json` / `dependencies.php.json` manifests.
* **Security auditing** against the Packagist security advisory API, with interactive trust prompts or explicit allowlisting for unlisted packages.
* **Content-addressed userland cache** under `~/.feluqa/php-arranger/<project-hash>/` (with a local fallback when no home directory is writable).

## Requirements

* **PHP** with `declare(strict_types=1)` support (CLI)
* **Network client:** `curl` (7.66.0+ recommended for parallel capabilities) or `wget`
* **Git** (required for Git-based specs and source-tree version/commit detection)

## Quick Start

Run the installer from your PHP project's root. It places `arranger.php` there; Composer itself is not required.

```bash
curl -fsSL https://raw.githubusercontent.com/feluqa/arranger/0.1.0/install.sh | sh
php arranger.php require vendor/package
```

On Windows PowerShell, use the PowerShell installer:

```powershell
irm https://raw.githubusercontent.com/feluqa/arranger/0.1.0/install.ps1 | iex
php arranger.php require vendor/package
```

For Windows, run the first command in PowerShell. The POSIX installer also works from Git Bash or WSL. Replace `vendor/package` with the package you want to install. Run Arranger from the project root, just like Composer: it reads and writes the manifest and lockfile there, creates `config/arranger.php` as needed, and installs packages into the project's vendor directory. The generated `base_path()` comes from the current working directory, not the installer's location. To try the latest development version, use `main` in the installer URL instead of `0.1.0`.

## Configuration

`ConfigGenerator::write()` generates `config/arranger.php` with these defaults:

| Key | Default | Notes |
| --- | --- | --- |
| `repository_url` | `[https://repo.packagist.org](https://repo.packagist.org)` | Overridden by `ARRANGER_REPO_URL` |
| `user_agent` | `Arranger (+[https://github.com/feluqa/arranger](https://github.com/feluqa/arranger))` | Overridden by `ARRANGER_USER_AGENT` |
| `metadata_ttl` | `3600` | Cache TTL in seconds for Packagist metadata & advisories |
| `store_source_code` | `false` | Toggle source archiving behavior |
| `download_sub_dependencies` | `false` | Toggle transitive download behavior |
| `security_check` | `true` | Enable/disable Packagist advisory enforcement |
| `security_allow_unlisted` | `false` | Allow packages absent from Packagist advisory feeds |

Environment variables:

* `GITHUB_TOKEN` — Bearer token sent to `api.github.com` requests (never commit tokens to `config/arranger.php`).
* `ARRANGER_REPO_URL` — Override the Packagist-compatible registry URL.
* `ARRANGER_USER_AGENT` — Override the HTTP `User-Agent` header.
* `ARRANGER_PROFILE=1` — Print total execution time in milliseconds to `STDERR`.
* `NO_COLOR` / `CLICOLOR=0` — Disable ANSI terminal colors.

## Security & Trust Model

* **Advisory checks:** `audit_security()` queries `[https://packagist.org/api/security-advisories/](https://packagist.org/api/security-advisories/)` in chunks of 50 packages, normalizes versions, and blocks affected releases.
* **Unlisted packages:** When Packagist has no advisory record for a package, Arranger prompts interactively on a TTY (`[y/N]`) unless `security_allow_unlisted` is `true` or non-interactive mode is configured to fail closed.
* **Terminal sanitization:** Remote advisory identifiers, titles, URLs, and package references pass through `safe_terminal_text()` to strip control characters.

## Project Status

Arranger is an early project and supports a focused subset of Composer behavior. Composer remains the right choice for many projects; Arranger is an experiment for developers who want a lightweight, explicit workflow. Feedback and reports about missing compatibility features are welcome.

## Contributing & License

Part of the **Feluqa** ecosystem (`feluqa/arranger`). Contributions should keep the single-file structure, strict typing, deterministic caching, and safe Git/URL validation intact. Refer to the repository's `LICENSE` file for licensing terms.

<p align="center">
	<img src="art/arranger-logo.png" alt="Feluqa" width="420">
</p>
