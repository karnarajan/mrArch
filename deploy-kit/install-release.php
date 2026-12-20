<?php

// Installs an uploaded release from a cPanel cron job, with no web request involved.
// The deploy workflow uploads .release.tar.gz into the app folder over FTP; this script
// (in server/, which is closed to the web) unpacks it, runs the database migrations and
// writes the outcome to .deploy-result, which the workflow reads back over FTP.
//
// cPanel > Cron Jobs, every minute:
//   /usr/local/bin/php /home/<cpanel user>/public_html/mrarch/server/install-release.php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$archive = $root.'/.release.tar.gz'; // a dot-file, so .htaccess keeps it off the web
$result = $root.'/.deploy-result';
$lock = $root.'/.deploy-lock';

// An archive from the old naming scheme holds server/.env: never leave it on the web.
@unlink($root.'/release.tar.gz');
@unlink($root.'/release.tar');

if (! is_file($archive)) {
    exit(0); // Nothing to install: the normal case for a cron run.
}
$fh = fopen($lock, 'c');
if (! $fh || ! flock($fh, LOCK_EX | LOCK_NB)) {
    exit(0); // Another run is installing.
}

@set_time_limit(900);
$log = [];
$ok = false;
$started = microtime(true);

try {
    foreach (['phar', 'zlib'] as $ext) {
        if (! extension_loaded($ext)) {
            throw new RuntimeException("PHP extension '$ext' is needed. Tick it in cPanel > Select PHP Version.");
        }
    }
    $tar = $root.'/.release.tar';
    @unlink($tar);
    (new PharData($archive))->decompress();
    (new PharData($tar))->extractTo($root, null, true);
    @unlink($tar);
    @unlink($archive);
    @unlink($root.'/_deploy.php');
    if (function_exists('opcache_reset')) {
        opcache_reset();
    }
    $log[] = sprintf('Release unpacked in %.1fs', microtime(true) - $started);

    foreach (['framework/cache/data', 'framework/views', 'framework/sessions', 'logs', 'app/private'] as $dir) {
        @mkdir(__DIR__.'/storage/'.$dir, 0755, true);
    }
    require __DIR__.'/vendor/autoload.php';
    $app = require __DIR__.'/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    $code = $kernel->call('migrate', ['--force' => true]);
    $log[] = trim($kernel->output());
    try {
        $kernel->call('optimize');
    } catch (Throwable $e) {
        $kernel->call('optimize:clear');
        $log[] = 'Caching skipped: '.$e->getMessage();
    }
    $ok = $code === 0;
    if (! $ok) {
        $log[] = "Migrations exited with code $code.";
    }
} catch (Throwable $e) {
    $log[] = 'Install failed: '.$e->getMessage();
}

file_put_contents($result, ($ok ? 'OK' : 'FAILED').' '.gmdate('c')." PHP ".PHP_VERSION."\n".implode("\n", $log)."\n");
flock($fh, LOCK_UN);
fclose($fh);
exit($ok ? 0 : 1);
