# Composer compatibility

Arranger uses Composer package metadata and understands a focused subset of Composer's project and package metadata. A project has one active manifest: when `composer.json` exists, Arranger reads and updates it directly; otherwise Arranger uses `dependencies.php.json`. It does not copy requirements between the two files. In either manifest, Arranger-specific paths use `extra.arranger.paths`.

Supported autoload rules include PSR-4, PSR-0, classmap, and files. Common version constraints, platform requirements, Git dependencies, and Packagist distribution archives are supported.

Arranger does not read `composer.lock`, implement every Composer constraint or manifest feature, load Composer plugins, or reproduce Composer's full script-event system. Its lockfile is `dependencies.php.lock`. The generated `vendor/autoload.php` checks the PHP and extension requirements of the project and locked packages, then caches a successful check in `vendor/autoload.php.check` for that requirement set and PHP runtime. Avoid sharing the same `vendor/` directory with Composer; use a separate vendor path if both tools are needed.

## `.gitattributes` and release archives

The repository's `.gitattributes` marks development-only paths such as `tests/`, `docs/`, and `.github/` with `export-ignore`. Git applies these rules when creating an archive with `git archive`, whether or not Composer is installed. Composer also uses `export-ignore` for tagged `dist` installs from supported VCS hosts. The rules do not delete files from a checkout; source installs still contain them.

See [Composer's library distribution guidance](https://getcomposer.org/doc/02-libraries.md#light-weight-distribution-packages).
