# Commands and workflow

Run commands from the PHP project root, just as you would with Composer.

```sh
php arranger require psr/log
php arranger install
php arranger update psr/log
php arranger remove psr/log
php arranger autoload
php arranger audit
php arranger list
```

Use `--dev` to add, install, or update development requirements. `add` registers local PHP files in the generated autoloader. `self update` updates Arranger itself; `version` shows its source version and the project's PHP runtime.

Arranger writes `dependencies.php.json` and `dependencies.php.lock`. It reads `composer.json` when importing project requirements and autoload rules.
