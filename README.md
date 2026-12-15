<p align="center">
	<img src="art/arranger-banner.png" alt="Feluqa Arranger Banner">
</p>

Arranger is a lightweight, single-file PHP dependency manager for projects that use Composer packages. It can read Composer-style metadata without requiring Composer itself.

## Installation

Requires PHP 8.3 or newer and a network client (`curl` or `wget`).

Run an installer from your project's root. Use `curl` or `wget` on macOS/Linux, or PowerShell on Windows. The [installation guide](docs/installation.md) covers pinned versions, Git Bash/WSL, and manual installation.

With `curl`:

```sh
curl -fsSL https://raw.githubusercontent.com/feluqa/arranger/refs/heads/main/install.sh | ARRANGER_VERSION=main sh
php arranger
```

With `wget`:

```sh
wget -qO- https://raw.githubusercontent.com/feluqa/arranger/refs/heads/main/install.sh | ARRANGER_VERSION=main sh
php arranger
```

With Windows PowerShell:

```powershell
$env:ARRANGER_VERSION = 'main'
irm https://raw.githubusercontent.com/feluqa/arranger/refs/heads/main/install.ps1 | iex
php arranger
```

### Specific release

To install a specific release, choose its tag from the [Arranger tags page](https://github.com/feluqa/arranger/tags) and use that tag in both the installer URL and `ARRANGER_VERSION`. For example, to install `v0.3.0`:

```sh
curl -fsSL https://raw.githubusercontent.com/feluqa/arranger/refs/tags/v0.3.0/install.sh | ARRANGER_VERSION=v0.3.0 sh
```

See the [installation guide](docs/installation.md) for the `wget` and PowerShell commands.

## Arranger CLI

Run `./arranger` to see the available commands and configuration:

<p align="center">
	<img src="art/arranger-cli-help.png" alt="Arranger command-line help showing its commands and configuration" width="1000">
</p>

## Documentation

* [Installation](docs/installation.md)
* [Commands and workflow](docs/commands.md)
* [Configuration](docs/configuration.md)
* [Composer compatibility](docs/composer-compatibility.md)
* [Security](docs/security.md)
* [Profiling](docs/profiling.md)
* [Running the tests](docs/testing.md)

## About Arranger

* **Small and explicit:** keep `arranger` in your project and choose the dependencies you need.
* **Composer ecosystem:** install packages from Packagist or Git and generate an autoloader.
* **Profileable:** measure install time with built-in profiling.
* **Safer installs:** check Packagist security advisories and ask before trusting unlisted packages.

Arranger is an early project and a focused alternative for small PHP sites and landing pages. It is not a drop-in replacement for Composer.

### Runtime details

Arranger extracts package archives with PHP's `ZipArchive` extension when available, or falls back to a streaming PHP extractor using `ext-zlib`; the default extraction limit is 1 GiB and can be changed with `max_archive_bytes` in `config/arranger.php`. Git is only needed for Git-based dependencies; ordinary Packagist ZIP installs do not need it. Run `php arranger php check` to compare your runtime with the latest PHP.net release for its branch and see which release branches PHP.net still maintains.

### Project manifest

Arranger uses `composer.json` as its project manifest and writes a Composer-shaped `composer.lock`. Path overrides live under `extra.arranger.paths`.

Create a starter project from Packagist or a Git repository with `php arranger create-project vendor/package [directory] [version]`. This operation enables transitive dependency downloads for the operation only.

Run `php arranger extensions` for an interactive extension shell. Type `list`, `add deploy`, or `deploy` to enter that extension's shell; leave with `:q` or `exit`. `php arranger extensions list` and `php arranger extensions add deploy` work as direct commands too. In non-interactive use, `php arranger extensions deploy` prints the extension's commands instead of waiting for input. Extension entrypoints live under `vendor/.arranger/extensions/<package-name>`, are loaded on demand, and are excluded from the application's `vendor/autoload.php`.

An extension manifest declares its entrypoint in `extra.arranger.extension`:

```json
{
  "name": "feluqa/arranger-deploy",
  "type": "arranger-extension",
  "extra": {
    "arranger": {
      "extension": { "entry": "extension.php" }
    }
  }
}
```

An extension entrypoint returns a command table keyed by the complete command name. The key supplies the namespace and command name, so no separate command name field is needed. Each definition provides a description and execution closure; Arranger passes the command arguments and runtime context to the closure:

```php
return [
    'deploy:check' => [
        'description' => 'Check the deployment target',
        'execute' => static function (array $arguments, $context): int {
            $context->info('Deployment target is ready.');
            return 0;
        },
    ],
];
```

The command key is used as-is, so `deploy:check` is invoked as `./arranger deploy:check`. Closures can call local helpers and use the injected context for project paths, console output, process execution, settings, and the Composer manifest. Arranger checks GitHub for a newer release on first use and then at the configured interval (12 hours by default); the check has a short timeout and its result is cached in Arranger's per-project cache.

`create-project` asks where to create the project when no directory is supplied. Confirm the current directory with `y`, choose the suggested package directory with `n`, or enter a directory name. Pass `.` explicitly for non-interactive creation in an empty current directory. Temporary files and staging directories live under `vendor/.arranger/tmp/`.

The Composer manifest and lock validator lives in the single-file CLI; the installers place only Composer's JSON schema assets in `vendor/.arranger/schemas/`.

## Feedback

Arranger is evolving. Bug reports, compatibility requests, and feedback about whether this approach is useful alongside Composer are welcome in [GitHub Issues](https://github.com/feluqa/arranger/issues).

## Maintainer releases

Maintainers can run `./tag.sh` from a clean Arranger checkout. It fetches release tags, proposes the first version from the Markdown references when no tag exists, or asks for a patch, minor, or major bump. It can update matching Markdown release references, commit and push those changes, then create and push the annotated tag. Git and a configured push remote (default: `origin`) are required.

<p align="center">
	<img src="art/arranger-logo.png" alt="Feluqa" width="420">
</p>
