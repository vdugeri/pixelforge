<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/generations')->name('home');

require __DIR__.'/domains/auth.php';
require __DIR__.'/domains/generations.php';
require __DIR__.'/domains/billing.php';
require __DIR__.'/domains/reporting.php';
