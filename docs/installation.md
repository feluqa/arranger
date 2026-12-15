# Installation

Arranger is distributed as one PHP CLI file. **By default, install it in the root of the PHP project you want to manage**, then run it from there just like Composer. The installer places the extensionless `arranger` command and its version metadata in the current directory. Arranger uses your current working directory as the project root and for `base_path()`.

Arranger requires PHP 8.3 or newer and a network client (`curl` or `wget`). Package archives are extracted with PHP's `ZipArchive` extension when available, or with a streaming PHP fallback that uses `ext-zlib`; no external `unzip` command is needed. Git is only needed for Git-based dependencies, not ordinary Packagist ZIP installs. Composer is not required. Use `php arranger php check` to compare your patch release with PHP.net and see whether your branch is still maintained.

## Default: project root

First move to the directory of the project you want to manage:

```sh
cd /path/to/my-php-project
```

### macOS and Linux

```sh
curl -fsSL https://raw.githubusercontent.com/feluqa/arranger/refs/heads/main/install.sh | ARRANGER_VERSION=latest sh
php arranger require vendor/package
```

If `curl` is unavailable, use `wget`:

```sh
wget -qO- https://raw.githubusercontent.com/feluqa/arranger/refs/heads/main/install.sh | ARRANGER_VERSION=latest sh
php arranger require vendor/package
```

The POSIX installer also works in Windows Git Bash and WSL.

### Windows PowerShell

```powershell
Set-Location C:\path\to\my-php-project
$env:ARRANGER_VERSION = 'latest'
irm https://raw.githubusercontent.com/feluqa/arranger/refs/heads/main/install.ps1 | iex
php arranger require vendor/package
```

## Install a specific release

Choose a release tag from the [Arranger tags page](https://github.com/feluqa/arranger/tags). Use the exact tag, including its `v` prefix, in both the installer URL and `ARRANGER_VERSION`. For example, to install `v0.4.0` with `curl`:

```sh
curl -fsSL https://raw.githubusercontent.com/feluqa/arranger/refs/tags/v0.4.0/install.sh | ARRANGER_VERSION=v0.4.0 sh
```

In PowerShell, set `$env:ARRANGER_VERSION = 'v0.4.0'` before piping the `refs/tags/v0.4.0/install.ps1` URL to `iex`.

Replace `v0.4.0` in these commands with the tag of the release you want. The unpinned installer examples above resolve the latest stable tag. `ARRANGER_VERSION=main` is accepted as a compatibility alias for `latest`; it never downloads the branch.

## Manual installation

Download the tagged script into the project root, then create the small version sidecar so `version` can verify the downloaded source:

```sh
curl -fsSL https://raw.githubusercontent.com/feluqa/arranger/refs/tags/v0.4.0/arranger -o arranger
php -r '$file = "arranger"; file_put_contents("arranger.version.json", json_encode(["version" => "v0.4.0", "source_sha256" => hash_file("sha256", $file)]) . "\n");'
php arranger require vendor/package
```

The installers are recommended because they also check PHP syntax and handle the sidecar for you.

## Optional: keep Arranger under `tools/`

If you want the manager outside the project root, run its installer from `tools/`, then invoke it while your shell is back at the project root:

```sh
mkdir -p tools
(cd tools && curl -fsSL https://raw.githubusercontent.com/feluqa/arranger/refs/heads/main/install.sh | ARRANGER_VERSION=latest sh)
php tools/arranger require vendor/package
```

Or clone a tagged source checkout there instead:

```bash
git clone --depth 1 --branch v0.4.0 https://github.com/feluqa/arranger.git tools/arranger
php tools/arranger/arranger require vendor/package
```

The script location controls where Arranger stores its own `config/arranger.php`; the current working directory controls the managed project's files and `base_path()`. In the `tools/` examples, run commands from the project root, not from inside `tools/`.
