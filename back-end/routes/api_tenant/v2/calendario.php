<?php

use App\V2\Calendario\CalendarioController;
use Illuminate\Support\Facades\Route;

Route::prefix('calendario')->group(function () {
    Route::get('/', [CalendarioController::class, 'index']);
});
