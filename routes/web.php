<?php

use Illuminate\Support\Facades\Route;

Route::get('/up', function () {
    return response()->json([
        'status' => 'ok',
        'revision' => config('app.revision'),
    ])->header('Cache-Control', 'no-store');
})->withoutMiddleware('web');
