<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Inspector\DashboardController as InspectorDashboard;
use App\Http\Controllers\It\UserController;
use App\Http\Controllers\Police\DashboardController as PoliceDashboard;
use App\Http\Controllers\Police\ReportController as PoliceReports;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// General public: report accidents and follow them (DFD 2.0)
Route::middleware(['auth', 'role:public'])->group(function () {
    Route::get('/reports/new', [ReportController::class, 'create'])->name('reports.create');
    Route::post('/reports', [ReportController::class, 'store'])->name('reports.store');
    Route::get('/my-reports', [ReportController::class, 'mine'])->name('reports.mine');
});

// Traffic police: verify reports and open cases (DFD 2.0 to 3.0)
Route::middleware(['auth', 'role:police'])->prefix('police')->name('police.')->group(function () {
    Route::get('/', PoliceDashboard::class)->name('dashboard');
    Route::get('/reports', [PoliceReports::class, 'index'])->name('reports.index');
    Route::get('/reports/{report}', [PoliceReports::class, 'show'])->name('reports.show');
    Route::post('/reports/{report}/verify', [PoliceReports::class, 'verify'])->name('reports.verify');
    Route::post('/reports/{report}/reject', [PoliceReports::class, 'reject'])->name('reports.reject');
    Route::get('/evidence/{evidence}', [PoliceReports::class, 'evidence'])->name('evidence');
});

// Road inspectors (DFD 4.0)
Route::middleware(['auth', 'role:inspector'])->prefix('inspector')->name('inspector.')->group(function () {
    Route::get('/', InspectorDashboard::class)->name('dashboard');
});

// IT officer (DFD 1.0)
Route::middleware(['auth', 'role:it'])->prefix('it')->name('it.')->group(function () {
    Route::get('/users', [UserController::class, 'index'])->name('users');
});
