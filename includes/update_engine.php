<?php
/**
 * School CRM self-update engine.
 *
 * Checks the configured GitHub repository/branch for newer commits, builds a
 * safe update plan, backs up changed files, applies the new code, runs bundled
 * migrations and records build metadata. It never exposes credentials and
 * only runs from admin-authenticated pages.
 */

if (!defined('SCHOOL_UPDATE_ENGINE')) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Return update configuration (repository, branch, optional token and TTL).
 *
 * @return array{repo: string, branch: string, token: string, cache_ttl: int}
 */
function appUpdateSettings(): array
{
    $repo = trim((string)(getenv('UPDATE_REPO') ?: 'addex12/School-CRM'));
    if (!preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repo)) {
        $repo = 'addex12/School-CRM';
    }
    $branch = trim((string)(getenv('UPDATE_BRANCH') ?: 'develop'));
    if (!preg_match('/^[A-Za-z0-9_.\/-]+$/', $branch) || str_contains($branch, '..')) {
        $branch = 'develop';
    }
    $token = trim((string)(getenv('GITHUB_TOKEN') ?: (getenv('UPDATE_GITHUB_TOKEN') ?: '')));
    $ttl = (int)(getenv('UPDATE_CHECK_INTERVAL') ?: 1800);
    if ($ttl < 60) {
        $ttl = 60;
    }
    return [
        'repo' => $repo,
        'branch' => trim($branch, '/'),
        'token' => $token,
        'cache_ttl' => $ttl,
    ];
}

/**
 * Build a display-safe DB settings array from constants, environment or .env.
 *
 * @param array<string, string> $env
 * @return array<string, string>
 */
function appUpdateDbSettings(array $env): array
{
    $pick = static function (string $constant, string $key, string $fallback) use ($env): string {
        if (defined($constant)) {
            return (string)constant($constant);
        }
        $value = getenv($key);
        if (is_string($value) && $value !== '') {
            return $value;
        }
        return (string)($env[$key] ?? $fallback);
    };
    return [
        'db_host' => $pick('DB_HOST', 'DB_HOST', 'localhost'),
        'db_port' => $pick('DB_PORT', 'DB_PORT', '3306'),
        'db_name' => $pick('DB_NAME', 'DB_NAME', ''),
        'db_user' => $pick('DB_USER', 'DB_USER', ''),
        'db_pass' => $pick('DB_PASS', 'DB_PASS', ''),
    ];
}

/**
 * Ensure a directory exists and is writable.
 */
function appUpdateEnsureDir(string $directory): void
{
    if (is_dir($directory)) {
        if (!is_writable($directory)) {
            throw new RuntimeException('Directory is not writable: ' . $directory);
        }
        return;
    }
    if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create directory: ' . $directory);
    }
    if (!is_writable($directory)) {
        throw new RuntimeException('Directory is not writable: ' . $directory);
    }
}

/**
 * Read a JSON state file, returning [] if missing or invalid.
 *
 * @return array<string, mixed>
 */
function appUpdateReadJson(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        return [];
    }
    $raw = file_get_contents($path);
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/**
 * Write a JSON state file.
 *
 * @param array<string, mixed> $data
 */
function appUpdateWriteJson(string $path, array $data): bool
{
    appUpdateEnsureDir(dirname($path));
    $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($encoded === false) {
        return false;
    }
    return file_put_contents($path, $encoded . "\n", LOCK_EX) !== false;
}

/**
 * Validate and normalize a relative path from an archive or manifest.
 */
function appUpdateSafePath(string $path): ?string
{
    $path = str_replace('\\', '/', $path);
    if ($path === '' || $path[0] === '/' || str_contains($path, "\0") || preg_match('/^[A-Za-z]:/', $path)) {
        return null;
    }
    while (str_starts_with($path, './')) {
        $path = substr($path, 2);
    }
    if ($path === '') {
        return null;
    }
    $segments = explode('/', $path);
    foreach ($segments as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            return null;
        }
    }
    return implode('/', $segments);
}

/**
 * Whether a repository path should be skipped when installing an update.
 */
function appUpdateIsExcludedPath(string $relativePath): bool
{
    $normalized = strtolower(str_replace('\\', '/', $relativePath));
    if ($normalized === '.env' || (str_starts_with($normalized, '.env.') && $normalized !== '.env.example')) {
        return true;
    }
    $excludedFiles = [
        '.deepsource.toml', '.gitignore', 'contributing.md', 'code_of_conduct.md',
        'contributors.md', 'error.log', 'pom.xml', 'php.ini', '.install.lock',
        'includes/build-info.txt', 'includes/build-manifest.txt', 'restore_progress.txt',
    ];
    if (in_array($normalized, $excludedFiles, true)) {
        return true;
    }
    $excludedSegments = [
        '.git', '.github', '.devcontainer', '.vscode', 'demo', 'screenshots', 'backend',
        'tests', 'releases', 'school-crm.wiki', 'logs', 'uploads', 'backups',
        'node_modules', 'dist', 'storage', 'restore_temp',
    ];
    foreach (explode('/', $normalized) as $segment) {
        if (in_array($segment, $excludedSegments, true)) {
            return true;
        }
    }
    return false;
}

/**
 * Shorten a display string safely.
 */
function appUpdateTruncate(string $value, int $limit): string
{
    $value = trim(str_replace(["\r", "\n", "\t"], ' ', $value));
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $limit, 'UTF-8');
    }
    return substr($value, 0, $limit);
}

