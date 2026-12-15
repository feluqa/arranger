# Tests

The test suite has no Composer or PHPUnit dependency. Run it with PHP from the repository root:

```sh
php tests/run.php
```

It exercises CLI output, PSR-4 autoloading from `composer.json`, Composer lockfile reads and writes, schema validation and installation, single-file CLI operation with installer-provided assets, on-demand extension registration, and the repository's `.gitattributes` archive exclusions. Git and `tar` are needed for the archive test.
