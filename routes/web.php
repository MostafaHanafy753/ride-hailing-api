<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// This service has no web UI. Anything that lands here gets told where the API
// and its generated documentation live.
Route::get('/', fn () => response()->json([
    'name' => config('app.name'),
    'api' => url('/api/v1'),
    'docs' => url('/docs/api'),
]));