/**
 * Read the installed commit metadata from includes/build-info.txt or .git.
 *
 * @return array{commit: string, short: string, date: string, message: string, applied_at: string, source: string}|null
 */
function appUpdateLocalBuild(string $root): ?array
{
    $infoPath = $root . '/includes/build-info.txt';
    if (is_readable($infoPath)) {
        $lines = file($infoPath, FILE_IGNORE_NEW_LINES);
        if ($lines !== false && isset($lines[0]) && preg_match('/^[0-9a-f]{7,40}$/i', trim($lines[0]))) {
            $sha = strtolower(trim($lines[0]));
            return [
                'commit' => $sha,
                'short' => substr($sha, 0, 7),
                'date' => trim((string)($lines[1] ?? '')),
                'message' => trim((string)($lines[2] ?? '')),
                'applied_at' => trim((string)($lines[3] ?? '')),
                'source' => 'build-info',
            ];
        }
    }
    $headPath = $root . '/.git/HEAD';
    if (is_readable($headPath)) {
        $head = trim((string)file_get_contents($headPath));
        $sha = '';
        if (str_starts_with($head, 'ref: ')) {
            $ref = trim(substr($head, 5));
            if (preg_match('#^refs/[A-Za-z0-9_./-]+$#', $ref) && !str_contains($ref, '..')) {
                $refPath = $root . '/.git/' . $ref;
                if (is_readable($refPath)) {
                    $sha = trim((string)file_get_contents($refPath));
                }
            }
        } else {
            $sha = $head;
        }
        if (preg_match('/^[0-9a-f]{7,40}$/i', $sha)) {
            $sha = strtolower($sha);
            return [
                'commit' => $sha,
                'short' => substr($sha, 0, 7),
                'date' => '',
                'message' => '',
                'applied_at' => '',
                'source' => 'git',
            ];
        }
    }
    return null;
}

/**
 * Persist metadata for the currently installed build.
 *
 * @param array<string, string> $build
 */
function appUpdateWriteBuildInfo(string $root, array $build): void
{
    $sha = strtolower(trim((string)($build['commit'] ?? '')));
    if (!preg_match('/^[0-9a-f]{7,40}$/', $sha)) {
        throw new RuntimeException('Cannot write build metadata: invalid commit hash.');
    }
    $lines = [
        $sha,
        appUpdateTruncate((string)($build['date'] ?? ''), 80),
        appUpdateTruncate((string)($build['message'] ?? ''), 300),
        gmdate('c'),
    ];
    $path = $root . '/includes/build-info.txt';
    appUpdateEnsureDir(dirname($path));
    if (file_put_contents($path, implode("\n", $lines) . "\n", LOCK_EX) === false) {
        throw new RuntimeException('Could not write build metadata (includes/build-info.txt).');
    }
}

/**
 * Read the installed file manifest.
 *
 * @return array<int, string>
 */
function appUpdateReadManifest(string $root): array
{
    $path = $root . '/includes/build-manifest.txt';
    if (!is_readable($path)) {
        return [];
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return [];
    }
    $manifest = [];
    foreach ($lines as $line) {
        $safe = appUpdateSafePath(trim($line));
        if ($safe !== null) {
            $manifest[] = $safe;
        }
    }
    return array_values(array_unique($manifest));
}

/**
 * Persist the installed file manifest.
 *
 * @param array<int, string> $manifest
 */
function appUpdateWriteManifest(string $root, array $manifest): void
{
    $clean = [];
    foreach ($manifest as $path) {
        $safe = appUpdateSafePath($path);
        if ($safe !== null) {
            $clean[$safe] = true;
        }
    }
    $paths = array_keys($clean);
    sort($paths);
    $target = $root . '/includes/build-manifest.txt';
    appUpdateEnsureDir(dirname($target));
    if (file_put_contents($target, implode("\n", $paths) . "\n", LOCK_EX) === false) {
        throw new RuntimeException('Could not write the installed file manifest.');
    }
}

/**
 * Perform an HTTPS GET request and optionally save the response to a file.
 *
 * @param array<int, string> $headers
 * @return array{status: int, body: string, path: string}
 */
function appUpdateHttp(string $url, array $headers = [], ?string $saveTo = null, int $timeout = 45): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('The PHP cURL extension is required to check for and install updates.');
    }
    $curl = curl_init($url);
    if ($curl === false) {
        throw new RuntimeException('Could not initialize the network request.');
    }
    $options = [
        CURLOPT_RETURNTRANSFER => $saveTo === null,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_USERAGENT => 'SchoolCRM-Updater/1.0',
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
        $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        $options[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
    }
    $fileHandle = null;
    if ($saveTo !== null) {
        $fileHandle = fopen($saveTo, 'wb');
        if ($fileHandle === false) {
            curl_close($curl);
            throw new RuntimeException('Could not open a temporary file for the update download.');
        }
        $options[CURLOPT_FILE] = $fileHandle;
    }
    curl_setopt_array($curl, $options);
    $response = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    if (is_resource($fileHandle)) {
        fclose($fileHandle);
    }
    if ($response === false) {
        throw new RuntimeException('Network request failed: ' . ($error !== '' ? $error : 'unknown error'));
    }
    return ['status' => $status, 'body' => $saveTo === null ? (string)$response : '', 'path' => (string)$saveTo];
}

