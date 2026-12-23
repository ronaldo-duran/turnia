<?php

// SPDX-License-Identifier: AGPL-3.0-only

use App\Http\Controllers\Admin\TenantController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Panel;
use App\Http\Middleware\SetTenantFromUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (Request $request) => redirect($request->user() ? LoginController::home($request->user()) : route('login')));

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:login');
});
Route::post('logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::prefix('admin')->name('admin.')->middleware('auth')->group(function () {
    Route::resource('tenants', TenantController::class)->except('show');
});

Route::prefix('panel')->name('panel.')->middleware(['auth', SetTenantFromUser::class])->group(function () {
    Route::get('/', Panel\DashboardController::class)->name('dashboard');

    Route::resource('services', Panel\ServiceController::class)->except('show');
    Route::resource('professionals', Panel\ProfessionalController::class)->except(['show', 'destroy']);
    Route::resource('time-offs', Panel\TimeOffController::class)->only(['index', 'store', 'destroy']);
    Route::resource('users', Panel\UserController::class)->except(['show', 'destroy']);
    Route::resource('contacts', Panel\ContactController::class)->except('destroy');
    Route::get('subjects/lookup', [Panel\SubjectController::class, 'lookup'])->name('subjects.lookup');
    Route::resource('subjects', Panel\SubjectController::class)->except('destroy');
    Route::resource('knowledge', Panel\KnowledgeDocumentController::class)->except('show');

    Route::controller(Panel\AppointmentController::class)->prefix('appointments')->name('appointments.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('events', 'events')->name('events');
        Route::get('slots', 'slots')->name('slots');
        Route::post('/', 'store')->name('store');
        Route::patch('{appointment}/move', 'move')->name('move');
        Route::patch('{appointment}/status', 'status')->name('status');
    });

    Route::resource('subjects.service-records', Panel\ServiceRecordController::class)->only(['store', 'update', 'destroy'])->shallow();
    Route::get('service-records', [Panel\ServiceRecordController::class, 'index'])->name('service-records.index');
    Route::resource('subjects.vaccinations', Panel\VaccinationController::class)->only(['store', 'destroy'])->shallow();
    Route::get('vaccinations', [Panel\VaccinationController::class, 'index'])->name('vaccinations.index');
    Route::resource('subjects.reminders', Panel\ReminderController::class)->only(['store', 'update', 'destroy'])->shallow();
    Route::get('reminders', [Panel\ReminderController::class, 'index'])->name('reminders.index');

    Route::get('handoffs', [Panel\HandoffController::class, 'index'])->name('handoffs.index');
    Route::patch('handoffs/{handoff}/resolve', [Panel\HandoffController::class, 'resolve'])->name('handoffs.resolve');

    Route::controller(Panel\ClinicalRecordController::class)->name('clinical.')->group(function () {
        Route::get('subjects/{subject}/clinical', 'index')->name('index');
        Route::get('subjects/{subject}/clinical/create', 'create')->name('create');
        Route::post('subjects/{subject}/clinical', 'store')->name('store');
        Route::get('subjects/{subject}/clinical/pdf', 'pdf')->name('pdf');
        Route::get('clinical/access-log', 'accessLog')->name('access-log');
        Route::get('clinical/{record}', 'show')->name('show');
        Route::get('clinical/{record}/edit', 'edit')->name('edit');
        Route::put('clinical/{record}', 'update')->name('update');
        Route::post('clinical/{record}/sign', 'sign')->name('sign');
        Route::post('clinical/{record}/addenda', 'addendum')->name('addendum');
    });

    Route::controller(Panel\RecordShareController::class)->name('shares.')->group(function () {
        Route::get('record-shares', 'index')->name('index');
        Route::post('subjects/{subject}/record-shares', 'store')->name('store');
        Route::post('record-shares/{share}/approve', 'approve')->name('approve');
        Route::post('record-shares/{share}/reject', 'reject')->name('reject');
        Route::post('record-shares/{share}/send', 'send')->name('send');
        Route::post('record-shares/{share}/mark-sent', 'markSent')->name('mark-sent');
        Route::get('record-shares/{share}/pdf', 'pdf')->name('pdf');
    });
});
