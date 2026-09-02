<?php

use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CalendarEventController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\FinancialReportController;
use App\Http\Controllers\Api\InvitationController;
use App\Http\Controllers\Api\LeaseController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PropertyController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\TenantController;
use App\Http\Controllers\Api\TicketController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('auth/refresh', [AuthController::class, 'refresh'])->middleware('throttle:20,1');
    Route::post('auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');
    Route::post('invitations/accept', [InvitationController::class, 'accept'])->middleware('throttle:10,1');

    Route::middleware('jwt')->group(function () {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::post('invitations', [InvitationController::class, 'store']);
        Route::get('invitations', [InvitationController::class, 'index']);
        Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy']);
        Route::patch('auth/me/profile', [AuthController::class, 'updateMyProfile']);
        Route::patch('auth/me/password', [AuthController::class, 'changePassword']);
        Route::get('dashboard', DashboardController::class);
        Route::get('calendar-events', [CalendarEventController::class, 'index']);
        Route::post('calendar-events', [CalendarEventController::class, 'store']);
        Route::patch('calendar-events/{event}', [CalendarEventController::class, 'update']);
        Route::delete('calendar-events/{event}', [CalendarEventController::class, 'destroy']);
        Route::get('settings', [SettingsController::class, 'show']);
        Route::put('settings', [SettingsController::class, 'update']);
        Route::get('audit-logs', [AuditLogController::class, 'index']);
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/mark-all-read', [NotificationController::class, 'markAllRead']);
        Route::patch('notifications/{notification}/read', [NotificationController::class, 'markRead']);
        Route::get('reports/financial.csv', [FinancialReportController::class, 'download']);
        Route::apiResource('properties', PropertyController::class);
        Route::apiResource('tenants', TenantController::class);
        Route::post('contracts/{lease}/activate-renewal', [LeaseController::class, 'activateRenewal']);
        Route::post('contracts/{lease}/renewal-draft', [LeaseController::class, 'renewalDraft']);
        Route::post('contracts/{lease}/generate-rents', [LeaseController::class, 'generateRents']);
        Route::get('contracts/{lease}/pdf', [LeaseController::class, 'downloadPdf']);
        Route::apiResource('contracts', LeaseController::class);
        Route::get('documents', [DocumentController::class, 'index']);
        Route::post('documents', [DocumentController::class, 'store']);
        Route::get('documents/{document}/download', [DocumentController::class, 'download']);
        Route::delete('documents/{document}', [DocumentController::class, 'destroy']);
        Route::get('payments', [PaymentController::class, 'index']);
        Route::post('payments', [PaymentController::class, 'store']);
        Route::apiResource('expenses', ExpenseController::class)->except(['show']);
        Route::get('tickets', [TicketController::class, 'index']);
        Route::post('tickets', [TicketController::class, 'store']);
        Route::get('tickets/{ticket}', [TicketController::class, 'show']);
        Route::patch('tickets/{ticket}', [TicketController::class, 'update']);
        Route::post('tickets/{ticket}/messages', [TicketController::class, 'storeMessage']);
    });
});
