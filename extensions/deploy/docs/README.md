# Deploy extension

The Deploy extension provides `deploy:check` and `deploy:push`. It uses PHP to validate the JSON configuration and orchestrate `ssh` and `rsync`; it does not require a deployment shell script.

## Configuration

Run either command once to create `arranger.deploy.json` with placeholders and add `/arranger.deploy.json` to the project `.gitignore`. Existing ignore entries are preserved. In an interactive terminal, Deploy asks whether to use a private key or password before creating the file; non-interactive use defaults to a private key. Fill in the destination values, then run `deploy:check` again.

```json
{
  "source": {
    "source-directory": ".",
    "exclude": [".git/", "node_modules/", ".env", "arranger.deploy.json"],
    "actions": {
      "before-deploy": "",
      "after-deploy": ""
    }
  },
  "destination": {
    "host": "your-server.example.com",
    "user": "your-user",
    "destination-directory": "/var/www/app",
    "transport": "ssh",
    "port": 22,
    "strict-host-key-checking": true,
    "auth": {
      "method": "private-key",
      "private-key-path": "~/.ssh/id_ed25519",
      "passphrase-env": "SSH_KEY_PASSPHRASE"
    },
    "actions": {
      "before-deploy": "",
      "after-deploy": ""
    }
  }
}
```

`source.source-directory` is resolved from the project root. Each `source.exclude` entry is passed to rsync as an exclude pattern. The private deployment config is excluded by default. Source actions run locally; destination actions run on the server over SSH.

The default authentication uses a private key. An optional key passphrase is read from the named environment variable. Password authentication is also supported:

```json
{
  "method": "password",
  "password-env": "DEPLOY_SSH_PASSWORD"
}
```

Set the named secret in the environment before running Arranger. Secrets are not stored in `arranger.deploy.json`. Passwords and encrypted key passphrases require `sshpass`; SSH key authentication without a passphrase does not. Change the selected method later with `./arranger deploy:method password` or `./arranger deploy:method private-key`. Inside the extension shell, run `method` to choose interactively.

## Commands

- `./arranger deploy:check` creates the configuration when missing and validates paths, SSH settings, and required executables.
- `./arranger deploy:method [private-key|password]` selects or changes SSH authentication.
- `./arranger deploy:push` runs source and destination before-actions, creates the remote destination, syncs files with rsync, then runs after-actions.
- `./arranger extensions deploy` opens the interactive command shell. Use `list` or `help` to show commands, then `check` or `push`. Type `:q` or `exit` to leave.
