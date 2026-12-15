<?php
declare(strict_types=1);

use Arranger\Extension\Command;
use Arranger\Extension\CommandInterface;
use Arranger\Extension\CommandRegistry;
use Arranger\Extension\Context;
use Arranger\Extension\ExtensionInterface;

#[Command('deploy:check', 'Check deployment target configuration')]
final class DeployCheckCommand implements CommandInterface
{
    public function execute(array $arguments, Context $context): int
    {
        $config = $this->config($context);
        $host = $config['host'] ?? null;
        $user = $config['user'] ?? null;
        if (!is_string($host) || $host === '' || !is_string($user) || $user === '') {
            fwrite(STDERR, "Deployment target requires host and user in config/deploy.php or extra.arranger.deploy.\n");
            return 1;
        }
        $context->info("Deployment target configured: $user@$host");
        return 0;
    }
    private function config(Context $context): array
    {
        $file = $context->projectRoot . '/config/deploy.php';
        if (is_file($file)) { $config = require $file; return is_array($config) ? $config : []; }
        return (array) ($context->manifest()['extra']['arranger']['deploy'] ?? []);
    }
}

#[Command('deploy:push', 'Run the configured deployment process')]
final class DeployPushCommand implements CommandInterface
{
    public function execute(array $arguments, Context $context): int
    {
        $target = (new DeployCheckCommand())->execute([], $context);
        if ($target !== 0) return $target;
        $config = $context->manifest()['extra']['arranger']['deploy'] ?? [];
        $file = $context->projectRoot . '/config/deploy.php';
        if (is_file($file)) $config = require $file;
        $command = is_array($config) ? ($config['command'] ?? null) : null;
        if (!is_array($command) || !$command) {
            $context->info('Deploy command is not configured; push skeleton is ready.');
            return 0;
        }
        [$status, $output, $error] = $context->run($command);
        if ($output !== '') echo $output . "\n";
        if ($error !== '') fwrite(STDERR, $error . "\n");
        return $status;
    }
}

return new class implements ExtensionInterface {
    public function register(CommandRegistry $registry, Context $context): void
    {
        $registry->add(new DeployCheckCommand());
        $registry->add(new DeployPushCommand());
    }
};
