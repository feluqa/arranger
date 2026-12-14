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
$arranger = $projectRoot . DIRECTORY_SEPARATOR . 'arranger.php';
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
function test_psr4_manifest(string $base, string $manifestName, array $manifest): void
{
    global $arranger;
    $directory = $base . DIRECTORY_SEPARATOR . str_replace(['/', '.'], '-', $manifestName);
    make_directory($directory . '/src');
    file_put_contents(
        $directory . '/src/Hello.php',
        "<?php\ndeclare(strict_types=1);\nnamespace Demo;\nfinal class Hello { public static function message(): string { return 'hello'; } }\n"
    );
    file_put_contents($directory . '/' . $manifestName, json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

    [$status, $stdout, $stderr] = run_command([PHP_BINARY, $arranger, 'autoload'], $directory);
    check($status === 0, "$manifestName PSR-4 autoloader generation" . ($stderr !== '' ? ": $stderr" : ''));

    $phpCode = 'require "vendor/autoload.php"; echo base_path(), "\\n", \\Demo\\Hello::message();';
    [$status, $stdout, $stderr] = run_command([PHP_BINARY, '-r', $phpCode], $directory);
    $lines = preg_split('~\R~', trim($stdout)) ?: [];
    check($status === 0, "$manifestName PSR-4 class loading" . ($stderr !== '' ? ": $stderr" : ''));
    check(($lines[0] ?? '') === (realpath($directory) ?: $directory), "$manifestName base_path uses the project root");
    check(($lines[1] ?? '') === 'hello', "$manifestName resolves the PSR-4 class");
}

try {
    make_directory($temporaryRoot);

    [$status, $stdout, $stderr] = run_command([PHP_BINARY, $arranger, '--version'], $temporaryRoot);
    check($status === 0, 'version command exits successfully' . ($stderr !== '' ? ": $stderr" : ''));
    check(str_contains($stdout, 'PHP runtime'), 'version command reports PHP runtime');

    $autoload = ['autoload' => ['psr-4' => ['Demo\\' => 'src/']]];
    test_psr4_manifest($temporaryRoot, 'composer.json', $autoload);
    test_psr4_manifest($temporaryRoot, 'dependencies.php.json', $autoload);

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
        file_put_contents($archiveProject . '/phpunit.xml', '<phpunit/>');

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
        foreach (['art/banner.png', 'docs/guide.md', 'tests/check.php', '.github/workflows/check.yml', 'phpunit.xml'] as $excludedPath) {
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
