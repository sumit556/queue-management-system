<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\StaffTicketController;
use App\Http\Controllers\Api\TicketController;
use Illuminate\Support\Facades\Route;

Route::post('/tickets', [TicketController::class, 'store']);
Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket');

Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/staff/tickets', [StaffTicketController::class, 'index']);
    Route::post('/staff/tickets/call-next', [StaffTicketController::class, 'callNext']);
    Route::post('/staff/tickets/{ticket}/complete', [StaffTicketController::class, 'complete'])->whereNumber('ticket');
    Route::post('/staff/tickets/{ticket}/skip', [StaffTicketController::class, 'skip'])->whereNumber('ticket');
});
