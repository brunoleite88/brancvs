<?php

use App\V2\GestaoRiscos\GestaoRiscosController;
use Illuminate\Support\Facades\Route;

Route::get('gestao-riscos', [GestaoRiscosController::class, 'index']);
Route::get('gestao-riscos/entregas', [GestaoRiscosController::class, 'entregasCatalogo']);
Route::get('gestao-riscos/relatorio/pdf', [GestaoRiscosController::class, 'exportPdf']);
Route::get('gestao-riscos/relatorio/docx', [GestaoRiscosController::class, 'exportDocx']);
Route::get('gestao-riscos/riscos/{id}', [GestaoRiscosController::class, 'show']);
Route::post('gestao-riscos/riscos', [GestaoRiscosController::class, 'store']);
Route::put('gestao-riscos/riscos/{id}', [GestaoRiscosController::class, 'update']);
Route::delete('gestao-riscos/riscos/{id}', [GestaoRiscosController::class, 'destroy']);
Route::post('gestao-riscos/riscos/{id}/revisoes', [GestaoRiscosController::class, 'registrarRevisao']);
Route::post('gestao-riscos/riscos/{id}/contingencias/{contingenciaId}/status', [GestaoRiscosController::class, 'atualizarContingencia']);
Route::post('gestao-riscos/riscos/{id}/incidentes', [GestaoRiscosController::class, 'registrarIncidente']);
Route::post('gestao-riscos/medidas/{medidaId}/converter-entrega', [GestaoRiscosController::class, 'converterMedidaEmEntrega']);
Route::post('gestao-riscos/sincronizar-alertas', [GestaoRiscosController::class, 'sincronizarAlertas']);
