<p align="center">
	<img src="art/arranger-banner.png" alt="Feluqa Arranger Banner">
</p>

## About Arranger

Arranger is a lightweight, single-file PHP dependency manager for projects that use Composer packages. It can read Composer-style metadata without requiring Composer itself.

* **Small and explicit:** keep `arranger.php` in your project and choose the dependencies you need.
* **Composer ecosystem:** install packages from Packagist or Git and generate an autoloader.
* **Profileable:** measure install time with built-in profiling.
* **Safer installs:** check Packagist security advisories and ask before trusting unlisted packages.

Arranger is an early project and a focused alternative for small PHP sites and landing pages. It is not a drop-in replacement for Composer.

Requires PHP 8.1+, `curl` or `wget`, and `unzip` for package archives. Git is needed for Git-based dependencies.

## How to get Arranger into your project

Run an installer from your project's root. Use `curl` or `wget` on macOS/Linux, or PowerShell on Windows. The [installation guide](docs/installation.md) covers pinned versions, Git Bash/WSL, and manual installation.

With `curl`:

```sh
curl -fsSL https://raw.githubusercontent.com/feluqa/arranger/0.1.0/install.sh | sh
php arranger.php
```

With `wget`:

```sh
wget -qO- https://raw.githubusercontent.com/feluqa/arranger/0.1.0/install.sh | sh
php arranger.php
```

With Windows PowerShell:

```powershell
irm https://raw.githubusercontent.com/feluqa/arranger/0.1.0/install.ps1 | iex
php arranger.php
```

## Documentation

* [Installation](docs/installation.md)
* [Commands and workflow](docs/commands.md)
* [Configuration](docs/configuration.md)
* [Composer compatibility](docs/composer-compatibility.md)
* [Security](docs/security.md)
* [Profiling](docs/profiling.md)
* [Running the tests](docs/testing.md)

## Feedback

Arranger is evolving. Bug reports, compatibility requests, and feedback about whether this approach is useful alongside Composer are welcome in [GitHub Issues](https://github.com/feluqa/arranger/issues).

<p align="center">
	<img src="art/arranger-logo.png" alt="Feluqa" width="420">
</p>
