# Installation

Arranger is distributed as one PHP CLI file. Run an installer from the root of the PHP project you want to manage; it places `arranger.php` and its version metadata in the current directory. Arranger uses that working directory as the project root, like Composer.

PHP 8.1 CLI, a network client (`curl` or `wget`), and `unzip` are required for Packagist archives. Git is required for Git-based dependencies. Composer is not required.

## macOS and Linux

```sh
curl -fsSL https://raw.githubusercontent.com/feluqa/arranger/0.1.0/install.sh | sh
php arranger.php require vendor/package
```

If `curl` is unavailable, use `wget`:

```sh
wget -qO- https://raw.githubusercontent.com/feluqa/arranger/0.1.0/install.sh | sh
php arranger.php require vendor/package
```

The POSIX installer also works in Windows Git Bash and WSL.

## Windows PowerShell

```powershell
irm https://raw.githubusercontent.com/feluqa/arranger/0.1.0/install.ps1 | iex
php arranger.php require vendor/package
```

## Pin a different version

Replace `0.1.0` in the installer URL with a release tag. To try the current development branch, use `main`:

```sh
curl -fsSL https://raw.githubusercontent.com/feluqa/arranger/main/install.sh | ARRANGER_VERSION=main sh
```

In PowerShell, set `$env:ARRANGER_VERSION = 'main'` before piping the `main/install.ps1` URL to `iex`.

## Manual installation

Download the tagged script into the project root, then create the small version sidecar so `version` can verify the downloaded source:

```sh
curl -fsSL https://raw.githubusercontent.com/feluqa/arranger/0.1.0/arranger.php -o arranger.php
php -r '$file = "arranger.php"; file_put_contents("arranger.version.json", json_encode(["version" => "0.1.0", "source_sha256" => hash_file("sha256", $file)]) . "\n");'
php arranger.php require vendor/package
```

The installers are recommended because they also check PHP syntax and handle the sidecar for you.

## Clone the repository

If you prefer to keep the manager's source in a tools directory, clone a release there and run it from the project root:

```sh
git clone --depth 1 --branch 0.1.0 https://github.com/feluqa/arranger.git tools/arranger
php tools/arranger/arranger.php require vendor/package
```

## Keep Arranger under `tools/`

You can place Arranger in a tools directory and invoke it from your project root:

```sh
php tools/arranger.php require vendor/package
```

The current working directory determines the project root and generated `base_path()`. Do not `cd` into `tools/` before running the command.
