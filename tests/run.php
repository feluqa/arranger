<?php
declare(strict_types=1);

/**
 * Lightweight integration checks for Arranger;
 * Doesn't require PHPUnit or Composer.
 *
 * @since 0.1.0
 * @link https://github.com/feluqa/arranger
 */

$projectRoot = dirname(__DIR__);
$arranger = $projectRoot . DIRECTORY_SEPARATOR . 'arranger';
$temporaryRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'arranger-tests-' . bin2hex(random_bytes(6));
$passed = 0;

function check(bool $condition, string $message): void
{
    global $passed;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $passed++;
    fwrite(STDOUT, "[PASS] $message\n");
}

/** @return array{int, string, string} */
function run_command(array $command, string $workingDirectory): array
{
    $pipes = [];
    $process = proc_open(
        $command,
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        $workingDirectory
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start command: ' . implode(' ', $command));
    }

    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), is_string($stdout) ? $stdout : '', is_string($stderr) ? $stderr : ''];
}

function make_directory(string $path): void
{
    if (!is_dir($path) && !mkdir($path, 0777, true) && !is_dir($path)) {
        throw new RuntimeException("Could not create test directory: $path");
    }
}

function remove_tree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        unlink($path);
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
        remove_tree($path . DIRECTORY_SEPARATOR . $entry);
    }
    rmdir($path);
}

