<?php
declare(strict_types=1);

$deployment_config = static function ($context): ?array {
    $config_path = $context->projectRoot . '/arranger.deploy.json';
    $gitignore_path = $context->projectRoot . '/.gitignore';
    $gitignore_entry = '/arranger.deploy.json';

    if (!is_file($config_path)) {
        $template = [
            'host' => 'your-server.example.com',
            'user' => 'your-user',
            'command' => [],
        ];
        $json = json_encode($template, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || file_put_contents($config_path, $json . "\n", LOCK_EX) === false) {
            fwrite(STDERR, "Could not create arranger.deploy.json.\n");
            return null;
        }
        $context->info('Created arranger.deploy.json with deployment placeholders.');
    }

    $gitignore = is_file($gitignore_path) ? file_get_contents($gitignore_path) : '';
    if (!is_string($gitignore)) {
        fwrite(STDERR, "Could not read .gitignore.\n");
        return null;
    }
    $entries = preg_split('~\R~', $gitignore) ?: [];
    if (!in_array($gitignore_entry, array_map('trim', $entries), true)) {
        $separator = $gitignore !== '' && !str_ends_with($gitignore, "\n") ? "\n" : '';
        if (file_put_contents($gitignore_path, $gitignore . $separator . $gitignore_entry . "\n", LOCK_EX) === false) {
            fwrite(STDERR, "Could not add arranger.deploy.json to .gitignore.\n");
            return null;
        }
        $context->info('Added arranger.deploy.json to .gitignore.');
    }

    $contents = file_get_contents($config_path);
    try {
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

$has_deployment_target = static function (array $config): bool {
    $host = $config['host'] ?? null;
    $user = $config['user'] ?? null;
    return is_string($host) && $host !== '' && $host !== 'your-server.example.com'
        && is_string($user) && $user !== '' && $user !== 'your-user';
};

return [
    'deploy:check' => [
        'description' => 'Check deployment target configuration',
        'execute' => static function (array $arguments, $context) use ($deployment_config, $has_deployment_target): int {
            $config = $deployment_config($context);
            if ($config === null) return 1;
            if (!$has_deployment_target($config)) {
                fwrite(STDERR, "Fill in host and user in arranger.deploy.json, then run deploy:check again.\n");
                return 1;
            }
            $context->info('Deployment target configured: ' . $config['user'] . '@' . $config['host']);
            return 0;
        },
    ],
    'deploy:push' => [
        'description' => 'Run the configured deployment process',
        'execute' => static function (array $arguments, $context) use ($deployment_config, $has_deployment_target): int {
            $config = $deployment_config($context);
            if ($config === null) return 1;
            if (!$has_deployment_target($config)) {
                fwrite(STDERR, "Fill in host and user in arranger.deploy.json, then run deploy:push again.\n");
                return 1;
            }
            $context->info('Deployment target configured: ' . $config['user'] . '@' . $config['host']);
            $command = $config['command'] ?? [];
            if (!is_array($command) || !$command) {
                $context->info('No deployment command is configured in arranger.deploy.json.');
                return 0;
            }
            foreach ($command as $argument) {
                if (!is_string($argument)) {
                    fwrite(STDERR, "The deployment command must be an array of strings.\n");
                    return 1;
                }
            }
            [$status, $output, $error] = $context->run($command);
            if ($output !== '') echo $output . "\n";
            if ($error !== '') fwrite(STDERR, $error . "\n");
            return $status;
        },
    ],
];
