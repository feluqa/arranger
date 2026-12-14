# Commands and workflow

Run commands from the PHP project root, just as you would with Composer.

```sh
php arranger require psr/log
php arranger install
php arranger update psr/log
php arranger remove psr/log
php arranger autoload
php arranger audit
php arranger php check
php arranger list
```

Use `--dev` to add, install, or update development requirements. `add` registers local PHP files in the generated autoloader. `self update` updates Arranger itself; `version` shows its source version and the project's PHP runtime.

`php check` compares the running PHP version with the release feed from [php.net](https://www.php.net/releases/index.php?json&version=8&max=9), reports whether its branch is archived or has a newer patch release, and lists the branches still present in the feed. The result is cached using the configured metadata lifetime.

Arranger writes `dependencies.php.lock`. It writes requirements and autoload rules to `composer.json` when one exists; otherwise it uses `dependencies.php.json`.
