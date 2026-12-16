<?php

use App\Http\Controllers\PilarBscController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum'])->prefix('PilarBsc')->group(function () {
    defaultRoutes(PilarBscController::class);
});
