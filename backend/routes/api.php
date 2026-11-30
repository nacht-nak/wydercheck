<?php

use App\Http\Controllers\WeatherController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:60,1')->group(function () {
    Route::get('/weather', [WeatherController::class, 'show'])->name('weather.show');
    Route::get('/searches/recent', [WeatherController::class, 'recent'])->name('searches.recent');
});
