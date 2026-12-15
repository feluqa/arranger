<?php
declare(strict_types=1);

$select_auth_method = static function (?string $requested = null): ?string {
    if ($requested !== null) {
        $method = strtolower($requested);
        if (in_array($method, ['1', 'key', 'private-key'], true)) return 'private-key';
        if (in_array($method, ['2', 'password'], true)) return 'password';
        fwrite(STDERR, "Choose private-key or password authentication.\n");
        return null;
    }
    if (!function_exists('stream_isatty') || !stream_isatty(STDIN)) return 'private-key';

    while (true) {
        fwrite(STDOUT, "SSH authentication method:\n  1) Private key (recommended)\n  2) Password (requires sshpass)\nSelect [1/2, default 1]: ");
        $answer = trim((string) fgets(STDIN));
        if ($answer === '' || in_array(strtolower($answer), ['1', 'key', 'private-key'], true)) return 'private-key';
        if (in_array(strtolower($answer), ['2', 'password'], true)) return 'password';
        fwrite(STDERR, "Choose 1 for private-key or 2 for password.\n");
    }
};

$ensure_config = static function ($context, string $auth_method = 'private-key'): ?array {
    $config_path = $context->projectRoot . '/arranger.deploy.json';
    $gitignore_path = $context->projectRoot . '/.gitignore';
    $gitignore_entry = '/arranger.deploy.json';
    $created_config = false;

    if (!is_file($config_path)) {
        $template = [
            'source' => [
                'source-directory' => '.',
                'exclude' => ['.git/', 'node_modules/', '.env', 'arranger.deploy.json'],
                'actions' => ['before-deploy' => '', 'after-deploy' => ''],
            ],
            'destination' => [
                'host' => 'your-server.example.com',
                'user' => 'your-user',
                'destination-directory' => '/var/www/app',
                'transport' => 'ssh',
                'port' => 22,
                'strict-host-key-checking' => true,
                'auth' => $auth_method === 'password'
                    ? ['method' => 'password', 'password-env' => 'DEPLOY_SSH_PASSWORD']
                    : ['method' => 'private-key', 'private-key-path' => '~/.ssh/id_ed25519', 'passphrase-env' => 'SSH_KEY_PASSPHRASE'],
                'actions' => ['before-deploy' => '', 'after-deploy' => ''],
            ],
        ];
        $json = json_encode($template, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || file_put_contents($config_path, $json . "\n", LOCK_EX) === false) {
            fwrite(STDERR, "Could not create arranger.deploy.json.\n");
            return null;
        }
        $created_config = true;
    }

    $gitignore = is_file($gitignore_path) ? file_get_contents($gitignore_path) : '';
    if (!is_string($gitignore)) {
        if ($created_config) @unlink($config_path);
        fwrite(STDERR, "Could not read .gitignore.\n");
        return null;
    }
    $entries = preg_split('~\R~', $gitignore) ?: [];
    $ignore_entry_exists = false;
    foreach ($entries as $entry) {
        if (trim($entry) === $gitignore_entry) {
            $ignore_entry_exists = true;
            break;
        }
    }
    if (!$ignore_entry_exists) {
        $separator = $gitignore !== '' && !str_ends_with($gitignore, "\n") ? "\n" : '';
        if (file_put_contents($gitignore_path, $gitignore . $separator . $gitignore_entry . "\n", LOCK_EX) === false) {
            if ($created_config) @unlink($config_path);
            fwrite(STDERR, "Could not add arranger.deploy.json to .gitignore.\n");
            return null;
        }
        $context->info('Added arranger.deploy.json to .gitignore.');
    }
    if ($created_config) $context->info('Created arranger.deploy.json with SSH deployment placeholders.');

    try {
        $contents = file_get_contents($config_path);
        $config = json_decode(is_string($contents) ? $contents : '', true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        fwrite(STDERR, 'Invalid arranger.deploy.json: ' . $exception->getMessage() . "\n");
        return null;
    }
    if (!is_array($config)) {
        fwrite(STDERR, "arranger.deploy.json must contain a JSON object.\n");
        return null;
    }
    return $config;
};

$prepare_config = static function ($context) use ($ensure_config, $select_auth_method): ?array {
    $config_path = $context->projectRoot . '/arranger.deploy.json';
    $auth_method = is_file($config_path) ? 'private-key' : $select_auth_method();
    if ($auth_method === null) return null;
    return $ensure_config($context, $auth_method);
};

$set_auth_method = static function (array $config, string $auth_method): ?array {
    if (!is_array($config['destination'] ?? null)) {
        fwrite(STDERR, "arranger.deploy.json must define a destination object before changing its authentication method.\n");
        return null;
    }
    $auth = is_array($config['destination']['auth'] ?? null) ? $config['destination']['auth'] : [];
    $auth['method'] = $auth_method;
    if ($auth_method === 'password') {
        $auth['password-env'] = is_string($auth['password-env'] ?? null) ? $auth['password-env'] : 'DEPLOY_SSH_PASSWORD';
        unset($auth['private-key-path'], $auth['passphrase-env']);
    } else {
        $auth['private-key-path'] = is_string($auth['private-key-path'] ?? null) ? $auth['private-key-path'] : '~/.ssh/id_ed25519';
        $auth['passphrase-env'] = is_string($auth['passphrase-env'] ?? null) ? $auth['passphrase-env'] : 'SSH_KEY_PASSPHRASE';
        unset($auth['password-env']);
    }
    $config['destination']['auth'] = $auth;
    return $config;
};

$write_config = static function ($context, array $config): bool {
    $json = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if (!is_string($json) || file_put_contents($context->projectRoot . '/arranger.deploy.json', $json . "\n", LOCK_EX) === false) {
        fwrite(STDERR, "Could not write arranger.deploy.json.\n");
        return false;
    }
    return true;
};

$find_executable = static function (string $name): ?string {
    foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
        if ($directory === '') continue;
        $path = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $name;
        if (is_file($path) && is_executable($path)) return $path;
    }
    return null;
};

