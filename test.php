<?php
namespace SixIdc\LocalUpgrade;
require __DIR__ . '/upgrade.php';

function check($ok) {
    if (!$ok) throw new \RuntimeException('test failed');
}
function refuses(callable $fn, string $why) {
    try { $fn(); } catch (\RuntimeException $e) {
        check($e->getMessage() === $why);
        return;
    }
    throw new \RuntimeException('unexpected pass');
}
if ($argc !== 2 || !is_file($argv[1] . '/.offline-test-fixture')) {
    fwrite(STDERR, "Use a disposable test fixture.\n");
    exit(2);
}
$base = realpath($argv[1]) . '/';

$catalog = json_decode(file_get_contents(__DIR__ . '/catalog.json'), true);
$names = array_keys($catalog);
sort($names);
check($names === [
    'CommunityGroupBuy', 'EasyPayGateway', 'GeetestCaptcha', 'SixClientCare',
    'SixCustomerGrade', 'SixDistribution', 'SixRecommend', 'SixVoucher',
]);
foreach ($catalog as $name => $spec) {
    $prefix = $spec['module'] . '/' . $spec['folder'] . '/';
    $entry = $name . '.php';
    $version = entryVersion($base . $prefix . $entry);
    $files = releaseFiles($base, $prefix, $spec, $version);
    verify($base, $prefix, $entry, $files);
    $index = $base . $prefix . 'v10-manifest.json';
    if (!is_file($index)) {
        check($version === $spec['version'] && $files === $spec['files']);
        echo "PASS $name (legacy catalog)\n";
        continue;
    }
    $raw = file_get_contents($index);
    $future = ['version' => $spec['floor'], 'files' => []];
    check(releaseFiles($base, $prefix, $future, $version) === $files);
    try {
        // Exercise only on an unpacked, disposable build fixture.
        $bad = json_decode($raw, true);
        $bad['version'] = '99.0.1';
        foreach (['{', json_encode($bad), str_replace($prefix, '../', $raw)] as $fake) {
            file_put_contents($index, $fake);
            refuses(function () use ($base,$prefix,$future,$version) {
                releaseFiles($base, $prefix, $future, $version);
            }, 'manifest');
        }
        rename($index, $index . '.test');
        refuses(function () use ($base,$prefix,$future,$version) {
            releaseFiles($base, $prefix, $future, $version);
        }, 'manifest');
        if ($version === $spec['version']) {
            check(releaseFiles($base, $prefix, $spec, $version) === $spec['files']);
        } else {
            refuses(function () use ($base,$prefix,$spec,$version) {
                releaseFiles($base, $prefix, $spec, $version);
            }, 'manifest');
        }
    } finally {
        if (is_file($index . '.test')) rename($index . '.test', $index);
        file_put_contents($index, $raw);
    }
    $less = $files;
    foreach ($less as $key => $value) {
        if ($key !== $prefix . $entry) { unset($less[$key]); break; }
    }
    refuses(function () use ($base,$prefix,$entry,$less) {
        verify($base, $prefix, $entry, $less);
    }, 'unexpected-file');
    $files[$prefix . $entry] = str_repeat('0', 64);
    refuses(function () use ($base,$prefix,$entry,$files) {
        verify($base, $prefix, $entry, $files);
    }, 'incomplete');
    refuses(function () use ($base,$prefix,$entry) {
        verify($base, $prefix, $entry, []);
    }, 'manifest');
    echo "PASS $name\n";
}
