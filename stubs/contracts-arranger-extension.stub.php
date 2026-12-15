<?php
declare(strict_types=1);

namespace Arranger\Extension;

use Attribute;
use Closure;

if (!class_exists(Command::class)) {
    #[Attribute(Attribute::TARGET_CLASS)]
    final class Command
    {
        public readonly string $name;

        public function __construct(public readonly string $usage, public readonly string $description, public readonly bool $supportsDev = false, public readonly bool $staged = false)
        {
            $this->name = strtok($usage, ' ') ?: $usage;
        }
    }
}

if (!interface_exists(CommandInterface::class)) {
    interface CommandInterface
    {
        public function execute(array $arguments, Context $context): int;
    }
}

if (!interface_exists(ExtensionInterface::class)) {
    interface ExtensionInterface
    {
        public function register(CommandRegistry $registry, Context $context): void;
    }
}


if (!class_exists(Context::class)) {
    final class Context
    {
        public function __construct(
            public readonly string $projectRoot,
            public readonly string $vendorPath,
            private readonly Closure $writeInfo,
            private readonly Closure $runProcess,
            private readonly Closure $readSetting,
            private readonly Closure $readManifest,
            public readonly bool $dev = false,
            public readonly ?string $temporaryDirectory = null,
        ) {}

        public function info(string $message): void { ($this->writeInfo)($message); }
        public function run(array $command, ?string $cwd = null): array { return ($this->runProcess)($command, $cwd ?? $this->projectRoot); }
        public function setting(string $name, mixed $default = null): mixed { return ($this->readSetting)($name, $default); }
        public function manifest(): array { return ($this->readManifest)(); }
    }
}

if (!class_exists(CommandRegistry::class)) {
    final class CommandRegistry
    {
        public function add(CommandInterface $command): void {}
        public function commands(): array { return []; }
        public function find(string $name): ?array { return null; }
    }
}
