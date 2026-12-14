<?php
// CLI only. Keep this folder outside the web root. Run as the V10 site user.
namespace SixIdc\LocalUpgrade;

use app\admin\model\PluginModel;
use RuntimeException;
use Throwable;

if (PHP_SAPI !== 'cli') exit(1);

function entryVersion(string $file): string
{
    $info = file_get_contents($file);
    if (!preg_match('~[\'"]version[\'"]\s*=>\s*(?:[\'"](\d+\.\d+\.\d+)[\'"]|self::VERSION\b)~', $info, $m)) {
        throw new RuntimeException('version');
    }
    if (isset($m[1])) return $m[1];
    if (!preg_match('~\bconst\s+VERSION\s*=\s*[\'"](\d+\.\d+\.\d+)[\'"]~', $info, $m)) {
        throw new RuntimeException('version');
    }
    return $m[1];
}

// A package contains the hashes of its runtime files, never its own index.
function releaseFiles(string $base, string $prefix, array $spec, string $target): array
{
    $index = $prefix . 'v10-manifest.json';
    $path = $base . $index;
    $known = $target === $spec['version'];
    // Existing 1.0.0 release bundles predate the embedded index.
    if ($known && !file_exists($path)) return $spec['files'];
    if (!is_file($path) || realpath($path) !== $path) throw new RuntimeException('manifest');
    $raw = file_get_contents($path);
    $data = json_decode($raw, true);
    $files = $data['files'] ?? null;
    if (($data['version'] ?? null) !== $target || !is_array($files) || isset($files[$index])
        || ($known && $files != $spec['files'])) {
        throw new RuntimeException('manifest');
    }
    foreach ($files as $name => $hash) {
        if (!is_string($name) || strpos($name, $prefix) !== 0 || !is_string($hash)
            || !preg_match('/^[0-9a-f]{64}$/D', $hash)) throw new RuntimeException('manifest');
    }
    $files[$index] = hash('sha256', $raw);
    return $files;
}

function verify(string $base, string $prefix, string $entry, array $files): void
{
    if (!isset($files[$prefix . $entry])) throw new RuntimeException('manifest');
    $tree = new \RecursiveDirectoryIterator($base . $prefix, \FilesystemIterator::SKIP_DOTS);
    foreach (new \RecursiveIteratorIterator($tree) as $item) {
        if ($item->isLink() || !isset($files[substr($item->getPathname(), strlen($base))])) {
            throw new RuntimeException('unexpected-file');
        }
    }
    foreach ($files as $relative => $digest) {
        $file = $base . $relative;
        if (strpos($relative, $prefix) !== 0 || realpath($file) !== $file || !is_file($file)
            || !hash_equals($digest, hash_file('sha256', $file))) {
            throw new RuntimeException('incomplete');
        }
    }
}

