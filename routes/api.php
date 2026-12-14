<?php

use App\Http\Controllers\DeviceReferenceController;
use App\Http\Controllers\EvaluationController;
use Illuminate\Support\Facades\Route;

Route::get('/evaluations', [EvaluationController::class, 'index']);
Route::get('/evaluations/export', [EvaluationController::class, 'export']);
Route::post('/evaluations', [EvaluationController::class, 'store']);
Route::patch('/evaluations/{evaluation}/status', [EvaluationController::class, 'updateStatus']);
Route::patch('/evaluations/{evaluation}/reception', [EvaluationController::class, 'updateReception']);
Route::delete('/evaluations/{evaluation}', [EvaluationController::class, 'destroy']);

Route::get('/device-references', [DeviceReferenceController::class, 'index']);
Route::post('/device-references', [DeviceReferenceController::class, 'store']);
Route::delete('/device-references/{deviceReference}', [DeviceReferenceController::class, 'destroy']);