$validate_config = static function (array $config, $context) use ($find_executable): ?array {
    $source = $config['source'] ?? null;
    $destination = $config['destination'] ?? null;
    if (!is_array($source) || !is_array($destination)) {
        fwrite(STDERR, "arranger.deploy.json must define source and destination objects.\n");
        return null;
    }

    $source_path = $source['source-directory'] ?? null;
    if (!is_string($source_path) || $source_path === '') {
        fwrite(STDERR, "source.source-directory must be a non-empty path.\n");
        return null;
    }
    $source_path = str_starts_with($source_path, '/') ? $source_path : $context->projectRoot . '/' . $source_path;
    $source_directory = realpath($source_path);
    if ($source_directory === false || !is_dir($source_directory)) {
        fwrite(STDERR, "Deployment source directory does not exist: $source_path\n");
        return null;
    }

    $excludes = $source['exclude'] ?? [];
    if (!is_array($excludes)) {
        fwrite(STDERR, "source.exclude must be an array of rsync patterns.\n");
        return null;
    }
    foreach ($excludes as $pattern) {
        if (!is_string($pattern) || $pattern === '' || str_contains($pattern, "\0") || preg_match('~[\r\n]~', $pattern)) {
            fwrite(STDERR, "Every source.exclude entry must be a non-empty single-line string.\n");
            return null;
        }
    }

    $host = $destination['host'] ?? null;
    $user = $destination['user'] ?? null;
    $remote_directory = $destination['destination-directory'] ?? null;
    if (!is_string($host) || $host === '' || $host === 'your-server.example.com'
        || !is_string($user) || $user === '' || $user === 'your-user') {
        fwrite(STDERR, "Fill in destination.host and destination.user in arranger.deploy.json.\n");
        return null;
    }
    $valid_host = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
        || preg_match('~^[A-Za-z0-9][A-Za-z0-9.-]*$~', $host) === 1;
    if (!$valid_host || preg_match('~^[A-Za-z0-9._-]+$~', $user) !== 1) {
        fwrite(STDERR, "destination.host or destination.user contains unsupported characters.\n");
        return null;
    }
    if (!is_string($remote_directory) || preg_match('~^/[A-Za-z0-9._/-]+$~', $remote_directory) !== 1
        || preg_match('~(?:^|/)\.\.(?:/|$)~', $remote_directory) === 1) {
        fwrite(STDERR, "destination.destination-directory must be an absolute path without spaces or parent segments.\n");
        return null;
    }
    $transport = $destination['transport'] ?? 'ssh';
    if ($transport !== 'ssh') {
        fwrite(STDERR, "Only destination.transport=ssh is supported.\n");
        return null;
    }
    $port = $destination['port'] ?? 22;
    if (!is_int($port) || $port < 1 || $port > 65535) {
        fwrite(STDERR, "destination.port must be an integer between 1 and 65535.\n");
        return null;
    }
    $strict_host_key_checking = $destination['strict-host-key-checking'] ?? true;
    if (!is_bool($strict_host_key_checking)) {
        fwrite(STDERR, "destination.strict-host-key-checking must be a boolean.\n");
        return null;
    }

    $auth = $destination['auth'] ?? null;
    if (!is_array($auth)) {
        fwrite(STDERR, "destination.auth must define an authentication method.\n");
        return null;
    }
    $auth_method = $auth['method'] ?? null;
    if (!in_array($auth_method, ['private-key', 'password'], true)) {
        fwrite(STDERR, "destination.auth.method must be private-key or password.\n");
        return null;
    }

    $secret = null;
    $private_key_path = null;
    if ($auth_method === 'private-key') {
        $key_path = $auth['private-key-path'] ?? null;
        if (!is_string($key_path) || $key_path === '') {
            fwrite(STDERR, "destination.auth.private-key-path must be set for private-key authentication.\n");
            return null;
        }
        if (str_starts_with($key_path, '~/')) $key_path = (string) getenv('HOME') . substr($key_path, 1);
        $private_key_path = realpath($key_path);
        if ($private_key_path === false || !is_file($private_key_path) || !is_readable($private_key_path)) {
            fwrite(STDERR, "The configured SSH private key does not exist or cannot be read.\n");
            return null;
        }
        $passphrase_env = $auth['passphrase-env'] ?? null;
        if ($passphrase_env !== null) {
            if (!is_string($passphrase_env) || preg_match('~^[A-Z_][A-Z0-9_]*$~', $passphrase_env) !== 1) {
                fwrite(STDERR, "destination.auth.passphrase-env must be an environment variable name.\n");
                return null;
            }
            $secret = getenv($passphrase_env);
            if ($secret === false || $secret === '') $secret = null;
        }
    } else {
        $password_env = $auth['password-env'] ?? null;
        if (!is_string($password_env) || preg_match('~^[A-Z_][A-Z0-9_]*$~', $password_env) !== 1) {
            fwrite(STDERR, "destination.auth.password-env must name the password environment variable.\n");
            return null;
        }
        $secret = getenv($password_env);
        if ($secret === false || $secret === '') {
            fwrite(STDERR, "Set the configured password environment variable before deploying.\n");
            return null;
        }
    }

    foreach (['rsync', 'ssh'] as $executable) {
        if ($find_executable($executable) === null) {
            fwrite(STDERR, "Missing required executable: $executable.\n");
            return null;
        }
    }
    if ($secret !== null && $find_executable('sshpass') === null) {
        fwrite(STDERR, "The configured SSH secret requires the sshpass executable.\n");
        return null;
    }

    $actions = [];
    $has_local_actions = false;
    foreach (['source', 'destination'] as $section) {
        $section_actions = $config[$section]['actions'] ?? [];
        if (!is_array($section_actions)) {
            fwrite(STDERR, "$section.actions must be an object.\n");
            return null;
        }
        foreach (['before-deploy', 'after-deploy'] as $action_name) {
            $action = $section_actions[$action_name] ?? '';
            if (!is_string($action) || str_contains($action, "\0")) {
                fwrite(STDERR, "$section.actions.$action_name must be a string.\n");
                return null;
            }
            $actions[$section][$action_name] = trim($action);
            if ($section === 'source' && $actions[$section][$action_name] !== '') $has_local_actions = true;
        }
    }
    if ($has_local_actions && $find_executable('sh') === null) {
        fwrite(STDERR, "Missing required executable for source actions: sh.\n");
        return null;
    }

    return [
        'source_directory' => $source_directory,
        'excludes' => array_values($excludes),
        'destination' => [
            'host' => $host,
            'user' => $user,
            'directory' => $remote_directory,
            'port' => $port,
            'strict_host_key_checking' => $strict_host_key_checking,
            'auth_method' => $auth_method,
            'private_key_path' => $private_key_path,
            'secret' => $secret,
        ],
        'actions' => $actions,
    ];
};

