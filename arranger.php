#!/usr/bin/env php
<?php
declare(strict_types=1);

const BASE_PATH = __DIR__;
define('ARRANGER_START', hrtime(true));
define('DEPENDENCIES_START', ARRANGER_START);
$GLOBALS['arranger_profile'] = in_array('--profile', $argv, true) || getenv('ARRANGER_PROFILE') === '1';
register_shutdown_function(static function (): void {
    $end = hrtime(true);
    define('ARRANGER_END', $end);
    define('DEPENDENCIES_END', $end);
    if (!empty($GLOBALS['arranger_profile'])) {
        fwrite(STDERR, sprintf("[PROFILE] total: %.3f ms\n", ($end - ARRANGER_START) / 1_000_000));
    }
});

/* ---------------------------------------------------------------- output */
$GLOBALS['tty'] = stream_isatty(STDOUT) && !getenv('NO_COLOR') && getenv('CLICOLOR') !== '0';
function c(string $code, string $s): string { return $GLOBALS['tty'] ? "\033[{$code}m$s\033[0m" : $s; }
function info(string $m): void { echo c('34', '[INFO]') . " $m\n"; }
function ok(string $m): void   { echo c('32', '[OK]') . "   $m\n"; }
function warn(string $m): void { fwrite(STDERR, c('33', '[WARN]') . " $m\n"); }
function fail(string $m, int $code = 1): never { fwrite(STDERR, c('1;31', 'Error:') . " $m\n"); exit($code); }

/* ---------------------------------------------------------------- system */
/** @throws \ValueError */
function sh(array $cmd, ?string $cwd = null, bool $quiet = false): array {
    $tmp = tempnam(sys_get_temp_dir(), 'arranger');
    if ($tmp === false) fail('cannot create a temporary file');
    $p = proc_open($cmd, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $tmp, 'w']], $pipes, $cwd);
    if (!is_resource($p)) { unlink($tmp); fail("cannot run {$cmd[0]}"); }
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $code = proc_close($p);
    $err = trim((string) file_get_contents($tmp));
    unlink($tmp);
    if ($code !== 0 && !$quiet && $err !== '') warn($err);
    return [$code, trim((string) $out)];
}

function has(string $bin): bool {
    foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $d) if (is_executable("$d/$bin")) return true;
    return false;
}

function supports_parallel_curl(): bool {
    static $supported = null;
    if ($supported !== null) return $supported;
    if (!has('curl')) return $supported = false;
    [, $version] = sh(['curl', '--version'], null, true);
    preg_match('~curl (\d+\.\d+\.\d+)~', $version, $match);
    return $supported = isset($match[1]) && version_compare($match[1], '7.66.0', '>=');
}

/**
 * Resolves the version from the checked-out Git source or verified release metadata.
 *
 * Standalone updates store a tag beside the script and bind it to the source hash.
 * Editable source trees report their commit and whether arranger.php is modified.
 *
 * @since 0.1.0
 * @link https://github.com/feluqa/arranger/tags
 */
function arranger_version(): string {
    $sourceFile = BASE_PATH . '/arranger.php';
    $sourceHash = is_file($sourceFile) ? hash_file('sha256', $sourceFile) : false;
    $versionFile = BASE_PATH . '/arranger.version.json';
    if (is_string($sourceHash) && is_file($versionFile)) {
        $installed = json_decode((string) @file_get_contents($versionFile), true);
        if (is_array($installed)
            && is_string($installed['version'] ?? null)
            && hash_equals((string) ($installed['source_sha256'] ?? ''), $sourceHash)) {
            return $installed['version'];
        }
        if (is_array($installed) && is_string($installed['version'] ?? null)) {
            return $installed['version'] . '+modified';
        }
    }

    if (has('git')) {
        [$tagStatus, $tag] = sh(['git', '-C', BASE_PATH, 'describe', '--tags', '--exact-match', 'HEAD'], null, true);
        [$commitStatus, $commit] = sh(['git', '-C', BASE_PATH, 'rev-parse', '--short=12', 'HEAD'], null, true);
        [$dirtyStatus, $dirty] = sh(['git', '-C', BASE_PATH, 'status', '--porcelain', '--', 'arranger.php'], null, true);
        $suffix = $dirtyStatus === 0 && $dirty !== '' ? '+modified' : '';
        if ($tagStatus === 0 && $tag !== '') return $tag . $suffix;
        if ($commitStatus === 0 && $commit !== '') return 'dev-' . $commit . $suffix;
    }

    return 'source-' . (is_string($sourceHash) ? substr($sourceHash, 0, 12) : 'unknown');
}

function fetch(string $url, ?string $to = null): ?string {
    $ua = setting('user_agent', 'ARRANGER_USER_AGENT', 'Arranger (+https://github.com/feluqa/arranger)');
    $token = getenv('GITHUB_TOKEN');
    $auth = $token && parse_url($url, PHP_URL_HOST) === 'api.github.com' ? "Authorization: Bearer $token" : null;
    if (has('curl')) {
        $cmd = ['curl', '-fsSL', '--connect-timeout', '4', '--max-time', '12', '--retry', '0', '-A', $ua];
        if ($auth) array_push($cmd, '-H', $auth);
        if ($to) array_push($cmd, '-o', $to);
    } elseif (has('wget')) {
        $cmd = ['wget', '-q', '--timeout=12', '--tries=1', '-U', $ua, '-O', $to ?? '-'];
        if ($auth) $cmd[] = "--header=$auth";
    } else {
        fail('neither curl nor wget is available');
    }
    array_push($cmd, '--', $url);
    [$code, $out] = sh($cmd);
    return $code === 0 ? $out : null;
}

function rrm(string $path): void {
    if (is_link($path) || is_file($path)) { @unlink($path); return; }
    if (!is_dir($path)) return;
    $entries = scandir($path);
    if ($entries === false) return;
    foreach (array_diff($entries, ['.', '..']) as $e) rrm("$path/$e");
    @rmdir($path);
}

function read_json(string $file): array {
    if (!is_file($file)) return [];
    $d = json_decode((string) file_get_contents($file), true);
    if (!is_array($d)) fail("invalid JSON in $file: " . json_last_error_msg());
    return $d;
}

function write_file(string $file, string $content): void {
    $tmp = "$file.tmp";
    if (file_put_contents($tmp, $content) === false || !rename($tmp, $file)) fail("cannot write $file");
}

