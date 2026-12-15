<?php
declare(strict_types=1);

$is_tty = static fn(): bool => function_exists('stream_isatty') && stream_isatty(STDIN);
$color = static function (string $code, string $text) use ($is_tty): string {
    if (!$is_tty() || getenv('NO_COLOR') !== false || getenv('CLICOLOR') === '0') return $text;
    return "\033[{$code}m{$text}\033[0m";
};
$ask = static function (string $prompt, string $default = ''): string {
    fwrite(STDOUT, $prompt);
    $answer = fgets(STDIN);
    return $answer === false ? $default : trim($answer);
};
$is_yes = static fn(string $answer): bool => in_array($answer, ['y', 'Y', 'yes', 'YES'], true);
$report_failure = static function (string $message): int {
    fwrite(STDERR, "Error: $message\n");
    return 1;
};
$valid_release_tag = static fn(string $tag): bool => preg_match('~^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$~', $tag) === 1;

return [
    'tag:publish' => [
        'description' => 'Prepare and publish an Arranger release tag',
        'usage' => 'tag:publish',
        'execute' => static function (array $arguments, $context) use ($is_tty, $color, $ask, $is_yes, $report_failure, $valid_release_tag): int {
            if ($arguments) {
                fwrite(STDERR, "usage: tag:publish\n");
                return 2;
            }
            if (!$is_tty()) return $report_failure('tag:publish requires an interactive terminal.');

            $git_path = null;
            foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $path_directory) {
                $candidate = rtrim($path_directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'git';
                if (is_file($candidate) && is_executable($candidate)) {
                    $git_path = $candidate;
                    break;
                }
            }
            if ($git_path === null) return $report_failure('Git is required to publish an Arranger release.');

            [$status, $repo_root, $error] = $context->run([$git_path, 'rev-parse', '--show-toplevel']);
            if ($status !== 0 || $repo_root === '') return $report_failure('Run tag:publish inside the Arranger Git repository.');
            $repo_root = rtrim($repo_root, "\r\n");

            $remote = getenv('ARRANGER_REMOTE');
            $remote = $remote === false || $remote === '' ? 'origin' : $remote;
            if (preg_match('~^[A-Za-z0-9][A-Za-z0-9._/-]*$~', $remote) !== 1) {
                return $report_failure('ARRANGER_REMOTE must be a valid Git remote name.');
            }
            [$status] = $context->run([$git_path, 'remote', 'get-url', $remote], $repo_root);
            if ($status !== 0) return $report_failure("Git remote '$remote' does not exist. Set ARRANGER_REMOTE to a valid remote.");

            [$status, $working_tree, $error] = $context->run([$git_path, 'status', '--porcelain', '--untracked-files=normal'], $repo_root);
            if ($status !== 0) return $report_failure('Could not inspect the Git working tree.');
            if ($working_tree !== '') return $report_failure('The working tree is not clean. Commit or stash changes before preparing a release.');

            [$status, $branch, $error] = $context->run([$git_path, 'branch', '--show-current'], $repo_root);
            if ($status !== 0 || $branch === '') return $report_failure('HEAD is detached. Check out the commit you want to release first.');
            $branch = trim($branch);

            $context->info("Fetching release tags from $remote...");
            [$status] = $context->run([$git_path, 'fetch', '--quiet', '--tags', $remote], $repo_root);
            if ($status !== 0) return $report_failure("Could not fetch tags from '$remote'.");

            [$status, $tag_output] = $context->run([$git_path, 'tag', '--list', '--sort=-version:refname'], $repo_root);
            if ($status !== 0) return $report_failure('Could not list local release tags.');
            $latest_tag = '';
            foreach (preg_split('~\R~', $tag_output) ?: [] as $tag) {
                if ($valid_release_tag($tag)) {
                    $latest_tag = $tag;
                    break;
                }
            }

            $reference_tag = $latest_tag;
            if ($latest_tag === '') {
                [$status, $tracked_markdown] = $context->run([$git_path, 'ls-files', '-z', '--', '*.md'], $repo_root);
                if ($status !== 0) return $report_failure('Could not locate tracked Markdown release references.');
                $suggested_tag = '';
                foreach (explode("\0", $tracked_markdown) as $relative_path) {
                    if ($relative_path === '') continue;
                    $contents = @file_get_contents($repo_root . DIRECTORY_SEPARATOR . $relative_path);
                    if (!is_string($contents) || !preg_match('~(?<![A-Za-z0-9])v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)~', $contents, $match)) continue;
                    $suggested_tag = $match[0];
                    break;
                }
                if ($suggested_tag === '') $suggested_tag = 'v0.1.0';
                $context->info('No release tags exist yet; this will publish the first release.');
                $initial_tag = $ask("Initial version [$suggested_tag]: ");
                $next_tag = $initial_tag === '' ? $suggested_tag : $initial_tag;
                if (!str_starts_with($next_tag, 'v')) $next_tag = 'v' . $next_tag;
                if (!$valid_release_tag($next_tag)) return $report_failure("'$next_tag' is not a valid vMAJOR.MINOR.PATCH release tag.");
                $reference_tag = $suggested_tag;
            } else {
                $version_parts = explode('.', substr($latest_tag, 1));
                $major = (int) ($version_parts[0] ?? 0);
                $minor = (int) ($version_parts[1] ?? 0);
                $patch = (int) ($version_parts[2] ?? 0);
                [$status, $short_commit] = $context->run([$git_path, 'rev-parse', '--short', 'HEAD'], $repo_root);
                if ($status !== 0) return $report_failure('Could not read the current Git commit.');

                fwrite(STDOUT, "\n" . $color('2', 'Latest release') . '  ' . $color('1', $latest_tag) . "\n");
                fwrite(STDOUT, $color('2', 'Current commit') . '  ' . trim($short_commit) . " (" . $branch . ")\n");
                fwrite(STDOUT, "\n" . $color('1', 'Choose a version bump') . "\n");
                fwrite(STDOUT, '  ' . $color('36', '1') . '  patch  ' . $color('2', "-> v$major.$minor." . ($patch + 1)) . "\n");
                fwrite(STDOUT, '  ' . $color('36', '2') . '  minor  ' . $color('2', "-> v$major." . ($minor + 1) . '.0') . "\n");
                fwrite(STDOUT, '  ' . $color('36', '3') . '  major  ' . $color('2', '-> v' . ($major + 1) . '.0.0') . "\n");
                $bump = $ask('Patch, minor, or major? [patch]: ', 'patch');
                if ($bump === '') $bump = 'patch';
                $next_tag = match ($bump) {
                    '1', 'patch', 'PATCH' => "v$major.$minor." . ($patch + 1),
                    '2', 'minor', 'MINOR' => 'v' . $major . '.' . ($minor + 1) . '.0',
                    '3', 'major', 'MAJOR' => 'v' . ($major + 1) . '.0.0',
                    default => '',
                };
                if ($next_tag === '') return $report_failure("Unknown version bump '$bump'; choose patch, minor, or major.");
                $reference_tag = $latest_tag;
            }

            [$status, $existing_tags] = $context->run([$git_path, 'tag', '--list', $next_tag], $repo_root);
            if ($status !== 0) return $report_failure('Could not check whether the release tag already exists.');
            if (trim($existing_tags) !== '') return $report_failure("Tag $next_tag already exists locally. Fetch tags and choose a different release bump.");

            [$status, $tracked_markdown] = $context->run([$git_path, 'ls-files', '-z', '--', '*.md'], $repo_root);
            if ($status !== 0) return $report_failure('Could not locate tracked Markdown files.');
            $doc_changes = [];
            $doc_originals = [];
            if ($reference_tag !== $next_tag) {
                foreach (explode("\0", $tracked_markdown) as $relative_path) {
                    if ($relative_path === '') continue;
                    $path = $repo_root . DIRECTORY_SEPARATOR . $relative_path;
                    $contents = @file_get_contents($path);
                    if (is_string($contents) && str_contains($contents, $reference_tag)) {
                        $doc_originals[$relative_path] = $contents;
                        $doc_changes[$relative_path] = str_replace($reference_tag, $next_tag, $contents);
                    }
                }
            }

            $update_docs = false;
            if ($doc_changes) {
                fwrite(STDOUT, "\n" . $color('1', 'Markdown references') . "\n");
                foreach (array_keys($doc_changes) as $path) fwrite(STDOUT, '  ' . $color('36', '*') . ' ' . $path . "\n");
                $update_choice = $ask("Update $reference_tag to $next_tag and commit the documentation changes? [y/N]: ");
                $update_docs = $is_yes($update_choice);
            } elseif ($reference_tag === $next_tag) {
                $context->info("Markdown release references already use $next_tag.");
            } else {
                $context->info("No tracked Markdown files reference $reference_tag; no documentation commit will be created.");
            }

            fwrite(STDOUT, "\n");
            if ($update_docs) $context->info("Release plan: update Markdown, commit, push $branch, then publish $next_tag.");
            else $context->info("Release plan: publish $next_tag from the current commit.");
            $confirm = $ask('Proceed? [y/N]: ');
            if (!$is_yes($confirm)) {
                $context->info('Cancelled; no files, commits, or tags were changed.');
                return 0;
            }

            if ($update_docs) {
                foreach ($doc_changes as $relative_path => $contents) {
                    $path = $repo_root . DIRECTORY_SEPARATOR . $relative_path;
                    if (file_put_contents($path, $contents, LOCK_EX) === false) {
                        foreach ($doc_originals as $original_path => $original_contents) {
                            file_put_contents($repo_root . DIRECTORY_SEPARATOR . $original_path, $original_contents, LOCK_EX);
                        }
                        return $report_failure("Could not update $relative_path; restored the earlier Markdown files.");
                    }
                    $context->info("Updated $relative_path");
                }
                $add_command = array_merge([$git_path, 'add', '--'], array_keys($doc_changes));
                [$status] = $context->run($add_command, $repo_root);
                if ($status !== 0) {
                    foreach ($doc_originals as $relative_path => $contents) {
                        file_put_contents($repo_root . DIRECTORY_SEPARATOR . $relative_path, $contents, LOCK_EX);
                    }
                    $context->run(array_merge([$git_path, 'reset', '--'], array_keys($doc_changes)), $repo_root);
                    return $report_failure('Could not stage the release documentation; restored the original files.');
                }
                [$status] = $context->run([$git_path, 'commit', '-m', "docs: prepare $next_tag release"], $repo_root);
                if ($status !== 0) {
                    foreach ($doc_originals as $relative_path => $contents) {
                        file_put_contents($repo_root . DIRECTORY_SEPARATOR . $relative_path, $contents, LOCK_EX);
                    }
                    $context->run(array_merge([$git_path, 'reset', '--'], array_keys($doc_changes)), $repo_root);
                    return $report_failure('Could not commit the release documentation; restored the original files.');
                }
                $context->info("Pushing release documentation commit to $remote/$branch...");
                [$status] = $context->run([$git_path, 'push', $remote, "HEAD:refs/heads/$branch"], $repo_root);
                if ($status !== 0) return $report_failure("Documentation commit exists locally but could not be pushed to $remote/$branch.");
            }

            [$status] = $context->run([$git_path, 'tag', '-a', $next_tag, '-m', "Arranger $next_tag"], $repo_root);
            if ($status !== 0) return $report_failure("Could not create annotated tag $next_tag.");
            $context->info("Pushing release tag $next_tag to $remote...");
            [$status] = $context->run([$git_path, 'push', $remote, "refs/tags/$next_tag"], $repo_root);
            if ($status !== 0) return $report_failure("Tag $next_tag exists locally but could not be pushed; retry with: git push $remote $next_tag");

            $context->info("Published Arranger $next_tag.");
            fwrite(STDOUT, $color('2', 'Tags: https://github.com/feluqa/arranger/tags') . "\n");
            return 0;
        },
    ],
];