/**
 * Fetch the latest commit from GitHub for the configured repository/branch.
 *
 * @param array{repo: string, branch: string, token: string, cache_ttl: int} $settings
 * @return array{sha: string, short: string, date: string, message: string, url: string}
 */
function appUpdateFetchLatest(array $settings): array
{
    $branchPath = implode('/', array_map('rawurlencode', explode('/', $settings['branch'])));
    $url = 'https://api.github.com/repos/' . $settings['repo'] . '/commits/' . $branchPath;
    $headers = [
        'Accept: application/vnd.github+json',
        'X-GitHub-Api-Version: 2022-11-28',
        'User-Agent: SchoolCRM-Updater/1.0',
    ];
    if ($settings['token'] !== '') {
        $headers[] = 'Authorization: Bearer ' . $settings['token'];
    }
    $response = appUpdateHttp($url, $headers, null, 20);
    if ($response['status'] === 404) {
        throw new RuntimeException('Repository or branch was not found on GitHub. Check UPDATE_REPO and UPDATE_BRANCH.');
    }
    if ($response['status'] === 403 || $response['status'] === 429) {
        throw new RuntimeException('GitHub API rate limit reached. Try again later or add a GITHUB_TOKEN to .env.');
    }
    if ($response['status'] < 200 || $response['status'] >= 300) {
        throw new RuntimeException('GitHub returned HTTP ' . $response['status'] . '.');
    }
    $data = json_decode($response['body'], true);
    if (!is_array($data) || empty($data['sha']) || !preg_match('/^[0-9a-f]{7,40}$/i', (string)$data['sha'])) {
        throw new RuntimeException('GitHub returned an unexpected response.');
    }
    $sha = strtolower((string)$data['sha']);
    $commit = is_array($data['commit'] ?? null) ? $data['commit'] : [];
    $message = (string)($commit['message'] ?? '');
    $lines = explode("\n", trim($message));
    $firstLine = trim((string)($lines[0] ?? ''));
    $date = (string)($commit['committer']['date'] ?? ($commit['author']['date'] ?? ''));
    return [
        'sha' => $sha,
        'short' => substr($sha, 0, 7),
        'date' => $date,
        'message' => appUpdateTruncate($firstLine, 300),
        'url' => (string)($data['html_url'] ?? ('https://github.com/' . $settings['repo'] . '/commit/' . $sha)),
    ];
}

/**
 * Whether a cached update check is still valid for the installed commit.
 *
 * @param array<string, mixed> $cache Cached check data.
 */
function appUpdateCacheFresh(array $cache, int $now, int $ttl, string $localSha): bool
{
    $checkedAt = isset($cache['checked_at']) ? (int)$cache['checked_at'] : 0;
    $cacheLocalSha = isset($cache['local_commit']) ? strtolower((string)$cache['local_commit']) : '';
    return $checkedAt > 0 && ($now - $checkedAt) < $ttl && $cacheLocalSha === $localSha;
}

/**
 * Check whether a newer GitHub commit is available, using a local cache.
 *
 * @return array<string, mixed>
 */