function write_json(string $file, array $data): void {
    write_file($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
}

/**
 * Returns the sole canonical name for Arranger's project manifest.
 * Legacy manifest names are intentionally not read or written.
 *
 * @since 0.1.0
 */
function dependency_file(?string $directory = null): string {
    return $directory === null ? 'dependencies.php.json' : rtrim($directory, '/') . '/dependencies.php.json';
}

/**
 * Builds a default Composer constraint from the PHP runtime running Arranger.
 *
 * @link https://getcomposer.org/doc/04-schema.md#require
 */
function runtime_php_constraint(): string {
    return '^' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
}

final class ConfigGenerator {
    public static function write(string $file): void {
        $defaults = [
            'repository_url' => 'https://repo.packagist.org',
            'user_agent' => 'Arranger (+https://github.com/feluqa/arranger)',
            'metadata_ttl' => 3600,
            'store_source_code' => false,
            'download_sub_dependencies' => false,
            'security_check' => true,
            'security_allow_unlisted' => false,
        ];
        $content = "<?php\ndeclare(strict_types=1);\n\n// Arranger settings. Environment variables override these values.\n// Keep GitHub credentials in GITHUB_TOKEN; never put secrets in this file.\nreturn " . var_export($defaults, true) . ";\n";
        write_file($file, $content);
    }
}

final class ComposerConfig {
    public static function get(string $key, mixed $default = null): mixed {
        $config = read_json('composer.json')['config'] ?? [];
        return is_array($config) && array_key_exists($key, $config) ? $config[$key] : $default;
    }
}

/**
 * Keeps project-scoped package metadata and optional source copies in userland.
 *
 * @since 0.1.0
 * @link https://packagist.org/apidoc
 */
final class ArrangerCache {
    private static ?string $root = null;
    private static ?string $metadataFile = null;
    private static ?array $metadata = null;

    public static function metadata(string $key): ?string {
        $all = self::metadataEntries();
        $entry = $all[$key] ?? null;
        $ttl = settings()['metadata_ttl'] ?? 3600;
        if (!is_array($entry) || !is_int($entry['time'] ?? null) || !is_string($entry['body'] ?? null)) return null;
        if (is_numeric($ttl) && $ttl > 0 && $entry['time'] + (int) $ttl < time()) return null;
        return $entry['body'];
    }

    public static function rememberMetadata(string $key, string $body): void {
        $all = self::metadataEntries();
        $all[$key] = ['time' => time(), 'body' => $body];
        self::$metadata = $all;
        $file = self::metadataFile();
        $json = json_encode($all, JSON_UNESCAPED_SLASHES);
        $temporary = $file . '.tmp-' . getmypid();
        if ($json === false || @file_put_contents($temporary, $json, LOCK_EX) === false || !@rename($temporary, $file)) {
            @unlink($temporary);
            warn("metadata cache could not be written: $file");
        }
    }

    public static function metadataLocation(): string {
        return self::metadataFile();
    }

    public static function sourcePath(string $name, string $reference): ?string {
        $root = self::userRoot();
        if ($root === null) return null;
        $path = $root . '/sources/' . hash('sha256', "$name\0$reference");
        return is_dir($path) ? $path : null;
    }

    public static function sourceLocation(): ?string {
        $root = self::userRoot();
        return $root === null ? null : "$root/sources";
    }

    public static function saveSource(string $name, string $reference, string $source): void {
        $root = self::userRoot();
        if ($root === null) {
            warn('source cache disabled: user cache directory is not writable');
            return;
        }
        $target = $root . '/sources/' . hash('sha256', "$name\0$reference");
        if (is_dir($target)) return;
        if (!is_dir(dirname($target)) && !@mkdir(dirname($target), 0777, true) && !is_dir(dirname($target))) {
            warn("source cache could not be created: " . dirname($target));
            return;
        }
        $temporary = $target . '.tmp-' . getmypid();
        copy_tree($source, $temporary);
        if (!@rename($temporary, $target)) {
            if (!is_dir($target)) warn("source cache could not be stored: $target");
            rrm($temporary);
        }
    }

    private static function metadataEntries(): array {
        if (self::$metadata !== null) return self::$metadata;
        $file = self::metadataFile();
        $decoded = is_file($file) ? json_decode((string) @file_get_contents($file), true) : [];
        self::$metadata = is_array($decoded) ? $decoded : [];
        return self::$metadata;
    }

    private static function metadataFile(): string {
        if (self::$metadataFile !== null) return self::$metadataFile;
        $root = self::userRoot();
        if ($root !== null) return self::$metadataFile = "$root/metadata.json";
        return self::$metadataFile = getcwd() . '/arranger.metadatas';
    }

    private static function userRoot(): ?string {
        if (self::$root !== null) return self::$root !== '' ? self::$root : null;
        $home = getenv('HOME') ?: getenv('USERPROFILE');
        if (!$home) return self::$root = '';
        $project = realpath(getcwd()) ?: getcwd();
        $root = rtrim($home, '/\\') . '/.feluqa/php-arranger/' . hash('sha256', $project);
        if (!is_dir($root) && !@mkdir($root, 0777, true) && !is_dir($root)) return self::$root = '';
        if (!is_writable($root)) return self::$root = '';
        return self::$root = $root;
    }
}

function copy_tree(string $source, string $target): void {
    if (!is_dir($target) && !mkdir($target, 0777, true) && !is_dir($target)) fail("cannot create directory: $target");
    $entries = scandir($source);
    if ($entries === false) fail("cannot read directory: $source");
    foreach (array_diff($entries, ['.', '..']) as $entry) {
        $from = "$source/$entry";
        $to = "$target/$entry";
        if (is_link($from)) {
            if (!symlink((string) readlink($from), $to)) fail("cannot copy symlink: $from");
        } elseif (is_dir($from)) {
            copy_tree($from, $to);
        } elseif (!copy($from, $to)) {
            fail("cannot copy file: $from");
        }
    }
}

function project_paths(): array {
    $configured = read_json(dependency_file())['paths'] ?? [];
    if (!is_array($configured)) $configured = [];
    return array_replace([
        'storage' => 'storage',
        'tmp' => 'storage/tmp',
        'cache' => 'storage/cache',
        'logs' => 'storage/logs',
        'config' => 'config',
    ], $configured);
}

function settings(): array {
    static $settings = null;
    if (is_array($settings)) return $settings;

    $file = BASE_PATH . '/config/arranger.php';
    if (!is_file($file)) {
        $directory = dirname($file);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            fail("cannot create configuration directory: $directory");
        }
        ConfigGenerator::write($file);
        info("Created configuration: $file");
    }

    $loaded = require $file;
    if (!is_array($loaded)) fail("configuration must return an array: $file");
    $settings = $loaded;
    return $settings;
}

function setting(string $name, string $environment, string $default): string {
    $value = getenv($environment);
    if ($value !== false) return $value;
    $configured = $name === 'vendor_dir' ? ComposerConfig::get('vendor-dir') : null;
    if ($configured === null) $configured = settings()[$name] ?? null;
    if ($configured === null) $configured = $default;
    return is_string($configured) ? $configured : $default;
}

function keys_of(array $values): array {
    $keys = [];
    foreach ($values as $key => $_) $keys[] = $key;
    return $keys;
}

/* Package names become directories that we delete: never trust them. */
function check_name(string $n): string {
    $n = strtolower($n);
    if (!preg_match('~^[a-z0-9]([a-z0-9_.-]*[a-z0-9])?/[a-z0-9]([a-z0-9_.-]*[a-z0-9])?$~D', $n)) fail("invalid package name: $n", 2);
    return $n;
}

/* ---------------------------------------------------------------- versions */
function is_git(string $spec): bool { return (bool) preg_match('~^(github:|gitlab:|bitbucket:|https?://|ssh://|git://|file://|git@)~', $spec); }

function norm(string $v): string {
    $v = ltrim(trim($v), 'vV');
    $versionParts = explode('-', $v, 2);
    if (!is_array($versionParts)) $versionParts = [];
    $n = (string) ($versionParts[0] ?? '0');
    $suffix = $versionParts[1] ?? null;
    $parts = explode('.', $n);
    if (!is_array($parts)) $parts = [];
    while (count($parts) < 4) $parts[] = '0';
    return implode('.', array_slice($parts, 0, 4)) . ($suffix !== null ? "-$suffix" : '');
}

function bump(string $v, int $i): string {
    $p = [];
    $versionParts = explode('-', $v);
    if (!is_array($versionParts)) $versionParts = [];
    $number = (string) ($versionParts[0] ?? '0');
    $numberParts = explode('.', $number);
    if (!is_array($numberParts)) $numberParts = [];
    foreach ($numberParts as $part) $p[] = (int) $part;
    $p[$i]++;
    for ($j = $i + 1; $j < 4; $j++) $p[$j] = 0;
    return implode('.', $p) . '-dev';
}

function match_atom(string $v, string $a): bool {
    $a = preg_replace('~@\w+$~', '', $a);
    if ($a === '' || $a === '*') return true;
    if (str_starts_with($a, 'dev-') || str_starts_with($v, 'dev-')) return $v === preg_replace('~#.*$~', '', $a);
    if (!preg_match('#^(\^|~|>=|<=|!=|<>|==|>|<|=)?v?(.+)$#i', $a, $m)) return false;
    [, $op, $ver] = $m;
    $versionParts = explode('-', $ver);
    if (!is_array($versionParts)) $versionParts = [];
    $segments = explode('.', (string) ($versionParts[0] ?? '0'));
    if (!is_array($segments)) $segments = [];
    $count = count($segments);

    if (preg_match('~(^|\.)[x*](\.|$)~i', $ver)) {
        $base = [];
        foreach ($segments as $s) { if (!ctype_digit($s)) break; $base[] = $s; }
        if (!$base) return true;
        $low = norm(implode('.', $base));
        return version_compare($v, "$low-dev", '>=') && version_compare($v, bump($low, count($base) - 1), '<');
    }

    $n = norm($ver);
    $stable = !str_contains($n, '-');
    $low = $stable ? "$n-dev" : $n;
    switch ($op) {
        case '^':
            $i = 0;
            while ($i < $count - 1 && (int) $segments[$i] === 0) $i++;
            return version_compare($v, $low, '>=') && version_compare($v, bump($n, $i), '<');
        case '~':
            return version_compare($v, $low, '>=') && version_compare($v, bump($n, max(0, $count - 2)), '<');
        case '>=': return version_compare($v, $low, '>=');
        case '<':  return version_compare($v, $low, '<');
        case '>':  return version_compare($v, $n, '>');
        case '<=': return version_compare($v, $n, '<=');
        case '!=': case '<>': return !version_compare($v, $n, '==');
        default:   return version_compare($v, $n, '==');
    }
}

function satisfies(string $v, string $constraint): bool {
    foreach (preg_split('~\s*\|\|?\s*~', trim($constraint)) as $or) {
        $or = preg_replace('~\s+as\s+\S+~', '', $or);
        if (preg_match('~^(\S+)\s+-\s+(\S+)$~', $or, $m)) {
            $high = count(explode('.', $m[2])) >= 3 ? match_atom($v, "<={$m[2]}")
                  : version_compare($v, bump(norm($m[2]), count(explode('.', $m[2])) - 1), '<');
            if ($high && match_atom($v, ">={$m[1]}")) return true;
            continue;
        }
        $or = preg_replace('#(\^|~|>=|<=|!=|<>|==|>|<|=)\s+#', '$1', $or);
        $all = true;
        foreach (preg_split('~[\s,]+~', $or, -1, PREG_SPLIT_NO_EMPTY) as $atom) {
            if (!match_atom($v, $atom)) { $all = false; break; }
        }
        if ($all) return true;
    }
    return false;
}

