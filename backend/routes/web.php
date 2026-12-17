<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->away(config('eglise.frontend_url')));
