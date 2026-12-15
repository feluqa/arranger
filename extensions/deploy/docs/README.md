# Deploy extension

The Deploy extension provides `deploy:check` and `deploy:push`.

## Configuration

Run either command once to create `arranger.deploy.json` with placeholders and add `/arranger.deploy.json` to the project `.gitignore`. Existing `.gitignore` content is preserved. The first command asks you to fill in the generated target values before continuing.

```json
{
  "host": "your-server.example.com",
  "user": "your-user",
  "command": []
}
```

Set `host` and `user` to the target server. `command` is an optional array of executable arguments; `deploy:push` runs it from the project root. For example:

```json
{
  "host": "deploy.example.com",
  "user": "deployer",
  "command": ["ssh", "deployer@deploy.example.com", "./deploy.sh"]
}
```

## Commands

- `./arranger deploy:check` creates the configuration when missing and validates the target.
- `./arranger deploy:push` validates the target and runs the configured command when present.
- `./arranger extensions deploy` opens the interactive command shell. Use `list` or `help` to show commands, then `check` or `push`. Type `:q` or `exit` to leave.