const RANK = ['dev' => 0, 'alpha' => 1, 'beta' => 2, 'rc' => 3, 'stable' => 4];

function stability(string $v): string {
    if (str_starts_with($v, 'dev-') || str_ends_with($v, '-dev')) return 'dev';
    if (preg_match('~-(alpha|beta|rc|a|b)[.\d]*$~i', $v, $m)) return ['a' => 'alpha', 'b' => 'beta'][strtolower($m[1])] ?? strtolower($m[1]);
    return 'stable';
}

function platform(string $name): bool { return (bool) preg_match('~^(php(-.*)?|hhvm|ext-.*|lib-.*|composer(-.*)?)$~', $name); }

function validate_platform_requirement(string $name, string $constraint): void {
    if ($name === 'php') {
        if (!satisfies(norm(PHP_VERSION), $constraint)) {
            fail("PHP " . PHP_VERSION . " does not satisfy the requested constraint '$constraint'.");
        }
        return;
    }

    if (str_starts_with($name, 'ext-')) {
        $extension = substr($name, 4);
        if (!extension_loaded($extension)) fail("required PHP extension '$extension' is not loaded.");
        $version = phpversion($extension);
        if ($constraint !== '*' && is_string($version) && $version !== '' && !satisfies(norm($version), $constraint)) {
            fail("PHP extension '$extension' version $version does not satisfy '$constraint'.");
        }
        return;
    }

    if ($name === 'hhvm' && !defined('HHVM_VERSION')) fail('HHVM is not running.');
    if (str_starts_with($name, 'lib-') || str_starts_with($name, 'composer')) {
        warn("cannot verify platform version for '$name'; recording the requirement without a version check");
    }
}

/* ---------------------------------------------------------------- sources */
function metadata(string $name, bool $includeDev = false): array {
    static $cache = [];
    $cacheKey = $name . ($includeDev ? '|dev' : '|stable');
    if (isset($cache[$cacheKey])) return $cache[$cacheKey];
    $repo = rtrim(setting('repository_url', 'ARRANGER_REPO_URL', 'https://repo.packagist.org'), '/');
    $out = [];
    $suffixes = $includeDev ? ['', '~dev'] : [''];
    foreach ($suffixes as $suffix) {
        $key = "$name$suffix";
        $raw = ArrangerCache::metadata($key);
        if ($raw === null) {
            info("Querying Packagist metadata for $key...");
            $raw = fetch("$repo/p2/$key.json");
            if ($raw !== null) ArrangerCache::rememberMetadata($key, $raw);
        }
        if ($raw === null) continue;
        $current = [];
        // p2 format is "minified": each entry only holds what differs from the previous one.
        foreach (json_decode($raw, true)['packages'][$name] ?? [] as $diff) {
            foreach ($diff as $k => $val) {
                if ($val === '__unset') unset($current[$k]); else $current[$k] = $val;
            }
            $out[] = $current;
        }
    }
    return $cache[$cacheKey] = $out;
}

/**
 * Rejects selected package versions that match a Packagist security advisory.
 *
 * The advisory response is cached using the project's metadata TTL. Unlisted
 * packages require an interactive trust decision or explicit configuration.
 *
 * @since 0.1.0
 * @link https://packagist.org/apidoc#list-security-advisories
 */
function audit_security(array $packages): void {
    if ((settings()['security_check'] ?? true) !== true || !$packages) return;

    $names = array_keys($packages);
    sort($names);
    $violations = [];
    $unlistedCount = 0;
    foreach (array_chunk($names, 50) as $chunk) {
        $cacheKey = 'security-advisories:' . hash('sha256', implode("\0", $chunk));
        $body = ArrangerCache::metadata($cacheKey);
        if ($body === null) {
            $query = implode('&', array_map(static fn(string $name): string => 'packages%5B%5D=' . rawurlencode($name), $chunk));
            $url = 'https://packagist.org/api/security-advisories/?' . $query;
            info('Checking Packagist security advisories for ' . count($chunk) . ' package(s)...');
            $body = fetch($url);
            if ($body === null) fail("security check failed: Packagist advisory feed is unavailable. Retry later or set security_check to false in config/arranger.php");
            ArrangerCache::rememberMetadata($cacheKey, $body);
        } else {
            info('Using cached Packagist security advisories for ' . count($chunk) . ' package(s)...');
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded) || !is_array($decoded['advisories'] ?? null)) {
            fail('security check failed: Packagist returned invalid advisory data');
        }
        $unlisted = [];
        foreach ($chunk as $name) {
            if (!array_key_exists($name, $decoded['advisories'])) $unlisted[] = $name;
        }
        $unlistedCount += count($unlisted);
        confirm_unlisted_packages($unlisted, $packages);
        foreach ($decoded['advisories'] as $name => $advisories) {
            if (!isset($packages[$name]) || !is_array($advisories)) continue;
            $version = (string) ($packages[$name]['version'] ?? '');
            // Packagist versions commonly include a leading "v"; normalize before
            // comparing so an advisory ending at 13.46.0 does not include 13.46.0.
            $versionForCheck = str_starts_with($version, 'dev-') ? $version : norm($version);
            foreach ($advisories as $advisory) {
                if (!is_array($advisory)) continue;
                $constraints = $advisory['affectedVersions'] ?? [];
                if (is_string($constraints)) $constraints = [$constraints];
                if (!is_array($constraints)) continue;
                foreach ($constraints as $constraint) {
                    if (!is_string($constraint) || !satisfies($versionForCheck, $constraint)) continue;
                    $id = safe_terminal_text((string) ($advisory['advisoryId'] ?? $advisory['cve'] ?? $advisory['remoteId'] ?? 'security advisory'));
                    $title = safe_terminal_text((string) ($advisory['title'] ?? 'Vulnerable package version'));
                    $link = safe_terminal_text((string) ($advisory['link'] ?? 'https://packagist.org/security-advisories/'));
                    $safeVersion = safe_terminal_text($version);
                    $safeConstraint = safe_terminal_text($constraint);
                    $violations[] = "$name $safeVersion matches $safeConstraint — $id: $title ($link)";
                    break;
                }
            }
        }
    }
    if ($violations) fail("security advisories block this operation:\n - " . implode("\n - ", $violations));
    $result = $unlistedCount > 0
        ? 'No listed vulnerabilities found; unlisted package sources were explicitly trusted'
        : 'Security check passed: no known affected versions';
    ok($result);
}

/**
 * Asks before proceeding when Packagist has no advisory data for a package.
 *
 * @since 0.1.0
 * @link https://packagist.org/apidoc#list-security-advisories
 */
function confirm_unlisted_packages(array $names, array $packages): void {
    if (!$names) return;

    if ((settings()['security_allow_unlisted'] ?? false) === true) {
        foreach ($names as $name) {
            warn("Packagist has no advisory data for $name; allowed by security_allow_unlisted");
        }
        return;
    }

    if (!stream_isatty(STDIN) || !stream_isatty(STDOUT)) {
        fail('Packagist has no advisory data for ' . implode(', ', $names) . '. Review the source in an interactive terminal, or set security_allow_unlisted to true in config/arranger.php');
    }

    warn('Packagist has no advisory records for these packages; Arranger cannot confirm they are safe:');
    foreach ($names as $name) {
        $package = $packages[$name] ?? [];
        $source = $package['spec'] ?? $package['url'] ?? 'source URL unavailable';
        $reference = $package['reference'] ?? $package['version'] ?? 'unknown';
        fwrite(STDERR, '  - ' . safe_terminal_text($name) . "\n");
        fwrite(STDERR, '    Source: ' . safe_terminal_text((string) $source) . "\n");
        fwrite(STDERR, '    Revision: ' . safe_terminal_text((string) $reference) . "\n");
    }
    fwrite(STDERR, "Risks:\n");
    fwrite(STDERR, "  - The package may have vulnerabilities that are not listed by Packagist.\n");
    fwrite(STDERR, "  - Its source may be malicious or compromised; autoloaded PHP files can execute in your application.\n");
    fwrite(STDERR, "Review the source and revision before trusting it. Continue? [y/N] ");

    $answer = fgets(STDIN);
    if (!is_string($answer) || !in_array(strtolower(trim($answer)), ['y', 'yes'], true)) {
        fail('installation cancelled because the unlisted package source was not trusted');
    }
}

/** Removes control characters from remote text before printing it in a terminal. */
function safe_terminal_text(string $text): string {
    return trim((string) preg_replace('~[\x00-\x1F\x7F]~u', ' ', $text));
}

function git_url(string $spec): array {
    $specParts = explode('#', $spec, 2);
    $url = (string) ($specParts[0] ?? $spec);
    $ref = (string) ($specParts[1] ?? 'HEAD');
    $url = preg_replace(['~^github:~', '~^gitlab:~', '~^bitbucket:~'], ['https://github.com/', 'https://gitlab.com/', 'https://bitbucket.org/'], $url);
    if (str_starts_with($ref, '-') || str_starts_with($url, '-')) fail("unsafe git spec: $spec", 2);
    return [$url, $ref];
}