function appUpdateCheck(string $root, bool $force = false): array
{
    $settings = appUpdateSettings();
    $cachePath = $root . '/logs/update-cache.json';
    $cache = appUpdateReadJson($cachePath);
    $now = time();
    $local = appUpdateLocalBuild($root);
    $localSha = $local !== null ? strtolower((string)$local['commit']) : '';
    $remote = is_array($cache['remote'] ?? null) ? $cache['remote'] : null;
    $error = '';
    $checkedAt = isset($cache['checked_at']) ? (int)$cache['checked_at'] : 0;
    if ($force || !appUpdateCacheFresh($cache, $now, $settings['cache_ttl'], $localSha)) {
        try {
            $remote = appUpdateFetchLatest($settings);
            $error = '';
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
        $checkedAt = $now;
        try {
            appUpdateWriteJson($cachePath, ['checked_at' => $checkedAt, 'local_commit' => $localSha, 'remote' => $remote, 'error' => $error]);
        } catch (Throwable $e) {
            // Cache failures must not break the update check.
        }
    } elseif (isset($cache['error']) && is_string($cache['error'])) {
        $error = $cache['error'];
    }

    $latestSha = is_array($remote) ? strtolower((string)($remote['sha'] ?? '')) : '';
    $available = $latestSha !== '' && ($localSha === '' || $localSha !== $latestSha);
    return [
        'repo' => $settings['repo'],
        'branch' => $settings['branch'],
        'local' => $local,
        'latest' => $remote,
        'update_available' => $available,
        'local_unknown' => $localSha === '',
        'checked_at' => $checkedAt,
        'checked_at_iso' => $checkedAt > 0 ? gmdate('c', $checkedAt) : '',
        'error' => $error,
        'cache_ttl' => $settings['cache_ttl'],
    ];
}

/**
 * Read the update history (most recent first).
 *
 * @return array<int, array<string, mixed>>
 */
function appUpdateHistory(string $root): array
{
    $history = appUpdateReadJson($root . '/logs/update-history.json');
    return isset($history['entries']) && is_array($history['entries']) ? $history['entries'] : [];
}

/**
 * Append an entry to the update history.
 *
 * @param array<string, mixed> $entry
 */
function appUpdateAppendHistory(string $root, array $entry): void
{
    $entries = appUpdateHistory($root);
    array_unshift($entries, $entry);
    if (count($entries) > 30) {
        $entries = array_slice($entries, 0, 30);
    }
    appUpdateWriteJson($root . '/logs/update-history.json', ['entries' => $entries]);
}

/**
 * Ensure and return the update workspace inside logs/.
 */
function appUpdateUpdatesDir(string $root): string
{
    $updates = $root . '/logs/updates';
    appUpdateEnsureDir($updates);
    appUpdateEnsureDir($updates . '/backups');
    return $updates;
}

/**
 * Acquire a non-blocking update lock.
 *
 * @return resource
 */
function appUpdateAcquireLock(string $updatesDir)
{
    $lockPath = $updatesDir . '/update.lock';
    $handle = fopen($lockPath, 'c');
    if ($handle === false) {
        throw new RuntimeException('Could not create the update lock file.');
    }
    if (!flock($handle, LOCK_EX | LOCK_NB)) {
        fclose($handle);
        throw new RuntimeException('Another update is already running. Please wait a moment and try again.');
    }
    return $handle;
}

/**
 * Validate and list file entries in an update archive.
 *
 * @return array<int, array{index: int, name: string, safe: string}>
 */
function appUpdateReadZipEntries(ZipArchive $zip): array
{
    $entries = [];
    $count = $zip->numFiles;
    for ($i = 0; $i < $count; $i++) {
        $name = $zip->getNameIndex($i);
        if (!is_string($name) || $name === '') {
            continue;
        }
        $normalized = str_replace('\\', '/', $name);
        if (str_ends_with($normalized, '/') || str_starts_with($normalized, '__MACOSX/')) {
            continue;
        }
        $safe = appUpdateSafePath($normalized);
        if ($safe === null) {
            throw new RuntimeException('The update archive contains an unsafe file path.');
        }
        $entries[] = ['index' => $i, 'name' => $name, 'safe' => $safe];
    }
    return $entries;
}

/**
 * Detect the single wrapping directory used by GitHub archives.
 *
 * @param array<int, array{index: int, name: string, safe: string}> $rawEntries
 */
function appUpdateDetectArchivePrefix(array $rawEntries): string
{
    $firstSegments = [];
    foreach ($rawEntries as $entry) {
        $first = explode('/', $entry['safe'])[0] ?? '';
        if ($first !== '') {
            $firstSegments[$first] = true;
        }
    }
    if (count($firstSegments) !== 1) {
        return '';
    }
    $prefix = array_key_first($firstSegments) . '/';
    $hasExpected = false;
    foreach ($rawEntries as $entry) {
        if (!str_starts_with($entry['safe'], $prefix)) {
            return '';
        }
        $relative = substr($entry['safe'], strlen($prefix));
        if (in_array($relative, ['login.php', 'db.sql', 'includes/config.php'], true)) {
            $hasExpected = true;
        }
    }
    return $hasExpected ? $prefix : '';
}

/**
 * Extract the included application files from an update archive.
 *
 * @param array<int, array{index: int, name: string, safe: string}> $rawEntries
 * @return array<string, string> Relative path => extracted file path.
 */
function appUpdateExtractZipEntries(ZipArchive $zip, array $rawEntries, string $prefix, string $workDir): array
{
    $entries = [];
    foreach ($rawEntries as $raw) {
        $relative = $prefix !== '' ? substr($raw['safe'], strlen($prefix)) : $raw['safe'];
        if ($relative === '' || appUpdateIsExcludedPath($relative)) {
            continue;
        }
        $dest = $workDir . '/files/' . $relative;
        $parent = dirname($dest);
        if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
            throw new RuntimeException('Could not create an update extraction directory.');
        }
        $stream = $zip->getStream($raw['name']);
        if ($stream === false) {
            throw new RuntimeException('Could not read a file from the update archive.');
        }
        $output = fopen($dest, 'wb');
        if ($output === false) {
            fclose($stream);
            throw new RuntimeException('Could not write an extracted update file.');
        }
        $copied = stream_copy_to_stream($stream, $output);
        fclose($stream);
        fclose($output);
        if ($copied === false) {
            throw new RuntimeException('Could not extract an update file.');
        }
        $entries[$relative] = $dest;
    }
    return $entries;
}

/**
 * Extract a downloaded update archive into a temporary workspace.
 *
 * @return array<string, string> Relative path => extracted file path.
 */
function appUpdateExtractArchive(string $archivePath, string $workDir): array
{
    if (!is_file($archivePath)) {
        throw new RuntimeException('The downloaded update archive is missing.');
    }
    $zip = new ZipArchive();
    if ($zip->open($archivePath) !== true) {
        throw new RuntimeException('The downloaded update archive could not be opened. The download may be incomplete.');
    }
    $rawEntries = appUpdateReadZipEntries($zip);
    $prefix = appUpdateDetectArchivePrefix($rawEntries);
    $entries = appUpdateExtractZipEntries($zip, $rawEntries, $prefix, $workDir);
    $zip->close();
    foreach (['login.php', 'db.sql', 'includes/config.php'] as $requiredFile) {
        if (!isset($entries[$requiredFile])) {
            throw new RuntimeException('The downloaded archive does not look like a School CRM release.');
        }
    }
    if (count($entries) < 50) {
        throw new RuntimeException('The downloaded archive is unexpectedly small.');
    }
    return $entries;
}

