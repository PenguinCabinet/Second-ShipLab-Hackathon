<?php

use App\Http\Controllers\NotebookController;
use Illuminate\Support\Facades\Route;

Route::get('/', [NotebookController::class, 'index']);
Route::post('/answer', [NotebookController::class, 'answer']);
Route::post('/save', [NotebookController::class, 'save']);
Route::post('/estimate', [NotebookController::class, 'estimate']);
Route::post('/restart', [NotebookController::class, 'restart']);
