<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EWayBillController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\LedgerController;
use App\Http\Controllers\ManualVerificationController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit')->middleware('throttle:login');
    Route::get('/otp', [AuthController::class, 'showOtp'])->name('otp.form');
    Route::post('/otp', [AuthController::class, 'verifyOtp'])->name('otp.verify')->middleware('throttle:otp');
    Route::get('/forgot-password', [PasswordController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [PasswordController::class, 'sendReset'])->name('password.email')->middleware('throttle:password-reset');
    Route::get('/reset-password/{token}', [PasswordController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [PasswordController::class, 'reset'])->name('password.update');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard')->middleware('can:view-dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::resource('customers', CustomerController::class)->except(['destroy'])->middleware('can:view-customers');
    Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy')->middleware('can:manage-customers');
    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index')->middleware('can:view-invoices');
    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show')->middleware('can:view-invoices');
    Route::post('/invoices/{invoice}/withdraw', [InvoiceController::class, 'withdraw'])->name('invoices.withdraw')->middleware('can:withdraw-invoices');
    Route::resource('ledgers', LedgerController::class)->only(['index', 'show'])->middleware('can:view-ledgers');
    Route::get('/verification/manual', [ManualVerificationController::class, 'index'])->name('manual-verification.index')->middleware('can:view-manual-verification');
    Route::get('/verification/manual/{case}', [ManualVerificationController::class, 'show'])->name('manual-verification.show')->middleware('can:view-manual-verification');
    Route::post('/verification/manual/{case}/submit', [ManualVerificationController::class, 'submit'])->name('manual-verification.submit')->middleware('can:verify-manual-invoices');
    Route::post('/verification/manual/{case}/checker', [ManualVerificationController::class, 'checkerDecision'])->name('manual-verification.checker')->middleware('can:approve-manual-invoices');
    Route::get('/settings/users', [UserManagementController::class, 'index'])->name('users.index')->middleware('can:manage-users');
    Route::get('/settings/users/create', [UserManagementController::class, 'create'])->name('users.create')->middleware('can:manage-users');
    Route::post('/settings/users', [UserManagementController::class, 'store'])->name('users.store')->middleware('can:manage-users');
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index')->middleware('can:manage-platform-settings');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update')->middleware('can:manage-platform-settings');
    Route::get('/settings/health', [SettingsController::class, 'health'])->name('settings.health')->middleware('can:manage-integrations');
    Route::get('/settings/audit', [SettingsController::class, 'audit'])->name('settings.audit')->middleware('can:view-audit');
    Route::get('/eway-bills', [EWayBillController::class, 'index'])->name('eway-bills.index')->middleware('can:view-invoices');
    Route::post('/eway-bills/lookup', [EWayBillController::class, 'lookup'])->name('eway-bills.lookup')->middleware(['can:view-invoices', 'throttle:ewaybill-lookup']);
});

Route::get('/', fn () => Auth::check()
    ? redirect()->route('dashboard')
    : redirect()->route('login'));
