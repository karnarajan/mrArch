<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

/** Lets the deploy workflow run migrations on hosting without SSH. */
class SystemController extends Controller
{
    public function migrate(Request $request)
    {
        $key = config('mrarch.deploy_key');
        abort_unless($key && hash_equals($key, (string) $request->header('X-Deploy-Key')), 404);
        if ($missing = $this->missingExtensions()) {
            return response('Missing PHP extensions: '.implode(', ', $missing).'. Tick them in cPanel > Select PHP Version.', 500, ['Content-Type' => 'text/plain']);
        }
        foreach (['framework/cache/data', 'framework/views', 'framework/sessions', 'logs', 'app/private'] as $dir) {
            @mkdir(storage_path($dir), 0755, true);
        }
        Artisan::call('migrate', ['--force' => true]);
        $out = Artisan::output();
        // Cache config, routes and events: each API call then boots faster on shared hosting.
        try {
            Artisan::call('optimize');
            $out .= "Caches built.\n";
        } catch (\Throwable $e) {
            Artisan::call('optimize:clear');
            $out .= 'Caching skipped: '.$e->getMessage()."\n";
        }

        return response($out, 200, ['Content-Type' => 'text/plain']);
    }

    public function health()
    {
        return response()->json([
            'ok' => ! $this->missingExtensions(),
            'php' => PHP_VERSION,
            'missing_extensions' => $this->missingExtensions(),
            'time' => now()->toIso8601String(),
        ]);
    }

    private function missingExtensions(): array
    {
        $needed = ['pdo_mysql', 'mbstring', 'fileinfo', 'openssl', 'tokenizer', 'ctype', 'xml', 'dom', 'filter', 'curl'];

        return array_values(array_filter($needed, fn ($e) => ! extension_loaded($e)));
    }
}
