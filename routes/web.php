<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\ClinicalController;
use App\Http\Controllers\DeskController;
use App\Http\Controllers\DoctorApplicationController;
use App\Http\Controllers\DoctorController;
use App\Http\Controllers\DoctorPhotoController;
use App\Http\Controllers\DoctorScheduleController;
use App\Http\Controllers\Marketing;
use App\Http\Controllers\PatientDashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Security;
use App\Http\Controllers\VisitAlertController;
use Illuminate\Support\Facades\Route;

// Public routes (accessible to everyone)
Route::get('/up', function () {
    return response()->json([
        'status' => 'ok',
        'revision' => config('app.revision'),
    ])->header('Cache-Control', 'no-store');
})->withoutMiddleware('web');

Route::get('/', Marketing\ShowIndexController::class)->name('index');

Route::inertia('/forgot-password', 'auth/security', ['mode' => 'forgot'])->middleware('guest')->name('password.request');
Route::post('/forgot-password', [Security\AccountSecurityController::class, 'forgot'])
    ->middleware(['guest', 'throttle:5,1,forgot'])->name('password.email');
Route::middleware('guest')->controller(Security\AccountSecurityController::class)->group(function () {
    Route::get('/forgot-password/code', 'challenge')->name('password.code');
    Route::post('/forgot-password/code', 'confirmCode')->middleware('throttle:10,1,recovery')->name('password.confirm-code');
    Route::get('/forgot-password/new', 'newPassword')->name('password.new');
});
Route::inertia('/reset-password', 'auth/security', ['mode' => 'reset'])->middleware('guest')->name('password.reset');
Route::post('/reset-password', [Security\AccountSecurityController::class, 'reset'])
    ->middleware(['guest', 'throttle:6,1,reset'])->name('password.update');

Route::middleware('auth')->controller(Security\AccountSecurityController::class)->group(function () {
    Route::get('/verify-email', 'notice')->name('verification.notice');
    Route::post('/verify-email', 'verify')->middleware('throttle:5,10,verify')->name('verification.verify');
    Route::post('/verify-email/resend', 'resend')->middleware('throttle:3,5,resend')->name('verification.send');
    Route::put('/profile/password', 'change')->middleware('throttle:5,5,change')->name('password.change');
});

// Guest routes (only for non-authenticated users)
Route::middleware('guest')->group(function () {
    Route::inertia('/login', 'auth/account', ['register' => false])->name('login');
    Route::inertia('/register', 'auth/account', ['register' => true])->name('register');
    Route::post('/register', [Security\RegisteredUserController::class, 'store'])->middleware(['throttle:5,1,register','throttle:15,60,register-hour'])->name('register.store');
    Route::post('/login', [Security\AuthenticatedSessionController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
});

// Auth routes (only for authenticated users)
Route::middleware('auth')->group(function () {
    Route::prefix('desk')->where(['clinic' => '[1-9][0-9]*', 'id' => '[1-9][0-9]*', 'member' => '[1-9][0-9]*'])->controller(DeskController::class)->group(function () {
        Route::get('/', 'index')->name('desk.index');
        Route::get('/{clinic}', 'index')->name('desk.branch');
        Route::get('/{clinic}/slots', 'slots');
        Route::get('/{clinic}/book/{id?}', 'booking')->name('desk.booking');
        Route::post('/{clinic}/book', 'book')->middleware('throttle:30,1');
        Route::put('/{clinic}/book/{id}', 'book');
        Route::patch('/{clinic}/visits/{id}', 'change');
        Route::put('/{clinic}/settings', 'settings');
        Route::post('/{clinic}/team', 'assign')->middleware('throttle:15,1');
        Route::patch('/{clinic}/team/{member}', 'suspend');
    });

    Route::get('/verification', [DoctorApplicationController::class, 'show'])->name('verification.show');
    Route::post('/verification', [DoctorApplicationController::class, 'store'])->middleware('throttle:10,1')->middleware('verified')->name('verification.store');
    Route::get('/admin/credentials/{application}/{index}', [DoctorApplicationController::class, 'download'])->whereNumber('index')->name('credentials.download');

    Route::get('/dashboard', PatientDashboardController::class)->name('patient.dashboard');
    Route::get('/notifications', [VisitAlertController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/unread', [VisitAlertController::class, 'unread'])->name('notifications.unread');
    Route::patch('/notifications/read/{id?}', [VisitAlertController::class, 'read'])->whereNumber('id')->name('notifications.read');

    Route::get('/records', [ClinicalController::class, 'index']);
    Route::put('/appointments/{id}/consent', [ClinicalController::class, 'consent'])->whereNumber('id');
    Route::get('/doctor/records/{id}', [ClinicalController::class, 'show'])->whereNumber('id')->name('records.visit');
    Route::get('/doctor/records/{id}/shared', [ClinicalController::class, 'shared'])->whereNumber('id');
    Route::put('/doctor/records/{id}', [ClinicalController::class, 'save'])->whereNumber('id');

    // Appointments routes
    Route::get('/appointments/new', [AppointmentController::class, 'booking'])->middleware('verified')->name('appointments.new');
    Route::get('/appointments/{id}/reschedule', [AppointmentController::class, 'booking'])->whereNumber('id')->middleware('verified')->name('appointments.reschedule');
    Route::get('/appointments', [AppointmentController::class, 'index'])->name('appointments.index');
    Route::post('/appointments', [AppointmentController::class, 'store'])->middleware('verified')->name('appointments.store');

    Route::patch('/appointments/{id}', [AppointmentController::class, 'reschedule'])->whereNumber('id')->middleware('verified');
    Route::delete('/appointments/{id}', [AppointmentController::class, 'cancel'])->whereNumber('id');

    Route::get('/appointments/slots', [DoctorScheduleController::class, 'slots']);
    Route::put('/doctor/hours', [DoctorScheduleController::class, 'hours']);
    Route::post('/doctor/leaves', [DoctorScheduleController::class, 'leave']);
    Route::delete('/doctor/leaves/{id}', [DoctorScheduleController::class, 'remove'])->whereNumber('id');
    Route::patch('/doctor/visits/{id}/check-in', [DoctorScheduleController::class, 'checkIn'])->whereNumber('id')->name('doctor.visits.check-in');
    Route::patch('/doctor/visits/{id}', [DoctorScheduleController::class, 'visit'])->whereNumber('id');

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