/**
 * Download the GitHub archive for a specific commit.
 *
 * @param array{repo: string, branch: string, token: string, cache_ttl: int} $settings
 */
function appUpdateDownloadArchive(array $settings, string $sha, string $target): void
{
    if (!preg_match('/^[0-9a-f]{7,40}$/', $sha)) {
        throw new RuntimeException('Refusing to download an update with an invalid commit hash.');
    }
    $headers = ['User-Agent: SchoolCRM-Updater/1.0'];
    if ($settings['token'] !== '') {
        $url = 'https://api.github.com/repos/' . $settings['repo'] . '/zipball/' . rawurlencode($sha);
        $headers[] = 'Accept: application/vnd.github+json';
        $headers[] = 'X-GitHub-Api-Version: 2022-11-28';
        $headers[] = 'Authorization: Bearer ' . $settings['token'];
    } else {
        $url = 'https://codeload.github.com/' . $settings['repo'] . '/zip/' . rawurlencode($sha);
    }
    $response = appUpdateHttp($url, $headers, $target, 180);
    if ($response['status'] < 200 || $response['status'] >= 300) {
        throw new RuntimeException('GitHub returned HTTP ' . $response['status'] . ' while downloading the update.');
    }
    if (!is_file($target)) {
        throw new RuntimeException('The update download did not produce an archive.');
    }
    $size = filesize($target);
    if ($size === false || $size < 50000) {
        throw new RuntimeException('The downloaded update archive is too small to be valid.');
    }
    if ($size > 262144000) {
        throw new RuntimeException('The downloaded update archive is larger than the 250 MB safety limit.');
    }
}

/**
 * Whether an extracted source file matches the installed destination file.
 */
function appUpdateFilesMatch(string $source, string $destination): bool
{
    if (!is_file($destination)) {
        return false;
    }
    $destinationSize = filesize($destination);
    $sourceSize = filesize($source);
    if ($destinationSize === false || $sourceSize === false || $destinationSize !== $sourceSize) {
        return false;
    }
    $destinationHash = sha1_file($destination);
    $sourceHash = sha1_file($source);
    return $destinationHash !== false && $sourceHash !== false && $destinationHash === $sourceHash;
}

/**
 * Find repository files from the previous manifest that no longer exist in the update.
 *
 * @param array<string, string> $entries
 * @param array<int, string> $previousManifest
 * @return array<int, string>
 */
function appUpdateRemovedFiles(string $root, array $entries, array $previousManifest): array
{
    $delete = [];
    foreach ($previousManifest as $relative) {
        $safe = appUpdateSafePath($relative);
        if ($safe === null || isset($entries[$safe]) || appUpdateIsExcludedPath($safe)) {
            continue;
        }
        if (is_file($root . '/' . $safe)) {
            $delete[] = $safe;
        }
    }
    return $delete;
}

/**
 * Compare the extracted release against the installed files.
 *
 * @param array<string, string> $entries
 * @param array<int, string> $previousManifest
 * @return array{copy: array<string, array{type: string, source: string}>, delete: array<int, string>}
 */
function appUpdatePlanChanges(string $root, array $entries, array $previousManifest): array
{
    $copy = [];
    foreach ($entries as $relative => $source) {
        $safe = appUpdateSafePath($relative);
        if ($safe === null) {
            continue;
        }
        $destination = $root . '/' . $safe;
        $type = is_file($destination) ? 'overwrite' : 'new';
        if ($type === 'new' || !appUpdateFilesMatch($source, $destination)) {
            $copy[$safe] = ['type' => $type, 'source' => $source];
        }
    }
    return ['copy' => $copy, 'delete' => appUpdateRemovedFiles($root, $entries, $previousManifest)];
}

/**
 * Create a rollback archive containing every file that will be replaced or removed.
 *
 * @param array{copy: array<string, array{type: string, source: string}>, delete: array<int, string>} $plan
 */
function appUpdateCreateBackup(string $root, array $plan, string $backupPath): void
{
    appUpdateEnsureDir(dirname($backupPath));
    $zip = new ZipArchive();
    if ($zip->open($backupPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Could not create the pre-update backup archive.');
    }
    $added = 0;
    foreach ($plan['copy'] as $relative => $info) {
        if ($info['type'] !== 'overwrite') {
            continue;
        }
        $source = $root . '/' . $relative;
        if (is_file($source) && $zip->addFile($source, $relative)) {
            $added++;
        }
    }
    foreach ($plan['delete'] as $relative) {
        $source = $root . '/' . $relative;
        if (is_file($source) && $zip->addFile($source, $relative)) {
            $added++;
        }
    }
    if (!$zip->close()) {
        throw new RuntimeException('Could not finish writing the pre-update backup.');
    }
    if ($added === 0 && is_file($backupPath)) {
        unlink($backupPath);
    }
}

/**
 * Copy the planned new files and remove obsolete repository files.
 *
 * @param array{copy: array<string, array{type: string, source: string}>, delete: array<int, string>} $plan
 * @param array<int, string> $createdFiles
 */
function appUpdateApplyChanges(string $root, array $plan, array &$createdFiles): void
{
    foreach ($plan['copy'] as $relative => $info) {
        $safe = appUpdateSafePath($relative);
        if ($safe === null) {
            continue;
        }
        $destination = $root . '/' . $safe;
        $parent = dirname($destination);
        if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
            throw new RuntimeException('Could not create directory for ' . $safe);
        }
        if (!copy($info['source'], $destination)) {
            throw new RuntimeException('Could not update file: ' . $safe);
        }
        if ($info['type'] === 'new') {
            $createdFiles[] = $safe;
        }
    }
    foreach ($plan['delete'] as $relative) {
        $safe = appUpdateSafePath($relative);
        if ($safe === null) {
            continue;
        }
        $destination = $root . '/' . $safe;
        if (is_file($destination) && !unlink($destination)) {
            throw new RuntimeException('Could not remove obsolete file: ' . $safe);
        }
    }
}