/* Fetch one ref or commit into $dir (no submodules, no .git left). Returns the commit hash. */
function git_checkout(string $url, string $ref, string $dir): string {
    if (!has('git')) fail('git is required for git dependencies');
    rrm($dir);
    mkdir($dir, 0777, true);
    sh(['git', 'init', '-q'], $dir);
    [$code] = sh(['git', 'fetch', '-q', '--depth', '1', '--', $url, $ref], $dir, true);
    $target = 'FETCH_HEAD';
    if ($code !== 0) { // server refuses shallow fetch of a commit: fetch everything
        [$code] = sh(['git', 'fetch', '-q', '--tags', '--', $url, '+refs/heads/*:refs/remotes/o/*'], $dir);
        if ($code !== 0) fail("cannot fetch $url");
        $target = $ref === 'HEAD' ? 'refs/remotes/o/HEAD' : $ref;
    }
    [$code] = sh(['git', 'checkout', '-q', $target], $dir);
    if ($code !== 0) fail("unknown git ref '$ref' in $url");
    [, $commit] = sh(['git', 'rev-parse', 'HEAD'], $dir);
    rrm("$dir/.git");
    return $commit;
}

function package_config(string $dir): array {
    return is_file("$dir/composer.json") ? read_json("$dir/composer.json") : read_json(dependency_file($dir));
}

function git_package(string $spec, string $tmp, ?string $commit = null): array {
    static $cache = [];
    if (isset($cache[$spec])) return $cache[$spec];
    [$url, $ref] = git_url($spec);
    info("Fetching $url @ " . ($commit ? substr($commit, 0, 8) : $ref));
    $dir = "$tmp/git-" . md5($spec);
    $hash = git_checkout($url, $commit ?? $ref, $dir);
    $cfg = package_config($dir);
    $normalizedUrl = preg_replace('~^(\w+://|git@)~', '', $url);
    if (!is_string($normalizedUrl)) fail("invalid repository URL: $url");
    $path = preg_replace('~\.git$~', '', trim($normalizedUrl, '/'));
    if (!is_string($path)) fail("invalid repository path: $url");
    $parts = preg_split('~[/:]~', $path);
    if (!is_array($parts)) $parts = [];
    $name = check_name($cfg['name'] ?? implode('/', array_slice($parts, -2)));
    return $cache[$spec] = [
        'name' => $name, 'version' => ($ref === 'HEAD' ? 'dev' : $ref), 'type' => 'git',
        'spec' => $spec, 'url' => $url, 'reference' => $hash,
        'require' => $cfg['require'] ?? [], 'replace' => $cfg['replace'] ?? [],
        'autoload' => $cfg['autoload'] ?? [], 'bin' => (array) ($cfg['bin'] ?? []), 'dir' => $dir,
    ];
}

function zip_entry(string $name, array $m): ?array {
    $src = !empty($m['dist']['url']) ? $m['dist'] : ($m['source'] ?? null);
    if (!$src) return null;
    return [
        'name' => $name, 'version' => $m['version'], 'type' => !empty($m['dist']['url']) ? ($src['type'] ?? 'zip') : 'git',
        'url' => $src['url'], 'reference' => $src['reference'] ?? md5($src['url']), 'shasum' => $src['shasum'] ?? '',
        'require' => $m['require'] ?? [], 'replace' => $m['replace'] ?? [],
        'autoload' => $m['autoload'] ?? [], 'bin' => (array) ($m['bin'] ?? []),
    ];
}

/* ---------------------------------------------------------------- resolver */
function candidates(string $name, array $constraints, array $x): array {
    foreach ($constraints as [$spec]) {
        if (is_git($spec)) {
            $locked = $x['lock'][$name] ?? null;
            $commit = $locked && ($locked['spec'] ?? null) === $spec && !isset($x['unlock'][$name]) && !$x['all'] ? $locked['reference'] : null;
            return [git_package($spec, $x['tmp'], $commit)];
        }
    }
    $min = RANK[strtolower($x['min'])] ?? 4;
    foreach ($constraints as [$con]) {
        if (preg_match('~@(dev|alpha|beta|rc|stable)\b~i', $con, $m)) $min = min($min, RANK[strtolower($m[1])]);
        elseif (preg_match('~(^|[\s|,])dev-|-dev\b~i', $con)) $min = 0;
        elseif (preg_match('~\d-(alpha|beta|rc)~i', $con, $m)) $min = min($min, RANK[strtolower($m[1])]);
    }
    $fits = function (string $v) use ($constraints): bool {
        foreach ($constraints as [$con]) if (!satisfies($v, $con)) return false;
        return true;
    };
    $list = [];
    foreach (metadata($name, $min < RANK['stable']) as $m) {
        $v = str_starts_with($m['version'], 'dev-') ? $m['version'] : norm($m['version_normalized'] ?? $m['version']);
        if (RANK[stability($v)] < $min || !$fits($v)) continue;
        $php = $m['require']['php'] ?? null;
        if ($php && !satisfies(norm(PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION), $php)) continue;
        if ($e = zip_entry($name, $m)) $list[] = [$v, $e];
    }
    usort($list, fn($a, $b) => version_compare($b[0], $a[0]));
    $list = array_column($list, 1);
    // Keep the locked version first unless this package is being updated.
    $locked = $x['lock'][$name] ?? null;
    if ($locked && !$x['all'] && !isset($x['unlock'][$name]) && !isset($locked['spec']) && $fits(norm($locked['version']))) {
        array_unshift($list, $locked);
    }
    return $list;
}

function solve(array $chosen, array $cons, array $x, int &$budget, string &$why): ?array {
    $replaced = [];
    foreach ($chosen as $p) $replaced += $p['replace'] ?? [];
    $name = null;
    foreach ($cons as $n => $_) if (!isset($chosen[$n]) && !isset($replaced[$n])) { $name = $n; break; }
    if ($name === null) return $chosen;

    $list = candidates($name, $cons[$name], $x);
    if (!$list) {
        $reasons = [];
        foreach ($cons[$name] as [$constraint, $source]) $reasons[] = "$constraint from $source";
        $why = "no usable version of $name (" . implode(', ', $reasons) . ')';
    }
    foreach ($list as $cand) {
        if (--$budget < 0) fail("resolution too complex, pin some versions. Last conflict: $why");
        $next = $cons;
        foreach ($cand['require'] as $dep => $con) {
            $dep = strtolower($dep);
            if (platform($dep)) continue;
            if (str_ends_with($dep, '-implementation')) continue;
            if (!$x['download_sub_dependencies']) continue;
            check_name($dep);
            if (isset($chosen[$dep]) && $chosen[$dep]['type'] !== 'git' && !is_git($con) && !satisfies(norm($chosen[$dep]['version']), $con)) {
                $why = "$name {$cand['version']} needs $dep $con, but {$chosen[$dep]['version']} is selected";
                continue 2;
            }
            $next[$dep][] = [$con, $name];
        }
        $result = solve($chosen + [$name => $cand], $next, $x, $budget, $why);
        if ($result !== null) return $result;
    }
    return null;
}

/* ---------------------------------------------------------------- project */
/**
 * Loads the Arranger manifest or imports Composer root requirements on first use.
 * Adds the current PHP minor constraint when the project has not declared one.
 *
 * @since 0.1.0
 * @link https://getcomposer.org/doc/04-schema.md#require
 */
function manifest(): array {
    if (is_file(dependency_file())) {
        $manifest = read_json(dependency_file());
    } else {
        $m = [];
        if (is_file('composer.json')) { // first run on a composer project: import its requirements
            $composer = read_json('composer.json');
            foreach ($composer['require'] ?? [] as $n => $con) $m['require'][$n] = $con;
            foreach ($composer['require-dev'] ?? [] as $n => $con) $m['require-dev'][$n] = $con;
            if ($m) info('Imported requirements from composer.json');
        }
        $manifest = $m;
    }
    $manifest['require'] ??= [];
    $manifest['require']['php'] ??= runtime_php_constraint();
    return $manifest;
}

function content_hash(array $m, bool $dev = false): string {
    $r = $m['require'] ?? [];
    ksort($r);
    $devRequire = $dev ? ($m['require-dev'] ?? []) : [];
    ksort($devRequire);
    return md5(json_encode([$r, $devRequire, $m['minimum-stability'] ?? 'stable', $dev]));
}

function locked_packages(): array { return read_json('dependencies.php.lock')['packages'] ?? []; }

function vendor(): string {
    $v = rtrim(setting('vendor_dir', 'ARRANGER_VENDOR_DIR', 'vendor'), '/');
    if ($v === '' || $v === '.') fail('refusing to use this directory as vendor dir');
    if (is_file("$v/composer/installed.json")) fail("$v is managed by Composer. Set ARRANGER_VENDOR_DIR to another directory.");
    if (!is_dir($v) && !mkdir($v, 0777, true)) fail("cannot create $v");
    return realpath($v);
}

