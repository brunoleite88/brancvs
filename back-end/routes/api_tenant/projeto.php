<?php

use App\Http\Controllers\ProjetoController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum'])->prefix('Projeto')->group(function () {
    Route::get('{id}/marcos', [ProjetoController::class, 'listarMarcos']);
    Route::post('{id}/marcos', [ProjetoController::class, 'salvarMarco']);
    Route::delete('{id}/marcos/{marcoId}', [ProjetoController::class, 'excluirMarco']);
    defaultRoutes(ProjetoController::class);
});
