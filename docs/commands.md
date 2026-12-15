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

`php check` queries the [PHP.net release feed](https://www.php.net/releases/index.php?json&version=8&max=9) using the running `PHP_MAJOR_VERSION` and `max=9`; it reports whether the current branch is archived or has a newer patch release, and lists maintained branches in the response. The result is cached using the configured metadata lifetime.

Extension namespaces open their interactive command shell directly: `php arranger <namespace>` or `php arranger <namespace>:`. A fully qualified command such as `php arranger <namespace>:<command>` executes directly. Inside the shell, `list` and `help` show available commands; `:q` and `exit` leave the shell.

Arranger writes `composer.lock`. It writes requirements and autoload rules to `composer.json`.
