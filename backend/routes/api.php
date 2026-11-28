<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\PropertyRecommendationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\MessagingController;
use App\Http\Controllers\AccountRequestController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Login
Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1');

// Public password reset (token-based, no login required)
Route::post('/password/reset', [AuthController::class, 'resetPassword'])
    ->middleware('throttle:5,1');

// Public account request (no login required)
Route::post('/account-requests', [AccountRequestController::class, 'store'])
    ->middleware('throttle:5,1');
// Authenticated routes
Route::middleware('auth:sanctum')->group(function () {

    // Authentication routes available during first login
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/user', function (Request $request) {
        return response()->json([
            'user' => $request->user(),
        ]);
    });

    Route::post('/change-password', [AuthController::class, 'changePassword'])
        ->middleware('throttle:5,1');

    // All other protected features require the initial password to be changed
    Route::middleware('password.change')->group(function () {

        // Admin/Authority: create authorized accounts
        Route::post('/admin/users', [AuthController::class, 'createUser']);
        Route::post('/users', [AuthController::class, 'createUser']);

        Route::post('/recommendations/properties', [PropertyRecommendationController::class, 'recommend'])->middleware('throttle:20,1');
        Route::post('/ai-advisor/assess', [PropertyRecommendationController::class, 'assess'])->middleware('throttle:10,1');

        // Property viewing
        Route::get('/archived-properties', [PropertyController::class, 'archived']);
        Route::get('/properties', [PropertyController::class, 'index']);
        Route::get('/properties/{property}', [PropertyController::class, 'show']);

        // Appointments
        Route::get('/appointments', [AppointmentController::class, 'index']);
        Route::post('/appointments', [AppointmentController::class, 'store'])
            ->middleware('throttle:10,1');
        Route::get('/appointments/{appointment}', [AppointmentController::class, 'show']);
        Route::patch('/appointments/{appointment}/review', [AppointmentController::class, 'review'])
            ->middleware('throttle:30,1');
        Route::patch('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel']);
        Route::patch('/appointments/{appointment}/admin-cancel', [AppointmentController::class, 'adminCancel'])
            ->middleware('throttle:10,1');

        // Bookings
        Route::get('/bookings', [BookingController::class, 'index']);
        Route::post('/bookings', [BookingController::class, 'store'])
            ->middleware('throttle:10,1');
        Route::get('/bookings/{booking}', [BookingController::class, 'show']);
        Route::patch('/bookings/{booking}/review', [BookingController::class, 'review'])
            ->middleware('throttle:30,1');
        Route::patch('/bookings/{booking}/cancel', [BookingController::class, 'cancel']);
        Route::patch('/bookings/{booking}/admin-cancel', [BookingController::class, 'adminCancel'])
            ->middleware('throttle:10,1');

        // Payments and installments
        Route::get('/installments', [PaymentController::class, 'installments']);
        Route::get('/payments', [PaymentController::class, 'index']);
        Route::get('/payments/{payment}/receipt', [PaymentController::class, 'downloadReceipt']);
        Route::post('/payments', [PaymentController::class, 'store'])
            ->middleware('throttle:10,1');
        Route::patch('/payments/{payment}/review', [PaymentController::class, 'review'])
            ->middleware('throttle:30,1');
        Route::post('/bookings/{booking}/installments', [PaymentController::class, 'createInstallmentPlan'])
            ->middleware('throttle:10,1');

        // Refunds
        Route::get('/refunds', [RefundController::class, 'index']);
        Route::post('/bookings/{booking}/refund', [RefundController::class, 'store'])
            ->middleware('throttle:10,1');
        Route::patch('/refunds/{refund}/confirm', [RefundController::class, 'confirm'])
            ->middleware('throttle:10,1');

        // Customer and Admin Messaging
        Route::get('/messages/conversation', [MessagingController::class, 'customerConversation']);
        Route::post('/messages/conversation', [MessagingController::class, 'customerSend'])
            ->middleware('throttle:10,1');

        // Admin-only conversation management (role enforced in controller)
        Route::get('/admin/conversations', [MessagingController::class, 'adminIndex']);
        Route::get('/admin/conversations/{conversation}', [MessagingController::class, 'adminShow']);
        Route::post('/admin/conversations/{conversation}/messages', [MessagingController::class, 'adminReply'])
            ->middleware('throttle:10,1');
        // Admin-only Account Request management
        Route::get('/admin/account-requests', [AccountRequestController::class, 'adminIndex']);
        Route::get('/admin/account-requests/{accountRequest}', [AccountRequestController::class, 'adminShow']);
        Route::post('/admin/account-requests/{accountRequest}/approve', [AccountRequestController::class, 'approve'])
            ->middleware('throttle:5,1');
        Route::post('/admin/account-requests/{accountRequest}/reject', [AccountRequestController::class, 'reject'])
            ->middleware('throttle:5,1');
        // Reports
        Route::get('/reports/summary', [ReportController::class, 'summary']);

        // Property management and image management
        Route::middleware('throttle:30,1')->group(function () {
            Route::post('/properties', [PropertyController::class, 'store']);
            Route::put('/properties/{property}', [PropertyController::class, 'update']);
            Route::patch('/properties/{property}', [PropertyController::class, 'update']);
            Route::delete('/properties/{property}', [PropertyController::class, 'destroy']);

            Route::post(
                '/properties/{property}/images',
                [PropertyController::class, 'uploadImages']
            );

            Route::delete(
                '/properties/{property}/images/{image}',
                [PropertyController::class, 'deleteImage']
            );
        });
    });
});