/* Download everything into a staging area first: a failure leaves vendor/ untouched. */
function sync(array $packages, string $tmp): void {
    $vendor = vendor();
    $staged = [];
    $downloads = [];
    $storeSource = (settings()['store_source_code'] ?? false) === true;
    if ($storeSource) {
        $sourceCache = ArrangerCache::sourceLocation();
        if ($sourceCache !== null) info("Source cache: $sourceCache");
        else warn('source cache disabled: user cache directory is not writable');
    }
    foreach ($packages as $name => $p) {
        check_name($name);
        if (@file_get_contents("$vendor/$name/.arranger-ref") === $p['reference']) continue;
        $dir = "$tmp/pkg-" . md5($name);
        $cachedSource = $storeSource ? ArrangerCache::sourcePath($name, $p['reference']) : null;
        if ($cachedSource !== null) {
            info("Using cached source for $name {$p['version']}");
            copy_tree($cachedSource, $dir);
            $staged[$name] = $dir;
            continue;
        }
        if ($p['type'] === 'git') {
            if (isset($p['dir']) && is_dir($p['dir'])) $dir = $p['dir'];
            else git_checkout($p['url'], $p['reference'], $dir);
            file_put_contents("$dir/.arranger-ref", $p['reference']);
            if ($storeSource) ArrangerCache::saveSource($name, $p['reference'], $dir);
            $staged[$name] = $dir;
        } else {
            $zip = "$dir.zip";
            $downloads[$name] = ['package' => $p, 'dir' => $dir, 'zip' => $zip];
        }
    }
    if ($downloads && supports_parallel_curl()) {
        info('Downloading ' . count($downloads) . ' packages (up to 8 in parallel)...');
        $ua = setting('user_agent', 'ARRANGER_USER_AGENT', 'Arranger (+https://github.com/feluqa/arranger)');
        $cmd = ['curl', '--parallel', '--parallel-immediate', '--parallel-max', '8', '-fsSL', '--connect-timeout', '4', '--max-time', '30', '--retry', '0', '-A', $ua];
        foreach ($downloads as $job) array_push($cmd, '--output', $job['zip'], '--url', $job['package']['url']);
        [$code] = sh($cmd, null, false);
        if ($code !== 0) fail('one or more package downloads failed; check the network and GitHub rate limits');
        foreach ($downloads as $name => $job) {
            if (!is_file($job['zip']) || filesize($job['zip']) === 0) {
                fail("download failed for $name: empty archive");
            }
        }
    } else {
        foreach ($downloads as $name => $job) {
            info("Downloading $name {$job['package']['version']}");
            if (fetch($job['package']['url'], $job['zip']) === null) fail("download failed: {$job['package']['url']} (GitHub rate limit? set GITHUB_TOKEN)");
        }
    }
    foreach ($downloads as $name => $job) {
        $p = $job['package'];
        $dir = $job['dir'];
        $zip = $job['zip'];
        if (!empty($p['shasum']) && sha1_file($zip) !== $p['shasum']) fail("checksum mismatch for $name");
        [$code] = sh(['unzip', '-q', $zip, '-d', $dir]);
        if ($code !== 0) fail("cannot extract $name");
        $entries = scandir($dir);
        if ($entries === false) fail("cannot read extracted archive: $dir");
        $top = array_values(array_diff($entries, ['.', '..']));
        if (count($top) === 1 && is_dir("$dir/{$top[0]}")) $dir = "$dir/{$top[0]}";
        file_put_contents("$dir/.arranger-ref", $p['reference']);
        if ($storeSource) ArrangerCache::saveSource($name, $p['reference'], $dir);
        $staged[$name] = $dir;
    }
    foreach ($staged as $name => $dir) {
        rrm("$vendor/$name");
        @mkdir(dirname("$vendor/$name"), 0777, true);
        if (!rename($dir, "$vendor/$name")) fail("cannot install $name");
        ok("Installed $name " . $packages[$name]['version']);
    }
    // Remove only what we installed ourselves (marker file).
    foreach (glob("$vendor/*/*/.arranger-ref") ?: [] as $marker) {
        $name = basename(dirname($marker, 2)) . '/' . basename(dirname($marker));
        if (!isset($packages[$name])) {
            rrm(dirname($marker));
            @rmdir(dirname($marker, 2));
            ok("Removed $name");
        }
    }
    rrm("$vendor/bin");
    foreach ($packages as $name => $p) {
        foreach ($p['bin'] ?? [] as $bin) {
            $target = realpath("$vendor/$name/$bin");
            if (!$target || !str_starts_with($target, "$vendor/$name/")) continue;
            @mkdir("$vendor/bin");
            chmod($target, 0755);
            @symlink("../$name/" . ltrim($bin, './'), "$vendor/bin/" . basename($bin));
        }
    }
}

function write_lock(array $m, array $packages, bool $dev = false): void {
    ksort($packages);
    foreach ($packages as &$p) unset($p['dir'], $p['name']);
    write_json('dependencies.php.lock', ['content-hash' => content_hash($m, $dev), 'dev' => $dev, 'packages' => $packages]);
}

function resolve(array $m, string $tmp, array $unlock = [], bool $all = false, bool $dev = false): array {
    $x = ['lock' => locked_packages(), 'unlock' => $unlock, 'all' => $all, 'tmp' => $tmp, 'min' => $m['minimum-stability'] ?? 'stable', 'download_sub_dependencies' => (settings()['download_sub_dependencies'] ?? false) === true];
    $cons = [];
    $require = array_replace($m['require'] ?? [], $dev ? ($m['require-dev'] ?? []) : []);
    uasort($require, fn($a, $b) => is_git($b) <=> is_git($a)); // git roots win
    foreach ($require as $n => $con) {
        if (platform($n)) validate_platform_requirement($n, $con);
        else $cons[check_name($n)][] = [$con, 'root'];
    }
    info('Resolving dependencies...');
    info('Metadata cache: ' . ArrangerCache::metadataLocation());
    $budget = 5000;
    $why = 'unknown';
    $result = solve([], $cons, $x, $budget, $why);
    if ($result === null) fail("cannot resolve: $why");
    foreach ($result as $name => $p) {
        foreach ($p['require'] as $requirement => $constraint) {
            if (platform($requirement)) validate_platform_requirement($requirement, $constraint);
            if (str_ends_with($requirement, '-implementation')) warn("$name needs a $requirement: add one yourself if missing");
        }
    }
    if (!(settings()['download_sub_dependencies'] ?? false)) {
        $skipped = 0;
        foreach ($result as $package) foreach ($package['require'] as $requirement => $_) if (!platform($requirement)) $skipped++;
        if ($skipped > 0) warn("skipped $skipped package requirements; set download_sub_dependencies to true in config/arranger.php to include them");
    }
    return $result;
}

/* ---------------------------------------------------------------- autoload */
function classes_in(string $file): array {
    $code = (string) file_get_contents($file);
    if (!preg_match('~\b(class|interface|trait|enum)\b~i', $code)) return [];
    $tokens = array_values(array_filter(PhpToken::tokenize($code), fn($t) => !$t->isIgnorable()));
    $kinds = [T_CLASS, T_INTERFACE, T_TRAIT];
    if (defined('T_ENUM')) $kinds[] = T_ENUM;
    $ns = '';
    $found = [];
    foreach ($tokens as $i => $t) {
        $next = $tokens[$i + 1] ?? null;
        if (!$next) break;
        if ($t->is(T_NAMESPACE)) $ns = $next->is([T_STRING, T_NAME_QUALIFIED]) ? $next->text . '\\' : ($next->text === '{' ? '' : $ns);
        elseif ($t->is($kinds) && $next->is(T_STRING) && !($i && $tokens[$i - 1]->is([T_DOUBLE_COLON, T_NEW]))) $found[] = $ns . $next->text;
    }
    return $found;
}

