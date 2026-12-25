<?php

use App\Http\Controllers\DoctorApplicationController;
use App\Http\Controllers\DoctorController;
use App\Http\Controllers\DoctorPhotoController;
use App\Http\Controllers\Marketing;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Security;
use Illuminate\Support\Facades\Route;

// Public routes (accessible to everyone)
Route::get('/up', function () {
    return response()->json([
        'status' => 'ok',
        'revision' => config('app.revision'),
    ])->header('Cache-Control', 'no-store');
})->withoutMiddleware('web');

Route::get('/', Marketing\ShowIndexController::class)->name('index');

// Guest routes (only for non-authenticated users)
Route::middleware('guest')->group(function () {
    Route::inertia('/login', 'auth/account', ['register' => false])->name('login');
    Route::inertia('/register', 'auth/account', ['register' => true])->name('register');
    Route::post('/register', [Security\RegisteredUserController::class, 'store'])->middleware('throttle:10,1')->name('register.store');
    Route::post('/login', [Security\AuthenticatedSessionController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
});

// Auth routes (only for authenticated users)
Route::middleware('auth')->group(function () {
    Route::get('/verification', [DoctorApplicationController::class, 'show'])->name('verification.show');
    Route::post('/verification', [DoctorApplicationController::class, 'store'])->middleware('throttle:10,1')->name('verification.store');
    Route::get('/admin/credentials/{application}/{index}', [DoctorApplicationController::class, 'download'])->whereNumber('index')->name('credentials.download');

    // Doctors routes
    Route::get('/doctors', [DoctorController::class, 'index'])->name('doctors.index');
    Route::get('/doctors/{doctor}/photo', [DoctorPhotoController::class, 'show'])->whereNumber('doctor')->name('doctors.photo');
    Route::get('/doctors/{id}', [DoctorController::class, 'show'])->name('doctors.show');

    // Profile routes
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::post('/profile/photo', [DoctorPhotoController::class, 'store'])->middleware('throttle:10,1')->name('profile.photo.store');
    Route::delete('/profile/photo', [DoctorPhotoController::class, 'destroy'])->name('profile.photo.destroy');
    Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::delete('/logout', [Security\AuthenticatedSessionController::class, 'destroy'])->middleware('auth')->name('logout');
