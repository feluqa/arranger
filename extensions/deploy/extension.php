<?php
declare(strict_types=1);

$deployment_config = static function ($context): array {
    $file = $context->projectRoot . '/config/deploy.php';
    if (is_file($file)) {
        $config = require $file;
        return is_array($config) ? $config : [];
    }
    return (array) ($context->manifest()['extra']['arranger']['deploy'] ?? []);
};

return [
    'check' => [
        'name' => 'check',
        'description' => 'Check deployment target configuration',
        'execute' => static function (array $arguments, $context) use ($deployment_config): int {
            $config = $deployment_config($context);
            $host = $config['host'] ?? null;
            $user = $config['user'] ?? null;
            if (!is_string($host) || $host === '' || !is_string($user) || $user === '') {
                fwrite(STDERR, "Deployment target requires host and user in config/deploy.php or extra.arranger.deploy.\n");
                return 1;
            }
            $context->info("Deployment target configured: $user@$host");
            return 0;
        },
    ],
    'push' => [
        'name' => 'push',
        'description' => 'Run the configured deployment process',
        'execute' => static function (array $arguments, $context) use ($deployment_config): int {
            $config = $deployment_config($context);
            $host = $config['host'] ?? null;
            $user = $config['user'] ?? null;
            if (!is_string($host) || $host === '' || !is_string($user) || $user === '') {
                fwrite(STDERR, "Deployment target requires host and user in config/deploy.php or extra.arranger.deploy.\n");
                return 1;
            }
            $context->info("Deployment target configured: $user@$host");
            $command = $config['command'] ?? null;
            if (!is_array($command) || !$command) {
                $context->info('Deploy command is not configured; push skeleton is ready.');
                return 0;
            }
            [$status, $output, $error] = $context->run($command);
            if ($output !== '') echo $output . "\n";
            if ($error !== '') fwrite(STDERR, $error . "\n");
            return $status;
        },
    ],
];