/**
 * Apply all bundled SQL migrations and seed data to an existing database.
 */
function appUpdateRunMigrations(PDO $pdo, string $root): int
{
    $files = glob($root . '/database/migrations/*.sql');
    if (!is_array($files)) {
        $files = [];
    }
    sort($files);
    $count = 0;
    foreach ($files as $file) {
        if (!is_file($file)) {
            continue;
        }
        schoolSetupRunSqlFile($pdo, $file, 'migration ' . basename($file));
        $count++;
    }
    $seed = $root . '/database/seeds/insert_common_classes.sql';
    if (is_file($seed)) {
        schoolSetupRunSqlFile($pdo, $seed, 'academic seed');
    }
    return $count;
}

/**
 * Recursively delete a temporary update workspace.
 */
function appUpdateRemoveDir(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }
    $items = scandir($directory);
    if ($items === false) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $directory . '/' . $item;
        if (is_link($path) || is_file($path)) {
            unlink($path);
        } elseif (is_dir($path)) {
            appUpdateRemoveDir($path);
        }
    }
    rmdir($directory);
}

/**
 * Remove files that were newly created by a failed update.
 *
 * @param array<int, string> $createdFiles
 */
function appUpdateRemoveCreatedFiles(string $root, array $createdFiles): void
{
    foreach ($createdFiles as $relative) {
        $safe = appUpdateSafePath($relative);
        if ($safe === null) {
            continue;
        }
        $path = $root . '/' . $safe;
        if (is_file($path)) {
            unlink($path);
        }
    }
}

/**
 * Restore overwritten and deleted files from the rollback backup.
 */
function appUpdateRestoreBackupFiles(string $root, string $backupPath): void
{
    if ($backupPath === '' || !is_file($backupPath)) {
        return;
    }
    $zip = new ZipArchive();
    if ($zip->open($backupPath) !== true) {
        return;
    }
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if (!is_string($name)) {
            continue;
        }
        $safe = appUpdateSafePath($name);
        if ($safe === null) {
            continue;
        }
        $contents = $zip->getFromIndex($i);
        if ($contents === false) {
            continue;
        }
        $destination = $root . '/' . $safe;
        $parent = dirname($destination);
        if (!is_dir($parent)) {
            mkdir($parent, 0755, true);
        }
        file_put_contents($destination, $contents);
    }
    $zip->close();
}

/**
 * Restore the previous build metadata files.
 */
function appUpdateRestoreBuildMetadata(string $root, ?string $oldBuildInfo, ?string $oldManifest): void
{
    $files = [
        'includes/build-info.txt' => $oldBuildInfo,
        'includes/build-manifest.txt' => $oldManifest,
    ];
    foreach ($files as $relative => $contents) {
        $path = $root . '/' . $relative;
        if ($contents !== null) {
            file_put_contents($path, $contents);
        } elseif (is_file($path)) {
            unlink($path);
        }
    }
}

/**
 * Restore modified files after a failed update.
 *
 * @param array<int, string> $createdFiles
 */
function appUpdateRollback(string $root, string $backupPath, array $createdFiles, ?string $oldBuildInfo, ?string $oldManifest): void
{
    appUpdateRemoveCreatedFiles($root, $createdFiles);
    appUpdateRestoreBackupFiles($root, $backupPath);
    appUpdateRestoreBuildMetadata($root, $oldBuildInfo, $oldManifest);
}

/**
 * Download and extract a release archive and compute the change plan.
 *
 * @param array{repo: string, branch: string, token: string, cache_ttl: int} $settings
 * @return array{entries: array<string, string>, manifest: array<int, string>, plan: array{copy: array<string, array{type: string, source: string}>, delete: array<int, string>}}
 */
function appUpdatePrepareWorkspace(string $root, array $settings, string $latestSha, string $updatesDir, string &$archivePath, string &$workDir): array
{
    $archivePath = $updatesDir . '/archive_' . substr($latestSha, 0, 12) . '_' . bin2hex(random_bytes(4)) . '.zip';
    appUpdateDownloadArchive($settings, $latestSha, $archivePath);
    $workDir = $updatesDir . '/work_' . bin2hex(random_bytes(5));
    appUpdateEnsureDir($workDir);
    $entries = appUpdateExtractArchive($archivePath, $workDir);
    $manifest = array_keys($entries);
    sort($manifest);
    $previousManifest = appUpdateReadManifest($root);
    $plan = appUpdatePlanChanges($root, $entries, $previousManifest);
    return ['entries' => $entries, 'manifest' => $manifest, 'plan' => $plan];
}

/**
 * Whether a change plan has old files that must be backed up.
 *
 * @param array{copy: array<string, array{type: string, source: string}>, delete: array<int, string>} $plan
 */
