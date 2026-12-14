# Commands and workflow

Run commands from the PHP project root, just as you would with Composer.

```sh
php arranger.php require psr/log
php arranger.php install
php arranger.php update psr/log
php arranger.php remove psr/log
php arranger.php autoload
php arranger.php audit
php arranger.php list
```

Use `--dev` to add, install, or update development requirements. `add` registers local PHP files in the generated autoloader. `self update` updates Arranger itself; `version` shows its source version and the project's PHP runtime.

Arranger writes `dependencies.php.json` and `dependencies.php.lock`. It reads `composer.json` when importing project requirements and autoload rules.
