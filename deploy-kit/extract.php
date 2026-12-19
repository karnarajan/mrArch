<?php

// One-shot release installer, uploaded by the deploy workflow next to .release.tar.gz.
// It unpacks the release over this folder (photos in server/storage are kept), then deletes
// itself and the archive. Only runs with the deploy key, whose hash is filled in at build time.

$expected = '__KEY_HASH__';
$given = $_SERVER['HTTP_X_DEPLOY_KEY'] ?? '';
if ($expected === '__KEY'.'_HASH__' || ! hash_equals($expected, hash('sha256', $given))) {
    http_response_code(404);
    exit;
}

@set_time_limit(600);
ignore_user_abort(true);
header('Content-Type: text/plain');

$archive = __DIR__.'/.release.tar.gz';
if (! is_file($archive)) {
    http_response_code(500);
    exit(".release.tar.gz is missing\n");
}
foreach (['phar', 'zlib'] as $ext) {
    if (! extension_loaded($ext)) {
        http_response_code(500);
        exit("PHP extension '$ext' is needed. Tick it in cPanel > Select PHP Version.\n");
    }
}

try {
    $started = microtime(true);
    $tar = __DIR__.'/.release.tar';
    @unlink($tar);
    (new PharData($archive))->decompress(); // release.tar
    (new PharData($tar))->extractTo(__DIR__, null, true);
    @unlink($tar);
    @unlink($archive);
    if (function_exists('opcache_reset')) {
        opcache_reset();
    }
    printf("Release unpacked in %.1fs\n", microtime(true) - $started);
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Unpack failed: '.$e->getMessage()."\n";
}
@unlink(__FILE__);