function php_files(string $path): iterable {
    if (is_file($path)) { yield $path; return; }
    if (!is_dir($path)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if (preg_match('~\.(php|inc)$~', $f->getFilename())) yield $f->getPathname();
}

function exclude_regex(string $base, string $pattern): string {
    $p = preg_quote(rtrim($base, '/') . '/' . trim($pattern, '/'), '~');
    return '~^' . str_replace(['\*\*', '\*'], ['.*', '[^/]*'], $p) . '($|/)~';
}

/* Path as PHP code relative to the vendor dir, so the project can be moved or deployed. */
function path_code(string $path, string $vendor): string {
    $from = explode('/', trim($vendor, '/'));
    $to = explode('/', trim($path, '/'));
    while ($from && $to && $from[0] === $to[0]) { array_shift($from); array_shift($to); }
    $rel = str_repeat('/..', count($from)) . ($to ? '/' . implode('/', $to) : '');
    return '$v . ' . var_export($rel, true);
}

/* Dependencies first, so that "files" are included in the right order. */
function ordered(array $packages): array {
    $done = [];
    $visit = function (string $n) use (&$visit, &$done, $packages): void {
        if (isset($done[$n]) || !isset($packages[$n])) return;
        $done[$n] = false;
        foreach (keys_of($packages[$n]['require'] ?? []) as $d) $visit(strtolower($d));
        unset($done[$n]);
        $done[$n] = true;
    };
    foreach (keys_of($packages) as $n) $visit($n);
    return keys_of($done);
}

final class CommonFunctionsGenerator {
    public static function generate(string $projectRoot, string $vendorPath, array $paths): string {
        $projectPrefix = rtrim($projectRoot, '/') . '/';
        $relativeVendor = str_starts_with($vendorPath, $projectPrefix)
            ? substr($vendorPath, strlen($projectPrefix))
            : '';
        $vendorLevels = count(array_values(array_filter(explode('/', trim($relativeVendor, '/')), 'strlen')));
        $rootExpression = $vendorLevels > 0
            ? 'dirname(__DIR__, ' . $vendorLevels . ')'
            : var_export($projectRoot, true);

        $code = <<<'PHP'
if (!function_exists('arranger_join_path')) {
    function arranger_join_path(string $base, string $path = ''): string {
        if ($path === '') return rtrim($base, '/') ?: '/';
        if (str_starts_with($path, '/') || preg_match('~^[A-Za-z]:[\\/]~', $path)) return rtrim($path, '/') ?: '/';
        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('base_path')) {
    function base_path(string $path = ''): string {
        static $basePath = null;
        $basePath ??= @@BASE_EXPRESSION@@;
        return arranger_join_path($basePath, $path);
    }
}

if (!function_exists('vendor_path')) {
    function vendor_path(string $path = ''): string {
        return arranger_join_path(__DIR__, $path);
    }
}
PHP;
        $code = str_replace('@@BASE_EXPRESSION@@', $rootExpression, $code);

        $pathFunctions = [
            'storage' => 'storage_path',
            'tmp' => 'tmp_path',
            'cache' => 'cache_path',
            'logs' => 'logs_path',
            'config' => 'config_path',
        ];
        foreach ($pathFunctions as $key => $function) {
            $configuredPath = $paths[$key] ?? $key;
            if (!is_string($configuredPath)) $configuredPath = $key;
            $code .= "\n\nif (!function_exists('$function')) {\n    function $function(string \$path = ''): string {\n        return arranger_join_path(base_path(" . var_export($configuredPath, true) . "), \$path);\n    }\n}";
        }

        return $code . "\n\n";
    }
}

final class ArrangerGenerator {
    public static function generate(bool $optimizeProject = false): void {
    $vendor = vendor();
    $packages = locked_packages();
    $units = [];
    foreach (ordered($packages) as $n) $units[] = ["$vendor/$n", $packages[$n]['autoload'] ?? [], true];
    $root = realpath(getcwd()) ?: getcwd();
    $own = array_merge_recursive(read_json('composer.json')['autoload'] ?? [], read_json(dependency_file())['autoload'] ?? []);
    $units[] = [$root, $own, $optimizeProject];

    $psr = ['psr-4' => [], 'psr-0' => []];
    $map = $files = [];
    foreach ($units as [$base, $al, $scan]) {
        $exclusions = (array) ($al['exclude-from-classmap'] ?? []);
        $skip = [];
        foreach ($exclusions as $pattern) $skip[] = exclude_regex($base, (string) $pattern);
        $add = function (string $path, ?string $prefix, string $type) use (&$map, $skip, $vendor, $base): void {
            foreach (php_files($path) as $file) {
                if (str_starts_with($file, "$vendor/") && !str_starts_with($base, "$vendor/")) continue;
                foreach ($skip as $re) if (preg_match($re, $file)) continue 2;
                foreach (classes_in($file) as $class) {
                    if ($prefix !== null) { // only keep classes that really follow PSR-4/PSR-0
                        if (!str_starts_with($class, $prefix)) continue;
                        $rel = str_replace('\\', '/', $type === 'psr-4' ? substr($class, strlen($prefix)) : $class);
                        if ($type === 'psr-0') $rel = str_replace('_', '/', $rel);
                        if (!str_ends_with(preg_replace('~\.(php|inc)$~', '', $file), "/$rel")) continue;
                    }
                    $map[$class] ??= $file;
                }
            }
        };
        foreach (['psr-4', 'psr-0'] as $type) {
            foreach ($al[$type] ?? [] as $prefix => $dirs) {
                foreach ((array) $dirs as $d) {
                    $dir = rtrim("$base/" . trim(preg_replace('~^(\./)+~', '', $d), '/'), '/');
                    $psr[$type][$prefix][] = $dir;
                    if ($scan) $add($dir, $prefix, $type);
                }
            }
        }
        foreach ($al['classmap'] ?? [] as $p) $add(rtrim("$base/" . trim($p, '/'), '/'), null, 'classmap');
        foreach ($al['files'] ?? [] as $f) {
            $file = "$base/" . ltrim($f, '/');
            if (is_file($file)) $files[] = $file; else warn("autoload file not found: $file");
        }
    }
    ksort($map);

    $code = "<?php\ndeclare(strict_types=1);\n\n// Auto-generated by Arranger - do not edit\n";
    $code .= CommonFunctionsGenerator::generate($root, $vendor, project_paths());
    $code .= "(static function (): void {\n";
    $code .= "\$base_path = " . var_export($root, true) . ";\n";
    // Rebase the generated class map in memory if the project was moved.
    $code .= "if (base_path() !== \$base_path) {\n    \$base_path = base_path();\n}\n\$v = vendor_path();\n";
    $code .= "\$map = [\n";
    foreach ($map as $class => $file) $code .= var_export($class, true) . ' => ' . path_code($file, $vendor) . ",\n";
    $code .= "];\n";
    foreach (['psr-4' => 'p4', 'psr-0' => 'p0'] as $type => $var) {
        uksort($psr[$type], fn($a, $b) => strlen($b) <=> strlen($a));
        $code .= "\$$var = [\n";
        foreach ($psr[$type] as $prefix => $dirs) {
            $dirs = (array) $dirs;
            $paths = [];
            foreach ($dirs as $dir) $paths[] = path_code((string) $dir, $vendor);
            $code .= var_export((string) $prefix, true) . ' => [' . implode(', ', $paths) . "],\n";
        }
        $code .= "];\n";
    }
    $code .= <<<'PHP'
/**
 * @throws \TypeError
 */
spl_autoload_register(static function (string $class) use ($map, $p4, $p0): void {
    if (isset($map[$class])) {
        (static function (string $f): void { require $f; })($map[$class]);
        return;
    }
    foreach ([4 => $p4, 0 => $p0] as $psr => $prefixes) {
        foreach ($prefixes as $prefix => $dirs) {
            if (!str_starts_with($class, $prefix)) continue;
            if ($psr === 4) {
                $rel = strtr(substr($class, strlen($prefix)), '\\', '/');
            } else {
                $pos = strrpos($class, '\\');
                $cut = $pos === false ? 0 : $pos + 1;
                $rel = strtr(substr($class, 0, $cut), '\\', '/') . strtr(substr($class, $cut), '_', '/');
            }
            foreach ($dirs as $dir) {
                if (is_file($file = "$dir/$rel.php")) {
                    (static function (string $f): void { require $f; })($file);
                    return;
                }
            }
        }
    }
});

PHP;
    foreach (array_unique($files) as $f) $code .= 'require_once ' . path_code($f, $vendor) . ";\n";
    $code .= "})();\n";
    write_file("$vendor/autoload.php", $code);
    ok("Autoloader ready: " . count($map) . ' classes mapped, ' . count($files) . ' file(s)');
}
}

function dump_autoload(bool $optimizeProject = false): void {
    ArrangerGenerator::generate($optimizeProject);
}

/* ---------------------------------------------------------------- scripts */
function scripts(): array { return array_replace(read_json('composer.json')['scripts'] ?? [], read_json(dependency_file())['scripts'] ?? []); }

function run_script(string $name, array $args, array $all, int $depth = 0): void {
    if ($depth > 10) fail("script recursion: $name");
    foreach ((array) ($all[$name] ?? fail("unknown script '$name'", 2)) as $line) {
        $extra = '';
        foreach ($args as $argument) $extra .= ' ' . escapeshellarg($argument);
        if (str_starts_with($line, '@php ')) {
            $line = escapeshellarg(PHP_BINARY) . substr($line, 4);
        } elseif (str_starts_with($line, '@composer')) {
            fail("'$line' needs Composer");
        } elseif ($line[0] === '@') {
            $words = preg_split('~\s+~', substr($line, 1));
            run_script(array_shift($words), array_merge($words, $args), $all, $depth + 1);
            continue;
        } elseif (preg_match('~^\\\\?[\w\\\\]+::\w+$~', $line)) { // static callback (no Composer Event)
            $line = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('require ' . var_export(vendor() . '/autoload.php', true) . "; $line();") . ' --';
        }
        echo c('2', "> $line$extra") . "\n";
        $p = proc_open($line . $extra, [STDIN, STDOUT, STDERR], $pipes);
        $code = proc_close($p);
        if ($code !== 0) fail("script '$name' failed (exit $code)", $code);
    }
}

/* Hooks only come from dependencies.php.json: Composer hooks usually expect Composer. */
function hook(string $name): void {
    $s = read_json(dependency_file())['scripts'] ?? [];
    if (isset($s[$name])) run_script($name, [], $s);
}

function dump_with_hook(bool $o = false): void { dump_autoload($o); hook('post-autoload-dump'); }

/* ---------------------------------------------------------------- commands */
function apply(array $m, array $packages, string $tmp, bool $save, string $event, bool $dev = false, bool $checkSecurity = true): void {
    if ($checkSecurity) audit_security($packages);
    sync($packages, $tmp);
    if ($save) write_json(dependency_file(), $m);
    write_lock($m, $packages, $dev);
    dump_with_hook();
    hook($event);
}

function cmd_install(array $args, string $tmp, bool $dev): void {
    if ($args) { cmd_require($args, $tmp, $dev); return; }
    $m = manifest();
    if (empty($m['require']) && empty($m['require-dev'])) fail('nothing to install. Start with: require vendor/package');
    $lock = read_json('dependencies.php.lock');
    if (($lock['content-hash'] ?? '') === content_hash($m, $dev)) {
        $packages = $lock['packages'];
    } else {
        if ($lock) warn('dependencies.php.json changed: updating the lock');
        $packages = resolve($m, $tmp, [], false, $dev);
    }
    apply($m, $packages, $tmp, true, 'post-install-cmd', $dev);
}

function cmd_require(array $args, string $tmp, bool $dev): void {
    if (!$args) fail('usage: require [--dev] <vendor/pkg[:constraint] | php[:constraint] | ext-name | git-url[#ref]>...', 2);
    $m = manifest();
    $target = $dev ? 'require-dev' : 'require';
    $guess = $unlock = [];
    foreach ($args as $arg) {
        if (preg_match('~^php-(\d+\.\d+(?:\.\d+)?)$~', $arg, $phpVersion)) {
            $arg = 'php:^' . $phpVersion[1];
        }
        if (is_git($arg)) {
            $p = git_package($arg, $tmp);
            $name = $p['name'];
            $con = $arg;
        } elseif (str_contains($arg, '/') && !platform($arg)) {
            $packageParts = explode(':', $arg, 2);
            $name = (string) ($packageParts[0] ?? '');
            $con = $packageParts[1] ?? null;
            $name = check_name($name);
            if ($con === null) { $guess[$name] = true; $con = '*'; }
        } elseif (platform(strtolower(explode(':', $arg, 2)[0]))) {
            $platformParts = explode(':', $arg, 2);
            $name = strtolower((string) ($platformParts[0] ?? ''));
            $con = (string) ($platformParts[1] ?? '*');
            validate_platform_requirement($name, $con);
            $m[$target][$name] = $con;
            unset($m[$dev ? 'require' : 'require-dev'][$name]);
            $unlock[$name] = true;
            continue;
        } elseif (isset($name, $guess[$name])) { // "require vendor/pkg ^1.2" syntax
            $m[$target][$name] = $arg;
            unset($m[$dev ? 'require' : 'require-dev'][$name]);
            unset($guess[$name]);
            continue;
        } else {
            fail("invalid package: $arg", 2);
        }
        $m[$target][$name] = $con;
        unset($m[$dev ? 'require' : 'require-dev'][$name]);
        $unlock[$name] = true;
    }
    $packages = resolve($m, $tmp, $unlock, false, $dev);
    foreach (keys_of($guess) as $name) {
        $v = ltrim($packages[$name]['version'] ?? '', 'v');
        if (preg_match('~^(\d+)\.(\d+)(\.\d+)*$~', $v, $p)) $m[$target][$name] = "^{$p[1]}.{$p[2]}";
    }
    apply($m, $packages, $tmp, true, 'post-install-cmd', $dev);
}

function cmd_add(array $args): void {
    if (!$args) fail('usage: add <local-file.php>...', 2);
    $root = realpath(getcwd());
    if ($root === false) fail('cannot resolve project directory');
    $m = manifest();
    $files = $m['autoload']['files'] ?? [];
    if (!is_array($files)) $files = [];
    foreach ($args as $arg) {
        $path = realpath($root . '/' . $arg);
        if ($path === false || !is_file($path) || strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'php') {
            fail("local PHP file does not exist: $arg", 2);
        }
        if (!str_starts_with($path, $root . DIRECTORY_SEPARATOR)) fail("file must be inside the project: $arg", 2);
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root) + 1));
        if (!in_array($relative, $files, true)) $files[] = $relative;
    }
    $m['autoload']['files'] = array_values($files);
    write_json(dependency_file(), $m);
    write_lock($m, locked_packages(), (read_json('dependencies.php.lock')['dev'] ?? false) === true);
    dump_with_hook();
}