$ssh_base_arguments = static function (array $deployment): array {
    $destination = $deployment['destination'];
    $arguments = ['ssh', '-F', '/dev/null', '-p', (string) $destination['port'], '-o', 'ConnectTimeout=15'];
    $arguments[] = '-o';
    $arguments[] = 'StrictHostKeyChecking=' . ($destination['strict_host_key_checking'] ? 'yes' : 'no');
    if ($destination['secret'] === null) {
        array_push($arguments, '-o', 'BatchMode=yes');
    }
    if (is_string($destination['private_key_path'])) array_push($arguments, '-i', $destination['private_key_path']);
    if ($destination['secret'] === null) return $arguments;
    $sshpass_arguments = ['sshpass', '-e'];
    if ($destination['auth_method'] === 'private-key') array_push($sshpass_arguments, '-P', 'Enter passphrase');
    return array_merge($sshpass_arguments, $arguments);
};

$ssh_arguments = static function (array $deployment, ?string $remote_command = null) use ($ssh_base_arguments): array {
    $destination = $deployment['destination'];
    $arguments = $ssh_base_arguments($deployment);
    $arguments[] = $destination['user'] . '@' . $destination['host'];
    if ($remote_command !== null) $arguments[] = $remote_command;
    return $arguments;
};

$run_process = static function (array $arguments, array $destination, $context, ?string $cwd = null): array {
    $previous_secret = getenv('SSHPASS');
    if ($destination['secret'] !== null) putenv('SSHPASS=' . $destination['secret']);
    try {
        return $context->run($arguments, $cwd);
    } finally {
        if ($previous_secret === false) putenv('SSHPASS');
        else putenv('SSHPASS=' . $previous_secret);
    }
};

