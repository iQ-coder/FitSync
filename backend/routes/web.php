<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    // Online, the built React app is copied into public/ and served from the same address.
    if (is_file($app = public_path('index.html'))) {
        return response()->file($app, ['Cache-Control' => 'no-cache']);
    }

    return view('welcome');
});
