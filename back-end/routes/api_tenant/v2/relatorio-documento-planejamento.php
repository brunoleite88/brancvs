<?php

use App\V2\Relatorio\DocumentoPlanejamento\DocumentoPlanejamentoController;
use Illuminate\Support\Facades\Route;

Route::get('relatorios/documento-planejamento/planos', [DocumentoPlanejamentoController::class, 'planos']);
Route::get('relatorios/documento-planejamento/pdf', [DocumentoPlanejamentoController::class, 'exportPdf']);
Route::get('relatorios/documento-planejamento/docx', [DocumentoPlanejamentoController::class, 'exportDocx']);
Route::get('relatorios/documento-planejamento', [DocumentoPlanejamentoController::class, 'index']);