function cmd_update(array $args, string $tmp, bool $dev): void {
    $m = manifest();
    $unlock = [];
    foreach ($args as $a) {
        $a = strtolower($a);
        if (!isset($m['require'][$a]) && !($dev && isset($m['require-dev'][$a])) && !isset(locked_packages()[$a])) fail("unknown package: $a", 2);
        $unlock[$a] = true;
    }
    apply($m, resolve($m, $tmp, $unlock, !$args, $dev), $tmp, true, 'post-update-cmd', $dev);
}

function cmd_remove(array $args, string $tmp, bool $dev): void {
    if (!$args) fail('usage: remove <vendor/pkg>...', 2);
    $m = manifest();
    $files = $m['autoload']['files'] ?? [];
    $removeFiles = [];
    foreach ($args as $a) {
        if (in_array($a, $files, true)) {
            $removeFiles[] = $a;
            continue;
        }
        if (!isset($m['require'][$a]) && !isset($m['require-dev'][$a])) fail("$a is not a direct dependency or autoload file", 2);
        unset($m['require'][$a]);
        unset($m['require-dev'][$a]);
    }
    if ($removeFiles) $m['autoload']['files'] = array_values(array_diff($files, $removeFiles));
    $m['require']['php'] ??= runtime_php_constraint();
    // No network needed: keep only what is still reachable from the remaining requirements.
    $lock = locked_packages();
    $alias = [];
    foreach ($lock as $n => $p) foreach ($p['replace'] ?? [] as $r => $_) $alias[$r] = $n;
    $keep = [];
    $queue = keys_of(array_replace($m['require'] ?? [], $dev ? ($m['require-dev'] ?? []) : []));
    while ($queue) {
        $n = strtolower(array_shift($queue));
        $n = isset($lock[$n]) ? $n : ($alias[$n] ?? $n);
        if (isset($keep[$n]) || !isset($lock[$n])) continue;
        $keep[$n] = $lock[$n];
        if ((settings()['download_sub_dependencies'] ?? false) === true) array_push($queue, ...keys_of($lock[$n]['require'] ?? []));
    }
    foreach ($args as $a) if (isset($keep[$a])) info("$a stays installed: another package needs it");
    apply($m, $keep, $tmp, true, 'post-update-cmd', $dev, false);
}

function cmd_list(): void {
    $m = read_json(dependency_file());
    $packages = locked_packages();
    if (!$packages) { echo "No packages locked yet.\n"; return; }
    foreach ($packages as $name => $p) {
        printf("  %s %-14s %s\n", c('36', str_pad($name, 34)), $p['version'],
            c('2', (isset($m['require'][$name]) ? 'direct' : (isset($m['require-dev'][$name]) ? 'dev' : 'transitive')) . (isset($p['spec']) ? ' · git ' . substr($p['reference'], 0, 8) : '')));
    }
}

/**
 * Prints installed and project PHP versions without initializing project files.
 *
 * @since 0.1.0
 * @link https://github.com/feluqa/arranger
 */
function cmd_version(): void {
    $projectRoot = realpath(getcwd()) ?: getcwd();
    $manifestFile = dependency_file();
    $manifestSource = 'inferred from runtime';
    if (is_file($manifestFile)) {
        $manifest = read_json($manifestFile);
        $manifestSource = basename($manifestFile);
    } elseif (is_file('composer.json')) {
        $manifest = read_json('composer.json');
        $manifestSource = 'composer.json';
    } else {
        $manifest = [];
    }
    $phpRequirement = $manifest['require']['php'] ?? null;
    if (!is_string($phpRequirement) || $phpRequirement === '') {
        $phpRequirement = runtime_php_constraint();
        $manifestSource = 'inferred from runtime';
    }
    $threadMode = defined('PHP_ZTS') && PHP_ZTS ? 'ZTS' : 'NTS';

    $details = [
        'Arranger' => arranger_version(),
        'PHP runtime' => PHP_VERSION . ' (' . PHP_SAPI . ', ' . $threadMode . ')',
        'Project PHP requirement' => $phpRequirement . ' (' . $manifestSource . ')',
        'Project root' => $projectRoot,
        'Repository' => 'https://github.com/feluqa/arranger',
    ];
    foreach ($details as $label => $value) {
        printf("%-26s %s\n", $label, $value);
    }
}

/**
 * Audits the current Arranger lockfile against Packagist's advisory feed.
 *
 * @since 0.1.0
 * @link https://packagist.org/apidoc#list-security-advisories
 */
function cmd_audit(): void {
    $packages = locked_packages();
    if (!$packages) {
        echo "No locked packages to audit.\n";
        return;
    }
    if ((settings()['security_check'] ?? true) !== true) {
        warn('security advisory checks are disabled in config/arranger.php');
        return;
    }
    audit_security($packages);
}

