<?php

use App\Http\Controllers\JobOrderPhotoController;
use App\Http\Controllers\JobOrderStubController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');
Route::view('terms', 'legal.terms')->name('terms');
Route::view('privacy', 'legal.privacy')->name('privacy');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
    Route::livewire('job-orders', 'pages::job-orders.index')->name('job-orders.index');
    Route::get('job-orders/{jobOrder}/stub', JobOrderStubController::class)->name('job-orders.stub');
    Route::livewire('billing', 'pages::billing.index')->name('billing.index');
});

Route::livewire('track/{trackingCode}', 'pages::track.show')
    ->middleware('throttle:public-tracker')
    ->name('track.show');
Route::get('job-orders/photos/{photo}', JobOrderPhotoController::class)
    ->middleware('signed')
    ->name('job-orders.photos.show');

require __DIR__.'/settings.php';