function appUpdatePlanNeedsBackup(array $plan): bool
{
    if ($plan['delete'] !== []) {
        return true;
    }
    foreach ($plan['copy'] as $info) {
        if ($info['type'] === 'overwrite') {
            return true;
        }
    }
    return false;
}

/**
 * Record a successful update for the history view.
 *
 * @param array<string, mixed>|null $latest
 * @param array<string, mixed> $result
 */
function appUpdateRecordSuccess(string $root, ?int $adminUserId, string $fromSha, ?array $latest, array $result): void
{
    $latestSha = (string)($latest['sha'] ?? '');
    try {
        appUpdateAppendHistory($root, [
            'time' => gmdate('c'),
            'status' => 'success',
            'from' => $fromSha !== '' ? $fromSha : 'unknown',
            'from_short' => $fromSha !== '' ? substr($fromSha, 0, 7) : 'unknown',
            'to' => $latestSha,
            'to_short' => $latestSha !== '' ? substr($latestSha, 0, 7) : 'unknown',
            'message' => (string)($latest['message'] ?? ''),
            'updated_by' => $adminUserId,
            'backup_path' => (string)($result['backup_path'] ?? ''),
            'files_updated' => (int)($result['files_updated'] ?? 0),
            'files_deleted' => (int)($result['files_deleted'] ?? 0),
            'migrations' => (int)($result['migrations'] ?? 0),
        ]);
    } catch (Throwable $historyError) {
        // History is informational only.
    }
    try {
        $cacheFile = $root . '/logs/update-cache.json';
        if (is_file($cacheFile)) {
            unlink($cacheFile);
        }
    } catch (Throwable $cacheError) {
        // A stale cache entry is harmless.
    }
    if (function_exists('opcache_reset')) {
        opcache_reset();
    }
}

/**
 * Record a failed update for the history view.
 *
 * @param array<string, mixed>|null $latest
 */
function appUpdateRecordFailure(string $root, ?int $adminUserId, string $fromSha, string $latestSha, ?array $latest, string $message): void
{
    try {
        appUpdateAppendHistory($root, [
            'time' => gmdate('c'),
            'status' => 'failed',
            'from' => $fromSha !== '' ? $fromSha : 'unknown',
            'from_short' => $fromSha !== '' ? substr($fromSha, 0, 7) : 'unknown',
            'to' => $latestSha,
            'to_short' => $latestSha !== '' ? substr($latestSha, 0, 7) : 'unknown',
            'message' => $latest !== null ? (string)($latest['message'] ?? '') : '',
            'updated_by' => $adminUserId,
            'error' => appUpdateTruncate($message, 300),
        ]);
    } catch (Throwable $historyError) {
        // History is informational only.
    }
}

/**
 * Attempt to roll back modified files, logging any secondary failure.
 *
 * @param array<int, string> $createdFiles
 */
function appUpdateTryRollback(string $root, string $backupPath, array $createdFiles, ?string $oldBuildInfo, ?string $oldManifest): void
{
    try {
        appUpdateRollback($root, $backupPath, $createdFiles, $oldBuildInfo, $oldManifest);
    } catch (Throwable $rollbackError) {
        error_log('School CRM update rollback issue: ' . htmlspecialchars($rollbackError->getMessage(), ENT_QUOTES, 'UTF-8'));
    }
}

/**
 * Fetch the latest commit and check whether an update can be applied.
 *
 * @param array{repo: string, branch: string, token: string, cache_ttl: int} $settings
 * @return array{local: array<string, mixed>|null, fromSha: string, latest: array<string, mixed>, latestSha: string}
 */
function appUpdateResolveTarget(string $root, array $settings): array
{
    $check = appUpdateCheck($root, true);
    $checkError = (string)($check['error'] ?? '');
    if ($checkError !== '') {
        throw new RuntimeException($checkError);
    }
    $latest = is_array($check['latest'] ?? null) ? $check['latest'] : null;
    if ($latest === null) {
        throw new RuntimeException('Could not determine the latest GitHub version.');
    }
    $latestSha = strtolower((string)($latest['sha'] ?? ''));
    if (!preg_match('/^[0-9a-f]{7,40}$/', $latestSha)) {
        throw new RuntimeException('GitHub returned an invalid commit identifier.');
    }
    $local = is_array($check['local'] ?? null) ? $check['local'] : null;
    $fromSha = $local !== null ? (string)($local['commit'] ?? '') : '';
    return ['local' => $local, 'fromSha' => $fromSha, 'latest' => $latest, 'latestSha' => $latestSha];
}

/**
 * Connect to the database before changing files so migrations can be applied safely.
 */
function appUpdateConnectForMigrations(string $root): PDO
{
    $env = schoolSetupReadEnv($root);
    $dbSettings = appUpdateDbSettings($env);
    $dbErrors = schoolSetupValidateDb($dbSettings);
    if ($dbErrors !== []) {
        throw new RuntimeException('Database configuration is incomplete; cannot run update migrations. ' . implode(' ', $dbErrors));
    }
    return schoolSetupConnect($dbSettings);
}

/**
 * Create a rollback backup when old files will be replaced or removed.
 *
 * @param array{copy: array<string, array{type: string, source: string}>, delete: array<int, string>} $plan
 */
