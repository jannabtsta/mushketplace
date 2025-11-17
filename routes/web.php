<?php

use Illuminate\Support\Facades\Route;

// Do not match any path starting with 'api'
Route::get('{any}', function () {
    return view('welcome');
})->where('any', '^(?!api).*$');
