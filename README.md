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

Bundled extensions can be listed with `php arranger extensions` and installed with `php arranger extensions add deploy`. Their entrypoints live under `vendor/.arranger/extensions/<name>` and are required only when an extension command is requested. They are excluded from the application's `vendor/autoload.php`.

An extension manifest declares its entrypoint in `extra.arranger.extension`:

```json
{
  "name": "feluqa/arranger-deploy",
  "type": "arranger-extension",
  "extra": {
    "arranger": {
      "extension": { "name": "deploy", "entry": "extension.php" }
    }
  }
}
```

Command classes use the same attribute as built-in commands; the first token in `usage` is the command name, so it is written only once:

```php
#[Arranger\Extension\Command('deploy:check [--verbose]', 'Check the deployment target')]
final class DeployCheckCommand implements Arranger\Extension\CommandInterface
{
    public function execute(array $arguments, Arranger\Extension\Context $context): int
    {
        $context->info('Deployment target is ready.');
        return 0;
    }
}
```

Arranger injects `Arranger\Extension\Context`, which provides project and vendor paths, console output, process execution, settings, and the Composer manifest. The Composer manifest and lock validator lives in the single-file CLI; the installers place only Composer's JSON schema assets in `vendor/.arranger/schemas/`.

## Feedback

Arranger is evolving. Bug reports, compatibility requests, and feedback about whether this approach is useful alongside Composer are welcome in [GitHub Issues](https://github.com/feluqa/arranger/issues).

## Maintainer releases

Maintainers can run `./tag.sh` from a clean Arranger checkout. It fetches release tags, proposes the first version from the Markdown references when no tag exists, or asks for a patch, minor, or major bump. It can update matching Markdown release references, commit and push those changes, then create and push the annotated tag. Git and a configured push remote (default: `origin`) are required.

<p align="center">
	<img src="art/arranger-logo.png" alt="Feluqa" width="420">
</p>