function appUpdateMaybeCreateBackup(string $root, array $plan, string $updatesDir, string $fromSha): string
{
    if (!appUpdatePlanNeedsBackup($plan)) {
        return '';
    }
    $backupName = 'pre_update_' . ($fromSha !== '' ? substr($fromSha, 0, 7) : 'unknown') . '_' . gmdate('Ymd-His') . '_' . bin2hex(random_bytes(2)) . '.zip';
    $backupPath = $updatesDir . '/backups/' . $backupName;
    appUpdateCreateBackup($root, $plan, $backupPath);
    return $backupPath;
}

/**
 * Build the success result payload returned to the updates page.
 *
 * @param array{copy: array<string, array{type: string, source: string}>, delete: array<int, string>} $plan
 * @param array<string, mixed>|null $latest
 * @param array<string, mixed>|null $local
 * @return array<string, mixed>
 */
function appUpdateBuildResult(array $plan, int $migrationCount, string $backupPath, string $latestSha, ?array $latest, ?array $local): array
{
    return [
        'success' => true,
        'up_to_date' => false,
        'message' => 'School CRM updated to ' . substr($latestSha, 0, 7) . '.',
        'from' => $local,
        'to' => $latest,
        'backup_path' => $backupPath !== '' ? 'logs/updates/backups/' . basename($backupPath) : '',
        'files_updated' => count($plan['copy']),
        'files_deleted' => count($plan['delete']),
        'migrations' => $migrationCount,
        'updated_at' => gmdate('c'),
    ];
}

/**
 * Release the update lock and remove temporary workspace files.
 *
 * @param resource|null $lockHandle
 */
function appUpdateCleanup(string $workDir, string $archivePath, $lockHandle): void
{
    if ($workDir !== '') {
        try {
            appUpdateRemoveDir($workDir);
        } catch (Throwable $cleanupError) {
            // Temporary cleanup failure is not fatal.
        }
    }
    if ($archivePath !== '' && is_file($archivePath)) {
        try {
            unlink($archivePath);
        } catch (Throwable $cleanupError) {
            // Temporary cleanup failure is not fatal.
        }
    }
    if (is_resource($lockHandle)) {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    }
}

/**
 * Download, verify and apply the latest GitHub update.
 *
 * @return array<string, mixed>
 */
function appUpdateApply(string $root, ?int $adminUserId = null): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('The PHP Zip extension is required to install updates.');
    }
    if (!defined('SCHOOL_SETUP_ENGINE')) {
        define('SCHOOL_SETUP_ENGINE', true);
    }
    require_once __DIR__ . '/setup_engine.php';

    $settings = appUpdateSettings();
    $local = appUpdateLocalBuild($root);
    $fromSha = $local !== null ? (string)$local['commit'] : '';
    $oldBuildInfo = is_file($root . '/includes/build-info.txt') ? (string)file_get_contents($root . '/includes/build-info.txt') : null;
    $oldManifest = is_file($root . '/includes/build-manifest.txt') ? (string)file_get_contents($root . '/includes/build-manifest.txt') : null;
    $updatesDir = appUpdateUpdatesDir($root);
    $lockHandle = null;
    $workDir = '';
    $archivePath = '';
    $backupPath = '';
    $createdFiles = [];
    $startedChanges = false;
    $latest = null;
    $latestSha = '';

    try {
        $lockHandle = appUpdateAcquireLock($updatesDir);
        $target = appUpdateResolveTarget($root, $settings);
        $local = $target['local'];
        $fromSha = $target['fromSha'];
        $latest = $target['latest'];
        $latestSha = $target['latestSha'];
        if ($fromSha !== '' && $fromSha === $latestSha) {
            return [
                'success' => true,
                'up_to_date' => true,
                'message' => 'You are already running the latest version (' . substr($latestSha, 0, 7) . ').',
                'from' => $local,
                'to' => $latest,
            ];
        }

        $migrationPdo = appUpdateConnectForMigrations($root);
        $workspace = appUpdatePrepareWorkspace($root, $settings, $latestSha, $updatesDir, $archivePath, $workDir);
        $plan = $workspace['plan'];
        $backupPath = appUpdateMaybeCreateBackup($root, $plan, $updatesDir, $fromSha);

        $startedChanges = true;
        appUpdateApplyChanges($root, $plan, $createdFiles);
        $migrationCount = appUpdateRunMigrations($migrationPdo, $root);
        appUpdateWriteBuildInfo($root, [
            'commit' => $latestSha,
            'date' => (string)($latest['date'] ?? ''),
            'message' => (string)($latest['message'] ?? ''),
        ]);
        appUpdateWriteManifest($root, $workspace['manifest']);

        $result = appUpdateBuildResult($plan, $migrationCount, $backupPath, $latestSha, $latest, $local);
        appUpdateRecordSuccess($root, $adminUserId, $fromSha, $latest, $result);
        return $result;
    } catch (Throwable $failure) {
        if ($startedChanges) {
            appUpdateTryRollback($root, $backupPath, $createdFiles, $oldBuildInfo, $oldManifest);
        } elseif ($backupPath !== '' && is_file($backupPath)) {
            try {
                unlink($backupPath);
            } catch (Throwable $cleanupError) {
                // Ignore cleanup failure for an unused backup.
            }
        }
        appUpdateRecordFailure($root, $adminUserId, $fromSha, $latestSha, $latest, $failure->getMessage());
        throw new RuntimeException($failure->getMessage(), 0, $failure);
    } finally {
        appUpdateCleanup($workDir, $archivePath, $lockHandle);
    }
}
