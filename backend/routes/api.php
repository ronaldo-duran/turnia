<?php

// SPDX-License-Identifier: AGPL-3.0-only

use App\Http\Controllers\Agent\AppointmentController;
use App\Http\Controllers\Agent\AppointmentReminderController;
use App\Http\Controllers\Agent\AvailabilityController;
use App\Http\Controllers\Agent\ChannelInboxController;
use App\Http\Controllers\Agent\ContactController;
use App\Http\Controllers\Agent\HandoffController;
use App\Http\Controllers\Agent\KnowledgeDocumentController;
use App\Http\Controllers\Agent\RecordShareRequestController;
use App\Http\Controllers\Agent\SubjectController;
use App\Http\Controllers\Agent\TenantContextController;
use App\Http\Middleware\SetTenantFromHeader;
use Illuminate\Support\Facades\Route;

/*
 * API for the agent. No route here may return clinical content:
 * AgentApiNeverExposesClinicalContentTest walks all of them.
 */
Route::get('agent/channel-inboxes/{provider}/{inbox}', [ChannelInboxController::class, 'resolve'])
    ->middleware(['auth:sanctum', 'throttle:agent']);

Route::prefix('agent')->middleware(['auth:sanctum', SetTenantFromHeader::class, 'throttle:agent'])->group(function () {
    Route::get('tenant-context', TenantContextController::class);

    Route::get('contacts/by-phone/{phone}', [ContactController::class, 'byPhone']);
    Route::post('contacts', [ContactController::class, 'store']);
    Route::get('contacts/{contact}/appointments', [ContactController::class, 'appointments']);

    Route::post('subjects', [SubjectController::class, 'store']);
    Route::get('subjects/{subject}/summary', [SubjectController::class, 'summary'])->whereNumber('subject');
    Route::get('subjects/{subject}/reminders', [SubjectController::class, 'reminders'])->whereNumber('subject');
    Route::post('subjects/{subject}/record-share-requests', [RecordShareRequestController::class, 'store'])->whereNumber('subject');
    Route::get('subjects/{subject}/record-share-requests/{shareRequest}', [RecordShareRequestController::class, 'show'])->whereNumber(['subject', 'shareRequest']);

    Route::get('availability', AvailabilityController::class);

    Route::post('appointments', [AppointmentController::class, 'store']);
    Route::post('appointments/{appointment}/confirm', [AppointmentController::class, 'confirm'])->whereNumber('appointment');
    Route::post('appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])->whereNumber('appointment');
    Route::post('appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])->whereNumber('appointment');

    Route::post('appointments/claim-reminders', [AppointmentReminderController::class, 'claim']);
    Route::post('appointments/{appointment}/release-reminder', [AppointmentReminderController::class, 'release'])->whereNumber('appointment');

    Route::get('channel-inboxes', [ChannelInboxController::class, 'index']);
    Route::get('knowledge-documents', KnowledgeDocumentController::class);
    Route::post('handoffs', [HandoffController::class, 'store']);
});
