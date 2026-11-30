<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'name' => config('app.name'),
        'status' => 'ok',
        'endpoints' => ['GET /api/weather?city={name}', 'GET /api/weather?lat={lat}&lon={lon}', 'GET /api/searches/recent', 'GET /up'],
    ]);
});
