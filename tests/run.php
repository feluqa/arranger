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
putenv('ARRANGER_NO_UPDATE_CHECK=1');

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
    check($status === 0 && is_dir($temporaryRoot . '/vendor/.arranger/tmp'), 'use vendor/.arranger/tmp when no home cache is available' . ($stderr !== '' ? ": $stderr" : ''));
    [$status, , $createPromptError] = run_command([PHP_BINARY, $arranger, 'create-project', 'demo/template'], $temporaryRoot);
    check($status !== 0 && str_contains($createPromptError, 'needs confirmation or a directory'), 'require a target choice for non-interactive create-project');
    $updateInstall = $temporaryRoot . '/update-check-install';
    $fakeBin = $temporaryRoot . '/fake-bin';
    make_directory($updateInstall . '/config');
    make_directory($fakeBin);
    $updateArranger = $updateInstall . '/arranger';
    copy($arranger, $updateArranger);
    $updateSourceHash = hash_file('sha256', $updateArranger);
    file_put_contents($updateInstall . '/arranger.version.json', json_encode(['version' => '0.1.0', 'source_sha256' => $updateSourceHash]));
    $fakeCurl = $fakeBin . '/curl';
    $curlLog = $temporaryRoot . '/update-check-curl.log';
    file_put_contents($fakeCurl, "#!/bin/sh\nprintf x >> \"\$ARRANGER_TEST_CURL_LOG\"\nprintf '%s' '[{\"name\":\"v99.0.0\"}]'\n");
    chmod($fakeCurl, 0755);
    $updateCommand = ['env', '-u', 'ARRANGER_NO_UPDATE_CHECK', 'ARRANGER_TEST_CURL_LOG=' . $curlLog, 'PATH=' . $fakeBin . PATH_SEPARATOR . getenv('PATH'), PHP_BINARY, $updateArranger, '--version'];
    [$status, , $updateNotice] = run_command($updateCommand, $temporaryRoot);
    check($status === 0 && str_contains($updateNotice, 'Arranger v99.0.0 is available'), 'check for an Arranger update at launch');
    [$status, , $updateNotice] = run_command($updateCommand, $temporaryRoot);
    check($status === 0 && str_contains($updateNotice, 'Arranger v99.0.0 is available') && file_get_contents($curlLog) === 'x', 'reuse the cached update check during its 12-hour interval');

    $installerDirectory = $temporaryRoot . '/latest-installer-project';
    $installerBin = $temporaryRoot . '/latest-installer-bin';
    make_directory($installerDirectory);
    make_directory($installerBin);
    $installerCurl = $installerBin . '/curl';
    $installerUrlLog = $temporaryRoot . '/installer-urls.log';
    file_put_contents($installerCurl, <<<'SH'
#!/bin/sh
output=''
url=''
while [ "$#" -gt 0 ]; do
    case "$1" in
        -o) output=$2; shift 2 ;;
        --) shift; url=$1; shift ;;
        *) shift ;;
    esac
