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
        foreach (['framework/cache/data', 'framework/views', 'framework/sessions', 'logs', 'app/private'] as $dir) {
            @mkdir(storage_path($dir), 0755, true);
        }
        Artisan::call('migrate', ['--force' => true]);

        return response(Artisan::output(), 200, ['Content-Type' => 'text/plain']);
    }

    public function health()
    {
        return response()->json(['ok' => true, 'php' => PHP_VERSION, 'time' => now()->toIso8601String()]);
    }
}
