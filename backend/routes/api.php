<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\StaffTicketController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/tickets', [TicketController::class, 'store']);
Route::get('/tickets/{ticket}', [TicketController::class, 'show']);

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', fn (Request $request) => $request->user());

Route::get('/staff/tickets', [StaffTicketController::class, 'index']);
    Route::post('/staff/tickets/call-next', [StaffTicketController::class, 'callNext']);
    Route::post('/staff/tickets/{ticket}/complete', [StaffTicketController::class, 'complete']);
    Route::post('/staff/tickets/{ticket}/skip', [StaffTicketController::class, 'skip']);
    });