/** Verify root PSR-4 loading from either supported project manifest. */
function test_psr4_manifest(string $base, array $manifest): void
{
    global $arranger;
    $directory = $base . DIRECTORY_SEPARATOR . 'composer-project';
    make_directory($directory . '/src');
    file_put_contents(
        $directory . '/src/Hello.php',
        "<?php\ndeclare(strict_types=1);\nnamespace Demo;\nfinal class Hello { public static function message(): string { return 'hello'; } }\n"
    );
    file_put_contents($directory . '/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

    [$status, $stdout, $stderr] = run_command([PHP_BINARY, $arranger, 'autoload'], $directory);
    check($status === 0, 'composer.json PSR-4 autoloader generation' . ($stderr !== '' ? ": $stderr" : ''));

    $phpCode = 'require "vendor/autoload.php"; echo base_path(), "\\n", \\Demo\\Hello::message();';
    [$status, $stdout, $stderr] = run_command([PHP_BINARY, '-r', $phpCode], $directory);
    $lines = preg_split('~\R~', trim($stdout)) ?: [];
    check($status === 0, 'composer.json PSR-4 class loading' . ($stderr !== '' ? ": $stderr" : ''));
    check(($lines[0] ?? '') === (realpath($directory) ?: $directory), 'base_path uses the project root');
    check(($lines[1] ?? '') === 'hello', 'composer.json resolves the PSR-4 class');
    check(is_file($directory . '/vendor/.arranger/schemas/composer-schema.json'), 'install Composer schema assets into vendor/.arranger/schemas');
}

try {
    make_directory($temporaryRoot);

    [$status, $stdout, $stderr] = run_command([PHP_BINARY, $arranger, '--version'], $temporaryRoot);
    check($status === 0, 'version command exits successfully' . ($stderr !== '' ? ": $stderr" : ''));
    check(str_contains($stdout, 'PHP runtime'), 'version command reports PHP runtime');
    [$status, , $stderr] = run_command(['env', '-u', 'HOME', '-u', 'USERPROFILE', PHP_BINARY, $arranger, '--version'], $temporaryRoot);
    check($status === 0 && is_dir($temporaryRoot . '/.arranger/tmp'), 'use project userland temporary storage when no home cache is available' . ($stderr !== '' ? ": $stderr" : ''));

    $autoload = ['autoload' => ['psr-4' => ['Demo\\' => 'src/']]];
    test_psr4_manifest($temporaryRoot, $autoload);

    $contractProject = $temporaryRoot . '/contract-project';
    make_directory($contractProject . '/config');
    file_put_contents($contractProject . '/composer.json', '{}');
    file_put_contents($contractProject . '/local.php', '<?php');
    [$status, , $stderr] = run_command([PHP_BINARY, $arranger, 'add', 'local.php'], $contractProject);
    check($status === 0, 'add writes a Composer lockfile' . ($stderr !== '' ? ": $stderr" : ''));
    $lock = json_decode((string) file_get_contents($contractProject . '/composer.lock'), true);
    check(is_array($lock) && isset($lock['packages'], $lock['packages-dev'], $lock['platform'], $lock['content-hash']), 'composer.lock contains Composer lock fields');
    $extensionDirectory = $contractProject . '/vendor/.arranger/extensions/deploy';
    make_directory($extensionDirectory);
    file_put_contents($extensionDirectory . '/composer.json', json_encode(['type' => 'arranger-extension', 'extra' => ['arranger' => ['extension' => ['name' => 'deploy', 'entry' => 'extension.php']]]]));
    file_put_contents($extensionDirectory . '/extension.php', <<<'PHP'
<?php
declare(strict_types=1);
use Arranger\Extension\Command;
use Arranger\Extension\CommandInterface;
use Arranger\Extension\CommandRegistry;
use Arranger\Extension\Context;
use Arranger\Extension\ExtensionInterface;
return new class implements ExtensionInterface {
    public function register(CommandRegistry $registry, Context $context): void
    {
        $registry->add(new #[Command('deploy:check', 'Dynamic extension command')] class implements CommandInterface {
            public function execute(array $arguments, Context $context): int { echo "dynamic extension\n"; return 0; }
        });
    }
};
PHP);
    [$status, $autoloadOutput, $autoloadError] = run_command([PHP_BINARY, $arranger, 'autoload'], $contractProject);
    check($status === 0, 'generate application autoloader with an installed extension');
    check(!str_contains((string) file_get_contents($contractProject . '/vendor/autoload.php'), '.arranger/extensions/deploy'), 'extension entry is excluded from vendor autoload');
    [$status, $extensionOutput] = run_command([PHP_BINARY, $arranger, 'deploy:check'], $contractProject);
    check($status === 0 && str_contains($extensionOutput, 'dynamic extension'), 'load PHP-declared extension command on demand');
    [$status, $availableExtensions] = run_command([PHP_BINARY, $arranger, 'extensions', 'list'], $contractProject);
    check($status === 0 && str_contains($availableExtensions, 'deploy'), 'list bundled extensions');
    [$status, $installOutput, $installError] = run_command([PHP_BINARY, $arranger, 'extensions', 'add', 'deploy'], $contractProject);
    check($status === 0 && is_file($extensionDirectory . '/composer.json'), 'install bundled extension via Arranger' . ($installError !== '' ? ": $installError" : ''));
    $invalidProject = $temporaryRoot . '/invalid-manifest';
    make_directory($invalidProject);
    file_put_contents($invalidProject . '/composer.json', '{"name": 17}');
    [$status, , $schemaError] = run_command([PHP_BINARY, $arranger, 'autoload'], $invalidProject);
    check($status !== 0 && str_contains($schemaError, 'composer-schema.json'), 'reject a composer.json that fails the Composer schema');
    $composerLockProject = $temporaryRoot . '/composer-lock-fixture';
    make_directory($composerLockProject);
    file_put_contents($composerLockProject . '/composer.json', json_encode(['require' => ['demo/package' => '^1.0']]));
    file_put_contents($composerLockProject . '/composer.lock', json_encode([
        'content-hash' => str_repeat('a', 32),
        'packages' => [['name' => 'demo/package', 'version' => '1.2.0', 'type' => 'library', 'dist' => ['type' => 'zip', 'url' => 'https://example.invalid/demo.zip', 'reference' => str_repeat('b', 40)], 'require' => (object) [], 'replace' => (object) []]],
        'packages-dev' => [], 'aliases' => [], 'minimum-stability' => 'stable', 'stability-flags' => (object) [],
        'prefer-stable' => false, 'prefer-lowest' => false, 'platform' => (object) ['php' => '^8.3'],
        'platform-dev' => (object) [], 'platform-overrides' => (object) [], 'plugin-api-version' => '2.6.0',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    [$status, $lockedOutput, $lockError] = run_command([PHP_BINARY, $arranger, 'list'], $composerLockProject);
    check($status === 0 && str_contains($lockedOutput, 'demo/package') && str_contains($lockedOutput, '1.2.0'), 'read a Composer-generated lock package without Arranger metadata' . ($lockError !== '' ? ": $lockError" : ''));
    file_put_contents($composerLockProject . '/extra.php', '<?php');
    [$status, , $writeLockError] = run_command([PHP_BINARY, $arranger, 'add', 'extra.php'], $composerLockProject);
    $rewrittenLock = json_decode((string) file_get_contents($composerLockProject . '/composer.lock'));
    check($status === 0 && $rewrittenLock instanceof stdClass && ($rewrittenLock->packages[0]->replace ?? null) instanceof stdClass, 'rewrite lock package maps as Composer JSON objects' . ($writeLockError !== '' ? ": $writeLockError" : ''));
    $singleFileProject = $temporaryRoot . '/single-file-install';
    $singleFileVendor = $singleFileProject . '/vendor/.arranger';
    make_directory($singleFileProject);
    file_put_contents($singleFileProject . '/composer.json', '{}');
    copy($arranger, $singleFileProject . '/arranger');
    $schemaDirectory = $singleFileVendor . '/schemas';
    make_directory($schemaDirectory);
    foreach (['composer-lock-schema.json', 'composer-repository-schema.json', 'composer-schema.json'] as $schema) {
        copy($projectRoot . '/schemas/' . $schema, $schemaDirectory . '/' . $schema);
    }
    [$status, , $standaloneError] = run_command([PHP_BINARY, $singleFileProject . '/arranger', 'autoload'], $singleFileProject);
    check($status === 0 && !is_dir($singleFileProject . '/schemas'), 'run the single-file CLI with installer-provided schema assets' . ($standaloneError !== '' ? ": $standaloneError" : ''));

    $gitAvailable = run_command(['git', '--version'], $temporaryRoot)[0] === 0;
    if ($gitAvailable) {
        $attributeFile = $projectRoot . DIRECTORY_SEPARATOR . '.gitattributes';
        $attributes = file_get_contents($attributeFile);
        check(is_string($attributes), 'repository has a .gitattributes file');

        $archiveProject = $temporaryRoot . DIRECTORY_SEPARATOR . 'archive-project';
        foreach (['src', 'art', 'docs', 'tests', '.github/workflows'] as $path) {
            make_directory($archiveProject . DIRECTORY_SEPARATOR . $path);
        }
        file_put_contents($archiveProject . '/.gitattributes', $attributes);
        file_put_contents($archiveProject . '/src/app.php', '<?php');
        file_put_contents($archiveProject . '/art/banner.png', 'image');
        file_put_contents($archiveProject . '/docs/guide.md', 'docs');
        file_put_contents($archiveProject . '/tests/check.php', '<?php');
        file_put_contents($archiveProject . '/.github/workflows/check.yml', 'name: test');

        run_command(['git', 'init', '-q'], $archiveProject);
        run_command(['git', 'config', 'user.name', 'Arranger Tests'], $archiveProject);
        run_command(['git', 'config', 'user.email', 'arranger-tests@example.invalid'], $archiveProject);
        run_command(['git', 'add', '-A'], $archiveProject);
        [$status, $stdout, $stderr] = run_command(['git', 'commit', '-qm', 'fixture'], $archiveProject);
        check($status === 0, 'prepare .gitattributes archive fixture' . ($stderr !== '' ? ": $stderr" : ''));

        $archiveFile = $temporaryRoot . DIRECTORY_SEPARATOR . 'fixture.tar';
        [$status, $stdout, $stderr] = run_command(['git', 'archive', '--format=tar', '--output=' . $archiveFile, 'HEAD'], $archiveProject);
        check($status === 0, 'git archive accepts the .gitattributes fixture' . ($stderr !== '' ? ": $stderr" : ''));

        [$status, $archivePaths, $stderr] = run_command(['tar', '-tf', $archiveFile], $temporaryRoot);
        check($status === 0, 'list .gitattributes archive entries' . ($stderr !== '' ? ": $stderr" : ''));
        check(str_contains($archivePaths, 'src/app.php'), 'archive keeps application source');
        foreach (['art/banner.png', 'docs/guide.md', 'tests/check.php', '.github/workflows/check.yml'] as $excludedPath) {
            check(!str_contains($archivePaths, $excludedPath), ".gitattributes excludes $excludedPath from distribution archives");
        }
    } else {
        fwrite(STDOUT, "[SKIP] .gitattributes archive checks need Git\n");
    }

    fwrite(STDOUT, sprintf("\n%d checks passed.\n", $passed));
} catch (Throwable $error) {
    fwrite(STDERR, "[FAIL] " . $error->getMessage() . "\n");
    exit(1);
} finally {
    if (is_dir($temporaryRoot)) {
        remove_tree($temporaryRoot);
    }
}