$run_action = static function (string $action, string $label, array $deployment, $context, bool $remote) use ($ssh_arguments, $run_process): bool {
    if ($action === '') return true;
    $context->info($label);
    $command = $remote
        ? $ssh_arguments($deployment, $action)
        : ['sh', '-c', $action];
    [$status, $output, $error] = $remote
        ? $run_process($command, $deployment['destination'], $context, $context->projectRoot)
        : $context->run($command, $context->projectRoot);
    if ($output !== '') fwrite(STDOUT, $output . "\n");
    if ($error !== '') fwrite(STDERR, $error . "\n");
    return $status === 0;
};

return [
    'deploy:method' => [
        'description' => 'Choose private-key or password SSH authentication',
        'execute' => static function (array $arguments, $context) use ($ensure_config, $select_auth_method, $set_auth_method, $write_config): int {
            if (count($arguments) > 1) {
                fwrite(STDERR, "usage: deploy:method [private-key|password]\n");
                return 2;
            }
            if (!$arguments && (!function_exists('stream_isatty') || !stream_isatty(STDIN))) {
                fwrite(STDERR, "usage: deploy:method [private-key|password]\n");
                return 2;
            }
            $auth_method = $select_auth_method($arguments[0] ?? null);
            if ($auth_method === null) return 2;

            $config = $ensure_config($context, $auth_method);
            if ($config === null) return 1;
            $config = $set_auth_method($config, $auth_method);
            if ($config === null || !$write_config($context, $config)) return 1;
            $context->info("SSH authentication method set to $auth_method.");
            return 0;
        },
    ],
    'deploy:check' => [
        'description' => 'Validate source, SSH target, and deployment tools',
        'execute' => static function (array $arguments, $context) use ($prepare_config, $validate_config): int {
            $config = $prepare_config($context);
            if ($config === null) return 1;
            $deployment = $validate_config($config, $context);
            if ($deployment === null) return 1;
            $destination = $deployment['destination'];
            $context->info("Ready to sync {$deployment['source_directory']} to {$destination['user']}@{$destination['host']}:{$destination['directory']} over SSH.");
            return 0;
        },
    ],
    'deploy:push' => [
        'description' => 'Sync project files to the configured SSH destination',
        'execute' => static function (array $arguments, $context) use ($prepare_config, $validate_config, $ssh_base_arguments, $ssh_arguments, $run_process, $run_action): int {
            $config = $prepare_config($context);
            if ($config === null) return 1;
            $deployment = $validate_config($config, $context);
            if ($deployment === null) return 1;
            $destination = $deployment['destination'];
            $remote_host = str_contains($destination['host'], ':') ? '[' . $destination['host'] . ']' : $destination['host'];
            $target = $destination['user'] . '@' . $remote_host . ':' . rtrim($destination['directory'], '/') . '/';

            if (!$run_action($deployment['actions']['source']['before-deploy'], 'Running local before-deploy action...', $deployment, $context, false)) return 1;
            [$mkdir_status] = $run_process($ssh_arguments($deployment, 'mkdir -p -- ' . escapeshellarg($destination['directory'])), $destination, $context);
            if ($mkdir_status !== 0) return $mkdir_status;
            if (!$run_action($deployment['actions']['destination']['before-deploy'], 'Running remote before-deploy action...', $deployment, $context, true)) return 1;

            $command = ['rsync', '-az', '--no-owner', '--no-group', '--partial', '--info=progress2', '--stats', '--timeout=30', '--out-format=%i %n%L'];
            foreach ($deployment['excludes'] as $pattern) array_push($command, '--exclude', $pattern);
            $quoted_ssh_arguments = [];
            foreach ($ssh_base_arguments($deployment) as $ssh_argument) {
                $quoted_ssh_arguments[] = escapeshellarg($ssh_argument);
            }
            $ssh_command_string = implode(' ', $quoted_ssh_arguments);
            array_push($command, '-e', $ssh_command_string, rtrim($deployment['source_directory'], '/') . '/', $target);

            $context->info("Syncing files to {$destination['user']}@{$destination['host']}:{$destination['directory']}...");
            $status = 1;
            for ($attempt = 1; $attempt <= 3; $attempt++) {
                if ($attempt > 1) $context->info("Retrying rsync transfer ($attempt/3)...");
                [$status, $output, $error] = $run_process($command, $destination, $context, $context->projectRoot);
                if ($output !== '') fwrite(STDOUT, $output . "\n");
                if ($error !== '') fwrite(STDERR, $error . "\n");
                if ($status === 0) break;
                if ($attempt < 3) sleep(2);
            }
            if ($status !== 0) return $status;

            if (!$run_action($deployment['actions']['destination']['after-deploy'], 'Running remote after-deploy action...', $deployment, $context, true)) return 1;
            if (!$run_action($deployment['actions']['source']['after-deploy'], 'Running local after-deploy action...', $deployment, $context, false)) return 1;
            $context->info('Deployment completed.');
            return 0;
        },
    ],
];