function run(string $root, bool $apply): int
{
    $catalog = json_decode(file_get_contents(__DIR__ . '/catalog.json'), true);
    if (!is_array($catalog) || !$catalog) throw new RuntimeException('catalog');
    $base = $root . '/public/plugins/';
    if (strpos(__DIR__ . '/', $root . '/public/') === 0) throw new RuntimeException('webroot');
    if (function_exists('posix_geteuid') && posix_geteuid() === 0) throw new RuntimeException('root');
    if (!is_file($root . '/config.php') || !is_dir($base)) throw new RuntimeException('site');
    $lock = fopen(__FILE__, 'r');
    if (!flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('busy');

    $state = __DIR__ . '/state';
    if ($apply && !is_dir($state) && !mkdir($state, 0700)) throw new RuntimeException('permissions');
    chdir($root);
    require $root . '/config.php';
    require $root . '/vendor/autoload.php';
    define('IDCSMART_ROOT', $root . '/');
    define('WEB_ROOT', $root . '/public/');
    define('UPLOAD_DEFAULT', WEB_ROOT . 'upload/common/default/');
    $app = new \think\App($root);
    $app->initialize();
    if (!method_exists(PluginModel::class, 'localUpgrade')) throw new RuntimeException('unsupported');
    $failed = 0;
    foreach ($catalog as $name => $spec) {
        $module = $spec['module'];
        $key = ['name' => $name, 'module' => $module];
        $prefix = $module . '/' . $spec['folder'] . '/';
        $entry = $name . '.php';
        $phase = 'inspect';
        try {
            $fields = $name === 'GeetestCaptcha' ? 'id,status,version,config' : 'id,status,version';
            $record = (new PluginModel())->where($key)->field($fields)->find();
            if (!$record) continue;
            $from = (string)$record['version'];
            $to = entryVersion($base . $prefix . $entry);
            $marker = $base . $module . '/' . $name . '_version.txt';
            $receipt = $state . '/' . hash('sha256', $root) . '-' . $name . '-' . (int)$record['id'] . '.json';
            $last = is_file($receipt) ? json_decode(file_get_contents($receipt), true) : [];
            if (!is_array($last) || isset($last['pending'])) throw new RuntimeException('review');
            if ($from === $to) {
                // V10 may leave an old marker after uninstall. Only enforce ours for this installation.
                if (isset($last['version'])
                    && (!is_file($marker) || trim(file_get_contents($marker)) !== $to)) {
                    throw new RuntimeException('postcondition');
                }
                if ($to !== $spec['floor'] || is_file($base . $prefix . 'v10-manifest.json')) {
                    $files = releaseFiles($base, $prefix, $spec, $to);
                    if (($last['version'] ?? '') === $to && $last['files'] != $files) {
                        // The same release may gain its first embedded index.
                        $prior = $files;
                        unset($prior[$prefix . 'v10-manifest.json']);
                        if ($prior != $last['files']) throw new RuntimeException('manifest');
                    }
                    verify($base, $prefix, $entry, $files);
                }
                continue;
            }
            if (!preg_match('~^\d+\.\d+\.\d+$~D', $from) || version_compare($from, $spec['floor'], '<')
                || version_compare($to, $from, '<') || substr($from, 0, strrpos($from, '.')) !== substr($to, 0, strrpos($to, '.'))) {
                throw new RuntimeException('range');
            }
            $phase = 'verify';
            $files = releaseFiles($base, $prefix, $spec, $to);
            verify($base, $prefix, $entry, $files);
            // V10 commits before writing the marker. Check both the file and its parent.
            $phase = 'preflight';
            if (!is_writable($base . $module) || !is_writable($root . '/runtime')
                || (file_exists($state) ? (!is_dir($state) || !is_writable($state)) : !is_writable(__DIR__))
                || is_link($marker) || (file_exists($marker) && (!is_file($marker)
                    || !is_readable($marker) || !is_writable($marker)))) {
                throw new RuntimeException('permissions');
            }
            // Mirror the captcha plugin's read-only check before recording a migration.
            if ($name === 'GeetestCaptcha') {
                $raw = (string) $record['config'];
                if ($raw !== '' && !is_array(json_decode($raw, true))) throw new RuntimeException('config');
            }
            if (!$apply) {
                echo "READY $name $from -> $to\n";
                continue;
            }
            $phase = 'upgrade';
            // A crash during a migration must never cause a blind retry.
            saveState($receipt, ['pending' => $to, 'from' => $from]);
            $result = (new PluginModel())->localUpgrade($key);
            if (($result['status'] ?? 0) != 200) throw new RuntimeException('rejected');
            $phase = 'verify-result';
            $updated = (new PluginModel())->where($key)->field('id,status,version')->find();
            if (!$updated || $updated['version'] !== $to || $updated['id'] != $record['id']
                || $updated['status'] != $record['status']
                || trim(file_get_contents($marker)) !== $to) {
                throw new RuntimeException('postcondition');
            }
            verify($base, $prefix, $entry, $files);
            saveState($receipt, ['version' => $to, 'files' => $files]);
            echo "UPDATED $name $from -> $to\n";
        } catch (Throwable $e) {
            $failed++;
            error_log("FAILED $name $phase " . reason($e));
        }
    }
    return $failed ? 1 : 0;
}

function saveState(string $path, array $data): void
{
    $raw = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    if (file_put_contents($path . '.tmp', $raw) !== strlen($raw) || !rename($path . '.tmp', $path)) {
        throw new RuntimeException('permissions');
    }
}

function reason(Throwable $e): string
{
    $allowed = ['config','range','incomplete','manifest','version','permissions','rejected',
        'unexpected-file','review','postcondition','webroot','site','catalog','root','busy','unsupported'];
    return in_array($e->getMessage(), $allowed, true) ? $e->getMessage() : get_class($e);
}

if (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) return;
if ($argc !== 3 || !in_array($argv[1], ['--check', '--run'], true) || !realpath($argv[2])) {
    fwrite(STDERR, "Usage: php upgrade.php --check|--run /path/to/v10\n");
    exit(2);
}
try {
    exit(run(realpath($argv[2]), $argv[1] === '--run'));
} catch (Throwable $e) {
    error_log('FAILED preflight ' . reason($e));
    exit(1);
}
