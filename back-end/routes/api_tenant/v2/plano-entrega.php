<?php

use App\V2\PlanoEntrega\Comissao\ComissaoPlanoEntregaController;
use App\V2\PlanoEntrega\Execucao\ExecucaoUnidadeController;
use App\V2\PlanoEntrega\PlanoEntregaController as PlanoEntregaV2;
use Illuminate\Support\Facades\Route;

Route::get('plano-entrega/comissao/fila', [ComissaoPlanoEntregaController::class, 'fila']);
Route::post('plano-entrega/comissao/entrega/{entregaId}/validar', [ComissaoPlanoEntregaController::class, 'validarEntrega'])->whereUuid('entregaId');
Route::get('plano-entrega/comissao/entrega/{entregaId}/historico', [ComissaoPlanoEntregaController::class, 'historicoEntrega'])->whereUuid('entregaId');
Route::post('plano-entrega/comissao/plano/{planoId}/submeter', [ComissaoPlanoEntregaController::class, 'submeterPlano'])->whereUuid('planoId');

Route::get('plano-entrega/minha-unidade/execucao', [ExecucaoUnidadeController::class, 'index']);
Route::post('plano-entrega/minha-unidade/execucao/checkin', [ExecucaoUnidadeController::class, 'registrarCheckin']);
Route::patch('plano-entrega/minha-unidade/entrega/{entregaId}/responsavel', [ExecucaoUnidadeController::class, 'delegarResponsavel'])->whereUuid('entregaId');
Route::patch('plano-entrega/entrega/{entregaId}/prazo', [ExecucaoUnidadeController::class, 'ajustarPrazo'])->whereUuid('entregaId');
Route::get('plano-entrega/minha-unidade/entrega/{entregaId}/historico', [ExecucaoUnidadeController::class, 'historico'])->whereUuid('entregaId');

Route::get('plano-entrega', [PlanoEntregaV2::class, 'buscarPorUnidade']);
Route::get('plano-entrega/avaliacao-pendente', [PlanoEntregaV2::class, 'avaliacaoPendente']);
Route::get('plano-entrega/homologacao-pendente', [PlanoEntregaV2::class, 'homologacaoPendente']);
Route::get('plano-entrega/registro-execucao-atraso', [PlanoEntregaV2::class, 'registroExecucaoAtraso']);
Route::get('plano-entrega/vigentes', [PlanoEntregaV2::class, 'vigentes']);
Route::get('plano-entrega/{planoEntregaId}/entrega', [PlanoEntregaV2::class, 'buscarEntregasPorPlano'])->whereUuid('planoEntregaId');
