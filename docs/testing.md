# Tests

The test suite has no Composer or PHPUnit dependency. Run it with PHP from the repository root:

```sh
php tests/run.php
```

It exercises CLI output, PSR-4 autoloading from both `composer.json` and `dependencies.php.json`, and the repository's `.gitattributes` archive exclusions. Git and `tar` are needed for the archive test.