done
printf '%s\\n' "$url" >> "$ARRANGER_INSTALL_URL_LOG"
case "$url" in
    *api.github.com/repos/feluqa/arranger/tags*) printf '%s' '[{"name":"v9.8.7"},{"name":"v10.0.0-beta"}]' > "$output" ;;
    */refs/tags/v9.8.7/arranger) printf '%s\\n' '<?php' 'declare(strict_types=1);' 'const BASE_PATH = __DIR__;' > "$output" ;;
    */refs/tags/v9.8.7/schemas/*.json) printf '%s' '{}' > "$output" ;;
    *) printf 'Unexpected installer URL: %s\\n' "$url" >&2; exit 1 ;;
esac
SH
    );
    chmod($installerCurl, 0755);
    $installerCommand = ['env', 'ARRANGER_VERSION=main', 'ARRANGER_INSTALL_URL_LOG=' . $installerUrlLog, 'PATH=' . $installerBin . PATH_SEPARATOR . getenv('PATH'), 'sh', $projectRoot . '/install.sh'];
    [$status, $installerOutput, $installerError] = run_command($installerCommand, $installerDirectory);
    $installedMetadata = json_decode((string) @file_get_contents($installerDirectory . '/arranger.version.json'), true);
    $installerUrls = (string) @file_get_contents($installerUrlLog);
    check($status === 0 && ($installedMetadata['version'] ?? null) === 'v9.8.7' && str_contains($installerOutput, 'Arranger v9.8.7 installed'), 'installer resolves main to the latest stable tag' . ($installerError !== '' ? ": $installerError" : ''));
    check(!str_contains($installerUrls, 'refs/heads/main') && str_contains($installerUrls, 'refs/tags/v9.8.7'), 'installer only downloads Arranger source and schemas from the resolved tag');

    $retryProject = $temporaryRoot . '/metadata-retry-project';
    $retryBin = $temporaryRoot . '/retry-bin';
    make_directory($retryProject);
    make_directory($retryBin);
    file_put_contents($retryProject . '/composer.json', '{}');
    $retryCurl = $retryBin . '/curl';
    $retryCount = $temporaryRoot . '/metadata-retry-count';
    file_put_contents($retryCurl, "#!/bin/sh\nif [ \"\$1\" = '--version' ]; then printf '%s\\n' 'curl 8.0.0'; exit 0; fi\ncount=0\n[ -f \"\$ARRANGER_RETRY_COUNT\" ] && count=\$(cat \"\$ARRANGER_RETRY_COUNT\")\ncount=\$((count + 1))\nprintf '%s' \"\$count\" > \"\$ARRANGER_RETRY_COUNT\"\nif [ \"\$count\" -eq 1 ]; then exit 28; fi\noutput=''\nwhile [ \"\$#\" -gt 0 ]; do\n  if [ \"\$1\" = '--output' ]; then output=\"\$2\"; shift 2; else shift; fi\ndone\nprintf '%s' '{\"packages\":{\"demo/missing\":[]}}' > \"\$output\"\n");
    chmod($retryCurl, 0755);
    $retryCommand = ['env', 'ARRANGER_RETRY_COUNT=' . $retryCount, 'ARRANGER_REPO_URL=https://registry.example.test', 'PATH=' . $retryBin . PATH_SEPARATOR . getenv('PATH'), PHP_BINARY, $arranger, 'require', 'demo/missing'];
    [$status, $retryOutput, $retryError] = run_command($retryCommand, $retryProject);
    check($status !== 0 && str_contains($retryOutput, 'Retrying 1 metadata request') && file_get_contents($retryCount) === '2' && !str_contains($retryError, 'Cannot reach the package registry'), 'retry transient metadata failures before reporting a registry outage');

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
    file_put_contents($extensionDirectory . '/composer.json', json_encode(['name' => 'test/arranger-deploy', 'type' => 'arranger-extension', 'extra' => ['arranger' => ['extension' => ['entry' => 'extension.php']]]]));
    file_put_contents($extensionDirectory . '/extension.php', <<<'PHP'
<?php
declare(strict_types=1);
$run_check = static function (array $arguments, $context): int { echo "dynamic extension\n"; return 0; };
return [
    'demo:check' => ['description' => 'Dynamic extension command', 'execute' => $run_check],
];
PHP);
    [$status, $autoloadOutput, $autoloadError] = run_command([PHP_BINARY, $arranger, 'autoload'], $contractProject);
    check($status === 0, 'generate application autoloader with an installed extension');
    check(!str_contains((string) file_get_contents($contractProject . '/vendor/autoload.php'), '.arranger/extensions/deploy'), 'extension entry is excluded from vendor autoload');
    [$status, $extensionOutput] = run_command([PHP_BINARY, $arranger, 'demo:check'], $contractProject);
    check($status === 0 && str_contains($extensionOutput, 'dynamic extension'), 'load PHP-declared extension command on demand');
    [$status, $availableExtensions] = run_command([PHP_BINARY, $arranger, 'extensions', 'list'], $contractProject);
    check($status === 0 && str_contains($availableExtensions, 'deploy'), 'list bundled extensions');
    [$status, $extensionShell] = run_command([PHP_BINARY, $arranger, 'extensions', 'demo'], $contractProject);
    check($status === 0 && str_contains($extensionShell, 'check') && !str_contains($extensionShell, 'usage:'), 'open an extension command shell without requiring install syntax');
    [$status, $deployShell] = run_command([PHP_BINARY, $arranger, 'deploy'], $contractProject);
    check($status === 0 && str_contains($deployShell, 'Commands in deploy:') && str_contains($deployShell, 'method') && str_contains($deployShell, 'push'), 'open an extension shell by namespace');
    [$status, $deployColonShell] = run_command([PHP_BINARY, $arranger, 'deploy:'], $contractProject);
    check($status === 0 && str_contains($deployColonShell, 'Commands in deploy:') && str_contains($deployColonShell, 'check'), 'open an extension shell with a trailing namespace separator');
    [$status, $extensionMenu] = run_command([PHP_BINARY, $arranger, 'extensions'], $contractProject);
    check($status === 0 && str_contains($extensionMenu, 'list, add <name>'), 'show extension menu for non-interactive use');
    [$status, $installOutput, $installError] = run_command([PHP_BINARY, $arranger, 'extensions', 'add', 'deploy'], $contractProject);
    check($status === 0 && is_file($contractProject . '/vendor/.arranger/extensions/arranger-deploy/composer.json'), 'install bundled extension via Arranger' . ($installError !== '' ? ": $installError" : ''));

    $deployProject = $temporaryRoot . '/deploy-project';
    make_directory($deployProject);
    file_put_contents($deployProject . '/composer.json', '{}');
    file_put_contents($deployProject . '/.gitignore', "vendor/\n");
    [$status, $deployOutput, $deployError] = run_command([PHP_BINARY, $arranger, 'deploy:check'], $deployProject);
    $deployConfigPath = $deployProject . '/arranger.deploy.json';
    $deployConfig = json_decode((string) @file_get_contents($deployConfigPath), true);
    $deployGitignore = (string) @file_get_contents($deployProject . '/.gitignore');
    check($status !== 0 && is_array($deployConfig) && ($deployConfig['destination']['host'] ?? null) === 'your-server.example.com' && ($deployConfig['source']['source-directory'] ?? null) === '.' && in_array('arranger.deploy.json', $deployConfig['source']['exclude'] ?? [], true) && str_contains($deployOutput, 'Created arranger.deploy.json') && str_contains($deployError, 'Fill in destination.host'), 'deploy creates its SSH JSON placeholder configuration');
    check(str_contains($deployGitignore, "vendor/\n") && str_contains($deployGitignore, "/arranger.deploy.json\n"), 'deploy preserves .gitignore and ignores its private config');
    [$status] = run_command([PHP_BINARY, $arranger, 'deploy:method', 'password'], $deployProject);
    $passwordConfig = json_decode((string) file_get_contents($deployConfigPath), true);
    check($status === 0 && ($passwordConfig['destination']['auth']['method'] ?? null) === 'password' && ($passwordConfig['destination']['auth']['password-env'] ?? null) === 'DEPLOY_SSH_PASSWORD' && !isset($passwordConfig['destination']['auth']['private-key-path']), 'deploy:method switches to password authentication');
    [$status] = run_command([PHP_BINARY, $arranger, 'deploy:method', 'private-key'], $deployProject);
    $keyConfig = json_decode((string) file_get_contents($deployConfigPath), true);
    check($status === 0 && ($keyConfig['destination']['auth']['method'] ?? null) === 'private-key' && ($keyConfig['destination']['auth']['private-key-path'] ?? null) === '~/.ssh/id_ed25519' && !isset($keyConfig['destination']['auth']['password-env']), 'deploy:method switches back to private-key authentication');
    $fakeDeployBin = $temporaryRoot . '/fake-deploy-bin';
    make_directory($fakeDeployBin);
    $fakeSsh = $fakeDeployBin . '/ssh';
    file_put_contents($fakeSsh, "#!/bin/sh\nprintf '%s\\n' \"\$*\" >> \"\$DEPLOY_SSH_LOG\"\nexit 0\n");
    chmod($fakeSsh, 0755);
    $fakeRsync = $fakeDeployBin . '/rsync';
    file_put_contents($fakeRsync, "#!/bin/sh\nprintf '%s\\n' 'transfer-ran'\nexit 0\n");
    chmod($fakeRsync, 0755);
    $fakeSshpass = $fakeDeployBin . '/sshpass';
    file_put_contents($fakeSshpass, "#!/bin/sh\n[ \"\${SSHPASS:-}\" = 'deploy-test-secret' ] || exit 9\nexit 0\n");
    chmod($fakeSshpass, 0755);
    $deployKey = $deployProject . '/id_ed25519';
    file_put_contents($deployKey, 'test key');
    $deployConfig['destination']['host'] = 'deploy.example.test';
    $deployConfig['destination']['user'] = 'deployer';
    $deployConfig['destination']['auth']['private-key-path'] = $deployKey;
    $deployConfig['source']['actions']['before-deploy'] = 'printf before > local-before';
    $deployConfig['source']['actions']['after-deploy'] = 'printf after > local-after';
    $deployConfig['destination']['actions']['before-deploy'] = 'printf remote-before';
    $deployConfig['destination']['actions']['after-deploy'] = 'printf remote-after';
    file_put_contents($deployConfigPath, json_encode($deployConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    $sshLog = $temporaryRoot . '/deploy-ssh.log';
    $deployCommand = ['env', 'DEPLOY_SSH_LOG=' . $sshLog, 'PATH=' . $fakeDeployBin . PATH_SEPARATOR . getenv('PATH'), PHP_BINARY, $arranger];
    [$status, $deployOutput] = run_command([...$deployCommand, 'deploy:check'], $deployProject);
    check($status === 0 && str_contains($deployOutput, 'deployer@deploy.example.test'), 'deploy check reads arranger.deploy.json');
    check(substr_count((string) file_get_contents($deployProject . '/.gitignore'), '/arranger.deploy.json') === 1, 'deploy does not duplicate its .gitignore entry');
    [$status, $deployOutput] = run_command([...$deployCommand, 'deploy:push'], $deployProject);
    check($status === 0 && str_contains($deployOutput, 'transfer-ran') && str_contains($deployOutput, 'Deployment completed.'), 'deploy push performs the configured SSH sync');
    $sshLogContents = (string) file_get_contents($sshLog);
    check(is_file($deployProject . '/local-before') && is_file($deployProject . '/local-after') && str_contains($sshLogContents, 'printf remote-before') && str_contains($sshLogContents, 'printf remote-after'), 'deploy runs local and remote lifecycle actions');
    $deployConfig['destination']['auth'] = ['method' => 'password', 'password-env' => 'DEPLOY_TEST_PASSWORD'];
    file_put_contents($deployConfigPath, json_encode($deployConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    $passwordDeployCommand = ['env', 'DEPLOY_TEST_PASSWORD=deploy-test-secret', 'PATH=' . $fakeDeployBin . PATH_SEPARATOR . getenv('PATH'), PHP_BINARY, $arranger, 'deploy:push'];
    [$status, $deployOutput, $deployError] = run_command($passwordDeployCommand, $deployProject);
    check($status === 0 && str_contains($deployOutput, 'Deployment completed.') && !str_contains($deployOutput . $deployError, 'deploy-test-secret') && !str_contains((string) file_get_contents($deployConfigPath), 'deploy-test-secret'), 'deploy supports password-env without logging or persisting the password');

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
