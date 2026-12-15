<?php

use App\V2\Relatorio\CartilhaAcoesSetoriais\CartilhaAcoesSetoriaisController;
use Illuminate\Support\Facades\Route;

Route::get('relatorios/cartilha-acoes-setoriais/opcoes', [CartilhaAcoesSetoriaisController::class, 'opcoes']);
Route::get('relatorios/cartilha-acoes-setoriais', [CartilhaAcoesSetoriaisController::class, 'index']);
Route::get('relatorios/cartilha-acoes-setoriais/pdf', [CartilhaAcoesSetoriaisController::class, 'exportPdf']);
Route::get('relatorios/cartilha-acoes-setoriais/docx', [CartilhaAcoesSetoriaisController::class, 'exportDocx']);