/**
 * Updates this script to the newest semantic version tag published by Feluqa.
 *
 * The downloaded PHP file is syntax-checked before an atomic replacement.
 *
 * @since 0.1.0
 * @link https://github.com/feluqa/arranger/tags
 */
function cmd_self_update(): void {
    $target = __FILE__;
    $temporary = dirname($target) . '/.arranger-update-' . getmypid() . '.php';
    $versionFile = dirname($target) . '/arranger.version.json';
    $tagsUrl = 'https://api.github.com/repos/feluqa/arranger/tags?per_page=100';
    $current = arranger_version();
    info('Checking the latest Arranger tag on GitHub...');
    $tagsJson = fetch($tagsUrl);
    $tags = is_string($tagsJson) ? json_decode($tagsJson, true) : null;
    if (!is_array($tags) || !$tags) fail('no version tags are available from feluqa/arranger');
    $releases = [];
    foreach ($tags as $tag) {
        if (!is_array($tag) || !is_string($tag['name'] ?? null)) continue;
        $releases[] = $tag;
    }
    if (!$releases) fail('GitHub returned no usable Arranger version tags');
    usort($releases, static fn(array $a, array $b): int => version_compare(ltrim($b['name'], 'vV'), ltrim($a['name'], 'vV')));
    $release = $releases[0];
    $latest = $release['name'];
    $releaseCommit = $release['commit']['sha'] ?? '';
    if (!is_string($releaseCommit) || !preg_match('~^[a-f0-9]{40}$~i', $releaseCommit)) {
        fail('GitHub did not provide a valid commit for the latest Arranger tag');
    }
    $currentVersion = ltrim(preg_replace('~\+modified$~', '', $current) ?? $current, 'vV');
    $latestVersion = ltrim($latest, 'vV');
    if ($current === $latest || (!str_starts_with($current, 'dev-') && !str_starts_with($current, 'source-') && version_compare($currentVersion, $latestVersion, '=='))) {
        ok("Arranger $current is already up to date");
        return;
    }
    if (!str_starts_with($current, 'dev-') && !str_starts_with($current, 'source-') && version_compare($currentVersion, $latestVersion, '>')) {
        ok("Arranger $current is newer than the latest tag $latest");
        return;
    }
    // Fetch by the API's commit SHA so the installed source is tied to the
    // immutable revision recorded in arranger.version.json.
    $url = 'https://raw.githubusercontent.com/feluqa/arranger/' . rawurlencode($releaseCommit) . '/arranger.php';
    info("Downloading Arranger $latest...");
    if (fetch($url, $temporary) === null || !is_file($temporary) || filesize($temporary) === 0) {
        @unlink($temporary);
        fail('could not download the Arranger update');
    }
    $source = file_get_contents($temporary);
    if (!is_string($source) || !str_starts_with($source, "#!/usr/bin/env php\n") || !str_contains($source, 'const BASE_PATH = __DIR__;') || !str_contains($source, 'function arranger_version(): string')) {
        @unlink($temporary);
        fail('downloaded file is not a valid Arranger source');
    }
    [$code] = sh([PHP_BINARY, '-l', $temporary], null, true);
    if ($code !== 0) {
        @unlink($temporary);
        fail('downloaded Arranger source failed PHP syntax validation');
    }
    $permissions = fileperms($target);
    if (is_int($permissions)) @chmod($temporary, $permissions & 0777);
    if (!rename($temporary, $target)) {
        @unlink($temporary);
        fail("could not replace Arranger at $target");
    }
    $sourceHash = hash('sha256', $source);
    $versionMetadata = json_encode([
        'version' => $latest,
        'commit' => $releaseCommit,
        'source_sha256' => $sourceHash,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    $versionTemporary = $versionFile . '.tmp-' . getmypid();
    if (file_put_contents($versionTemporary, $versionMetadata, LOCK_EX) !== false) {
        @rename($versionTemporary, $versionFile);
    } else {
        @unlink($versionTemporary);
        warn('updated source, but could not save verified release version metadata');
    }
    ok("Arranger updated to $latest. Run the command again to use the new version.");
}

function cmd_help(): void {
    echo c('1;34', 'ARRANGER') . "  Fast PHP dependency manager for Composer projects\n\n" . c('1', 'COMMANDS') . "\n";
    foreach ([
        ['add <local-file.php>...', 'Add local PHP files to the autoloader'],
        ['require [--dev] <pkg|platform|git-url>...', 'Require packages (use --dev for development requirements)'],
        ['remove [--dev] <pkg>...', 'Remove dependencies and their orphans'],
        ['install [--dev]', 'Install locked packages (development packages are opt-in)'],
        ['update [--dev] [pkg...]', 'Update all, or only the given packages'],
        ['audit', 'Check locked package versions for known security advisories'],
        ['self update', 'Update Arranger from its GitHub repository'],
        ['version', 'Show the Arranger version'],
        ['autoload [-o]', 'Rebuild autoload.php (-o: classmap the project too)'],
        ['run [script] [args]', 'Run a script ("run" alone lists them)'],
        ['list', 'List locked packages'],
    ] as [$cmd, $desc]) printf("  %s %s\n", c('36', str_pad($cmd, 24)), $desc);
    echo "\n" . c('1', 'CONFIGURATION') . "\n  config/arranger.php (generated beside arranger.php on first run)\n";
    echo "  Environment overrides: ARRANGER_VENDOR_DIR, ARRANGER_REPO_URL, ARRANGER_USER_AGENT, NO_COLOR, ARRANGER_PROFILE\n";
    echo "  Secret: GITHUB_TOKEN is read only from the environment and is never saved to config.\n";
    echo "  Cache: per-project metadata under ~/.feluqa/php-arranger; --dev includes require-dev.\n";
    echo "  Profiling: pass --profile or set ARRANGER_PROFILE=1.\n";
}

/* ---------------------------------------------------------------- main */
$args = array_values(array_filter(array_slice($argv, 1), static fn(string $arg): bool => $arg !== '--profile'));
$cmd = array_shift($args) ?? 'help';
if (in_array($cmd, ['version', '--version', '-V'], true)) {
    if ($args) fail('usage: arranger.php --version', 2);
    cmd_version();
    exit;
}
$packageCommands = ['require', 'install', 'update', 'remove'];
$dev = in_array('--dev', $args, true) && in_array($cmd, $packageCommands, true);
if (in_array($cmd, $packageCommands, true)) $args = array_values(array_filter($args, static fn(string $arg): bool => $arg !== '--dev'));
settings();
if (in_array($cmd, ['help', '-h', '--help'], true) || (in_array($args[0] ?? '', ['-h', '--help'], true) && $cmd !== 'run')) { cmd_help(); exit; }
putenv('GIT_TERMINAL_PROMPT=0');
putenv('GIT_ALLOW_PROTOCOL=https:http:ssh:git:file');
putenv('PATH=' . setting('vendor_dir', 'ARRANGER_VENDOR_DIR', 'vendor') . '/bin' . PATH_SEPARATOR . getenv('PATH'));

/* staging lives next to vendor/ so that rename() never crosses filesystems */
$tmp = null;
if (in_array($cmd, ['require', 'install', 'update', 'remove'], true)) {
    $tmp = vendor() . '/.arranger-tmp-' . getmypid();
    if (!mkdir($tmp)) fail("cannot create temporary working directory: $tmp");
    info("Working directory: $tmp");
    register_shutdown_function('rrm', $tmp);
}

switch ($cmd) {
    case 'add':      cmd_add($args); break;
    case 'require':  cmd_require($args, $tmp, $dev); break;
    case 'install':  cmd_install($args, $tmp, $dev); break;
    case 'update':   cmd_update($args, $tmp, $dev); break;
    case 'remove':   cmd_remove($args, $tmp, $dev); break;
    case 'autoload': dump_with_hook(in_array('-o', $args, true)); break;
    case 'list':     cmd_list(); break;
    case 'audit':    cmd_audit(); break;
    case 'self':
        if (($args[0] ?? '') !== 'update' || count($args) !== 1) fail('usage: self update', 2);
        cmd_self_update();
        break;
    case 'run':
        $all = scripts();
        if (!$args) { foreach ($all as $n => $s) echo '  ' . c('36', str_pad($n, 24)) . implode(' && ', (array) $s) . "\n"; break; }
        $name = array_shift($args);
        if (($args[0] ?? '') === '--') array_shift($args);
        run_script($name, $args, $all);
        break;
    default:
        $all = scripts(); // shortcut: "arranger.php test" == "run test"
        if (!isset($all[$cmd])) {
            $known = ['add', 'require', 'remove', 'install', 'update', 'audit', 'self', 'version', 'autoload', 'run', 'list', 'help'];
            $closest = null;
            $distance = 3;
            foreach ($known as $candidate) {
                $current = levenshtein($cmd, $candidate);
                if ($current < $distance) { $distance = $current; $closest = $candidate; }
            }
            fail("unknown command '$cmd' (see help)" . ($closest !== null ? ". Did you mean '$closest'?" : ''), 2);
        }
        run_script($cmd, $args, $all);
}
