<?php

use App\Http\Controllers\ApprovalRequestController;
use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

// 認証不要
Route::post('/login', [AuthController::class, 'login']);

// 認証必要
Route::middleware('auth:sanctum')->group(function () {
    // 認証
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    // 申請 CRUD
    Route::apiResource('approval-requests', ApprovalRequestController::class)
        ->only(['index', 'show', 'store', 'update']);

    // 申請アクション
    Route::post('/approval-requests/{approval_request}/submit', [ApprovalRequestController::class, 'submit']);
    Route::post('/approval-requests/{approval_request}/approve', [ApprovalRequestController::class, 'approve']);
    Route::post('/approval-requests/{approval_request}/reject', [ApprovalRequestController::class, 'reject']);
    Route::post('/approval-requests/{approval_request}/cancel', [ApprovalRequestController::class, 'cancel']);
});
