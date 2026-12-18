<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Comissao;

use App\Exceptions\ValidateException;
use App\Models\PlanejamentoJanelaElaboracao;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaValidacao;
use App\Models\Usuario;
use App\V2\PlanoEntrega\Prazo\PrazoAcaoSyncService;
use App\Services\StatusService;
use Illuminate\Support\Facades\DB;

class ComissaoPlanoEntregaService
{
    public const CRITERIOS_OBJETIVOS = [
        [
            'campo' => 'criterio_alinhamento_estrategico',
            'titulo' => 'Alinhamento Estratégico (Objetivos/KRs)',
            'descricao' => 'Aderência direta da entrega aos Objetivos e Key Results do Planejamento Estratégico vinculados.',
            'peso' => 30,
        ],
        [
            'campo' => 'criterio_relevancia_meta',
            'titulo' => 'Relevância e Impacto na Meta',
            'descricao' => 'Grau de contribuição mensurável da ação setorial para o alcance das metas institucionais.',
            'peso' => 25,
        ],
        [
            'campo' => 'criterio_exequibilidade',
            'titulo' => 'Exequibilidade e Coerência',
            'descricao' => 'Compatibilidade entre cronograma, escopo proposto e capacidade operacional da unidade.',
            'peso' => 20,
        ],
        [
            'campo' => 'criterio_clareza_indicador',
            'titulo' => 'Clareza de Entregável e Aferição',
            'descricao' => 'Objetividade do entregável, destinatário definido e facilidade de verificação do cumprimento.',
            'peso' => 15,
        ],
        [
            'campo' => 'criterio_abrangencia_transversal',
            'titulo' => 'Abrangência e Mitigação de Riscos',
            'descricao' => 'Benefício intersetorial, alcance institucional ou resposta a riscos estratégicos prioritários.',
            'peso' => 10,
        ],
    ];

    public function __construct(
        private readonly ComissaoAuthorization $authorization,
    ) {}

    public function listarFila(array $filtros, Usuario $usuario): array
    {
        $janelas = PlanejamentoJanelaElaboracao::query()
            ->with('planejamento:id,nome,data_inicio,data_fim')
            ->whereNull('deleted_at')
            ->orderByDesc('data_inicio_elaboracao')
            ->get();

        $janelaSelecionadaId = $filtros['janela_elaboracao_id'] ?? null;

        $planosQuery = PlanoEntrega::query()
            ->with([
                'unidade:id,sigla,nome,unidade_pai_id',
                'planejamento:id,nome,data_inicio,data_fim',
                'janelaElaboracao',
                'criador:id,nome',
                'entregas' => function ($q) {
                    $q->whereNull('deleted_at')->orderBy('created_at');
                },
                'entregas.entrega:id,nome,tipo_indicador',
                'entregas.objetivos.objetivo:id,nome,sequencia,integra_okr,eixo_tematico_id,objetivo_pai_id,objetivo_superior_id,periodicidade,meta_final,unidade_medida,ano_meta_final',
                'entregas.objetivos.objetivo.eixoTematico:id,nome,cor,pilar_bsc_id',
                'entregas.objetivos.objetivo.eixoTematico.pilarBsc:id,nome,cor,ordem',
                'entregas.objetivos.objetivo.objetivoPai:id,nome,eixo_tematico_id',
                'entregas.objetivos.objetivo.objetivoPai.eixoTematico:id,nome,cor,pilar_bsc_id',
                'entregas.objetivos.objetivo.objetivoPai.eixoTematico.pilarBsc:id,nome,cor,ordem',
                'entregas.objetivos.objetivo.objetivoSuperior:id,nome,eixo_tematico_id',
                'entregas.objetivos.objetivo.objetivoSuperior.eixoTematico:id,nome,cor,pilar_bsc_id',
                'entregas.objetivos.objetivo.objetivoSuperior.eixoTematico.pilarBsc:id,nome,cor,ordem',
                'entregas.validador:id,nome',
                'entregas.validacoes' => function ($q) {
                    $q->whereNull('deleted_at')->orderByDesc('created_at');
                },
                'entregas.validacoes.avaliador:id,nome',
            ])
            ->whereNotNull('janela_elaboracao_id')
            ->whereNull('deleted_at')
            ->whereNull('data_arquivamento')
            ->where('status', '!=', 'CANCELADO')
            ->orderByRaw("CASE status WHEN 'HOMOLOGANDO' THEN 1 WHEN 'INCLUIDO' THEN 2 WHEN 'ATIVO' THEN 3 ELSE 4 END")
            ->orderByDesc('updated_at');

        if (!empty($janelaSelecionadaId)) {
            $planosQuery->where('janela_elaboracao_id', $janelaSelecionadaId);
        }
        if (!empty($filtros['planejamento_id'])) {
            $planosQuery->where('planejamento_id', $filtros['planejamento_id']);
        }
        if (!empty($filtros['unidade_id'])) {
            $planosQuery->where('unidade_id', $filtros['unidade_id']);
        }

        $planos = $planosQuery->get();

        $filtroStatusValidacao = $filtros['status_validacao'] ?? null;
        $filtroImpacto = $filtros['impacto_classificacao'] ?? null;
        $filtroObjetivoId = $filtros['objetivo_id'] ?? null;
        $filtroBusca = mb_strtolower(trim((string) ($filtros['busca'] ?? '')));

        $resumo = [
            'total_planos' => $planos->count(),
            'planos_homologando' => $planos->where('status', 'HOMOLOGANDO')->count(),
            'planos_incluido' => $planos->where('status', 'INCLUIDO')->count(),
            'planos_ativos' => $planos->where('status', 'ATIVO')->count(),
            'planos_legado' => PlanoEntrega::whereNull('janela_elaboracao_id')->whereNull('deleted_at')->count(),
            'total_entregas' => 0,
            'pendentes_analise' => 0,
            'aprovadas' => 0,
            'devolvidas_ressalva' => 0,
            'rascunhos' => 0,
            'score_medio_impacto' => null,
        ];

        $scores = [];
        $unidadesDisponiveis = [];
        $objetivosDisponiveis = [];
        $itensPlanos = [];

        foreach ($planos as $plano) {
            if ($plano->unidade) {
                $unidadesDisponiveis[$plano->unidade->id] = [
                    'id' => $plano->unidade->id,
                    'sigla' => $plano->unidade->sigla,
                    'nome' => $plano->unidade->nome,
                ];
            }

            $entregasSerializadas = [];
            $resumoPlanoEntregas = [
                'total' => 0,
                'pendentes' => 0,
                'aprovadas' => 0,
                'devolvidas' => 0,
                'rascunhos' => 0,
            ];

            foreach ($plano->entregas as $entrega) {
                $resumo['total_entregas']++;
                $resumoPlanoEntregas['total']++;

                $stVal = $entrega->status_validacao ?? 'RASCUNHO';
                if (in_array($stVal, ['AGUARDANDO_VALIDACAO', 'CORRIGIDA'], true)) {
                    $resumo['pendentes_analise']++;
                    $resumoPlanoEntregas['pendentes']++;
                } elseif ($stVal === 'APROVADA') {
                    $resumo['aprovadas']++;
                    $resumoPlanoEntregas['aprovadas']++;
                } elseif ($stVal === 'DEVOLVIDA_RESSALVA') {
                    $resumo['devolvidas_ressalva']++;
                    $resumoPlanoEntregas['devolvidas']++;
                } else {
                    $resumo['rascunhos']++;
                    $resumoPlanoEntregas['rascunhos']++;
                }

                if ($entrega->impacto_score !== null) {
                    $scores[] = (float) $entrega->impacto_score;
                }

                $objetivosEntrega = [];
                $objetivoIdsEntrega = [];
                foreach ($entrega->objetivos as $vinculo) {
                    if ($vinculo->objetivo) {
                        $obj = $vinculo->objetivo;
                        $objId = $obj->id;
                        $objPai = $obj->objetivoPai ?? $obj->objetivoSuperior;
                        $eixo = $obj->eixoTematico ?? $objPai?->eixoTematico;
                        $pilar = $eixo?->pilarBsc;
                        $objetivoIdsEntrega[] = $objId;
                        $objetivoItem = [
                            'id' => $objId,
                            'nome' => $obj->nome,
                            'integra_okr' => (bool) $obj->integra_okr,
                            'eixo' => $eixo?->nome,
                            'eixo_cor' => $eixo?->cor,
                            'pilar_bsc' => $pilar?->nome,
                            'pilar_bsc_cor' => $pilar?->cor,
                            'objetivo_pai' => $objPai?->nome,
                            'periodicidade' => $obj->periodicidade,
                            'meta_final' => $obj->meta_final !== null ? (float) $obj->meta_final : null,
                            'unidade_medida' => $obj->unidade_medida,
                            'ano_meta_final' => $obj->ano_meta_final,
                        ];
                        $objetivosEntrega[] = $objetivoItem;
                        $objetivosDisponiveis[$objId] = $objetivoItem;
                    }
                }

                if ($filtroStatusValidacao && $stVal !== $filtroStatusValidacao) {
                    continue;
                }
                if ($filtroImpacto && $entrega->impacto_classificacao !== $filtroImpacto) {
                    continue;
                }
                if ($filtroObjetivoId && !in_array($filtroObjetivoId, $objetivoIdsEntrega, true)) {
                    continue;
                }
                if ($filtroBusca !== '') {
                    $haystack = mb_strtolower(
                        ($plano->nome ?? '') . ' ' .
                        ($plano->unidade?->sigla ?? '') . ' ' .
                        ($plano->unidade?->nome ?? '') . ' ' .
                        ($entrega->descricao ?? '') . ' ' .
                        ($entrega->descricao_entrega ?? '') . ' ' .
                        ($entrega->destinatario ?? '')
                    );
                    if (!str_contains($haystack, $filtroBusca)) {
                        continue;
                    }
                }

                $ultimaValidacao = $entrega->validacoes->first();
                $entregasSerializadas[] = [
                    'id' => $entrega->id,
                    'plano_entrega_id' => $plano->id,
                    'descricao' => $entrega->descricao,
                    'descricao_entrega' => $entrega->descricao_entrega,
                    'descricao_meta' => $entrega->descricao_meta,
                    'destinatario' => $entrega->destinatario,
                    'data_inicio' => $entrega->data_inicio,
                    'data_fim' => $entrega->data_fim,
                    'prazo_texto' => PrazoAcaoSyncService::extrairPrazoTextoEntrega($entrega),
                    'meta' => $entrega->meta,
                    'progresso_esperado' => $entrega->progresso_esperado,
                    'modelo_entrega' => $entrega->entrega?->nome,
                    'homologado' => (bool) $entrega->homologado,
                    'status_validacao' => $stVal,
                    'parecer_comissao' => $entrega->parecer_comissao,
                    'impacto_score' => $entrega->impacto_score !== null ? (float) $entrega->impacto_score : null,
                    'impacto_classificacao' => $entrega->impacto_classificacao,
                    'validado_por_nome' => $entrega->validador?->nome,
                    'validado_at' => $entrega->validado_at?->toIso8601String(),
                    'objetivos' => $objetivosEntrega,
                    'ultimo_criterios' => $ultimaValidacao ? [
                        'criterio_alinhamento_estrategico' => $ultimaValidacao->criterio_alinhamento_estrategico,
                        'criterio_relevancia_meta' => $ultimaValidacao->criterio_relevancia_meta,
                        'criterio_exequibilidade' => $ultimaValidacao->criterio_exequibilidade,
                        'criterio_clareza_indicador' => $ultimaValidacao->criterio_clareza_indicador,
                        'criterio_abrangencia_transversal' => $ultimaValidacao->criterio_abrangencia_transversal,
                    ] : null,
                    'historico_validacoes' => $entrega->validacoes->map(fn(PlanoEntregaEntregaValidacao $v) => [
                        'id' => $v->id,
                        'acao' => $v->acao,
                        'avaliador_nome' => $v->avaliador?->nome,
                        'score_impacto' => $v->score_impacto !== null ? (float) $v->score_impacto : null,
                        'classificacao_impacto' => $v->classificacao_impacto,
                        'criterio_alinhamento_estrategico' => $v->criterio_alinhamento_estrategico,
                        'criterio_relevancia_meta' => $v->criterio_relevancia_meta,
                        'criterio_exequibilidade' => $v->criterio_exequibilidade,
                        'criterio_clareza_indicador' => $v->criterio_clareza_indicador,
                        'criterio_abrangencia_transversal' => $v->criterio_abrangencia_transversal,
                        'parecer' => $v->parecer,
                        'ressalvas' => $v->ressalvas,
                        'resposta_unidade' => $v->resposta_unidade,
                        'created_at' => $v->created_at?->toIso8601String(),
                    ])->values()->all(),
                ];
            }

            if (empty($entregasSerializadas) && ($filtroStatusValidacao || $filtroImpacto || $filtroObjetivoId || $filtroBusca !== '')) {
                continue;
            }

            $itensPlanos[] = [
                'id' => $plano->id,
                'numero' => $plano->numero,
                'nome' => $plano->nome,
                'status' => $plano->status,
                'data_inicio' => $plano->data_inicio,
                'data_fim' => $plano->data_fim,
                'unidade_id' => $plano->unidade_id,
                'unidade_sigla' => $plano->unidade?->sigla,
                'unidade_nome' => $plano->unidade?->nome,
                'planejamento_id' => $plano->planejamento_id,
                'planejamento_nome' => $plano->planejamento?->nome,
                'janela_elaboracao_id' => $plano->janela_elaboracao_id,
                'janela_titulo' => $plano->janelaElaboracao?->titulo,
                'janela_status' => $plano->janelaElaboracao?->status,
                'criador_nome' => $plano->criador?->nome,
                'resumo_entregas' => $resumoPlanoEntregas,
                'entregas' => $entregasSerializadas,
            ];
        }

        if (!empty($scores)) {
            $resumo['score_medio_impacto'] = round(array_sum($scores) / count($scores), 1);
        }

        return [
            'resumo' => $resumo,
            'criterios_objetivos' => self::CRITERIOS_OBJETIVOS,
            'janelas' => $janelas->map(fn($j) => [
                'id' => $j->id,
                'titulo' => $j->titulo,
                'planejamento_id' => $j->planejamento_id,
                'planejamento_nome' => $j->planejamento?->nome,
                'status' => $j->status,
                'data_inicio_elaboracao' => $j->data_inicio_elaboracao?->toIso8601String(),
                'data_fim_elaboracao' => $j->data_fim_elaboracao?->toIso8601String(),
                'data_fim_validacao' => $j->data_fim_validacao?->toIso8601String(),
                'prazo_correcao_ressalvas' => $j->prazo_correcao_ressalvas?->toIso8601String(),
            ])->values()->all(),
            'filtros_disponiveis' => [
                'unidades' => array_values($unidadesDisponiveis),
                'objetivos' => array_values($objetivosDisponiveis),
            ],
            'planos' => $itensPlanos,
            'permissoes' => $this->authorization->resumoPermissoes($usuario),
        ];
    }

    public function validarEntrega(string $entregaId, array $dados, Usuario $usuario): array
    {
        $decisao = $dados['decisao'];
        $ressalvas = trim((string) ($dados['ressalvas'] ?? ''));
        $parecer = trim((string) ($dados['parecer'] ?? ''));

        if ($decisao === 'DEVOLVER_RESSALVA' && $ressalvas === '') {
            throw new ValidateException('Ao devolver uma ação/entrega com ressalvas, é obrigatório descrever as ressalvas para correção pela unidade.', 422);
        }

        $impacto = PlanoEntregaEntregaValidacao::calcularImpacto($dados);

        return DB::transaction(function () use ($entregaId, $decisao, $ressalvas, $parecer, $dados, $impacto, $usuario) {
            $entrega = PlanoEntregaEntrega::with('planoEntrega.janelaElaboracao')->findOrFail($entregaId);
            $plano = $entrega->planoEntrega;

            if (!$plano || empty($plano->janela_elaboracao_id)) {
                throw new ValidateException('Esta entrega pertence a um plano legado sem janela de elaboração vinculada.', 422);
            }

            if (in_array($plano->status, ['CONCLUIDO', 'AVALIADO', 'CANCELADO'], true) || !empty($plano->data_arquivamento)) {
                throw new ValidateException('Não é possível validar entregas de um plano já concluído, avaliado, cancelado ou arquivado.', 422);
            }

            $agora = now();
            if ($decisao === 'APROVAR') {
                $entrega->status_validacao = 'APROVADA';
                $entrega->homologado = 1;
                $entrega->parecer_comissao = $parecer !== '' ? $parecer : 'Aprovada pela Comissão de Planejamento.';
                $acaoLog = 'APROVADA';
            } else {
                $entrega->status_validacao = 'DEVOLVIDA_RESSALVA';
                $entrega->homologado = 0;
                $entrega->parecer_comissao = $ressalvas;
                $acaoLog = 'DEVOLVIDA_RESSALVA';
            }

            $entrega->impacto_score = $impacto['score_impacto'];
            $entrega->impacto_classificacao = $impacto['classificacao_impacto'];
            $entrega->validado_por_id = $usuario->id;
            $entrega->validado_at = $agora;
            $entrega->save();

            PlanoEntregaEntregaValidacao::create([
                'plano_entrega_id' => $plano->id,
                'plano_entrega_entrega_id' => $entrega->id,
                'janela_elaboracao_id' => $plano->janela_elaboracao_id,
                'avaliador_id' => $usuario->id,
                'acao' => $acaoLog,
                'criterio_alinhamento_estrategico' => (int) $dados['criterio_alinhamento_estrategico'],
                'criterio_relevancia_meta' => (int) $dados['criterio_relevancia_meta'],
                'criterio_exequibilidade' => (int) $dados['criterio_exequibilidade'],
                'criterio_clareza_indicador' => (int) $dados['criterio_clareza_indicador'],
                'criterio_abrangencia_transversal' => (int) $dados['criterio_abrangencia_transversal'],
                'score_impacto' => $impacto['score_impacto'],
                'classificacao_impacto' => $impacto['classificacao_impacto'],
                'parecer' => $parecer !== '' ? $parecer : null,
                'ressalvas' => $decisao === 'DEVOLVER_RESSALVA' ? $ressalvas : null,
            ]);

            $novoStatusPlano = $this->sincronizarStatusPlanoAposValidacao($plano, $usuario);

            return [
                'entrega_id' => $entrega->id,
                'status_validacao' => $entrega->status_validacao,
                'homologado' => (bool) $entrega->homologado,
                'impacto_score' => $impacto['score_impacto'],
                'impacto_classificacao' => $impacto['classificacao_impacto'],
                'plano_status' => $novoStatusPlano,
            ];
        });
    }

    public function reenviarPlanoAposRessalvas(string $planoId, array $dados, Usuario $usuario): array
    {
        return DB::transaction(function () use ($planoId, $dados, $usuario) {
            $plano = PlanoEntrega::with(['janelaElaboracao', 'entregas' => fn($q) => $q->whereNull('deleted_at')])->findOrFail($planoId);
            if (empty($plano->janela_elaboracao_id)) {
                throw new ValidateException('Este plano não está vinculado a uma janela de elaboração.', 422);
            }

            $janela = $plano->janelaElaboracao;
            $admin = $this->authorization->ehAdmin($usuario);
            $haDevolvidas = $plano->entregas->contains(fn($e) => in_array($e->status_validacao, ['DEVOLVIDA_RESSALVA', 'CORRIGIDA'], true));

            if ($janela && !$admin) {
                $dentroJanela = $haDevolvidas ? $janela->permiteCorrecaoEm() : $janela->permiteElaboracaoEm();
                if (!$dentroJanela) {
                    throw new ValidateException("Prazo encerrado para submissão ou correção nesta janela ({$janela->titulo}).", 422);
                }
            }

            $respostas = $dados['respostas'] ?? [];
            $submetidas = 0;

            foreach ($plano->entregas as $entrega) {
                if ($entrega->status_validacao === 'RASCUNHO') {
                    $entrega->status_validacao = 'AGUARDANDO_VALIDACAO';
                    $entrega->homologado = 0;
                    $entrega->save();

                    PlanoEntregaEntregaValidacao::create([
                        'plano_entrega_id' => $plano->id,
                        'plano_entrega_entrega_id' => $entrega->id,
                        'janela_elaboracao_id' => $plano->janela_elaboracao_id,
                        'avaliador_id' => $usuario->id,
                        'acao' => 'SUBMETIDA',
                        'resposta_unidade' => $respostas[$entrega->id] ?? ($dados['justificativa'] ?? 'Submissão inicial para Comissão de Planejamento.'),
                    ]);
                    $submetidas++;
                } elseif (in_array($entrega->status_validacao, ['DEVOLVIDA_RESSALVA', 'CORRIGIDA'], true)) {
                    $respostaEntrega = trim((string) ($respostas[$entrega->id] ?? $dados['justificativa'] ?? ''));
                    if ($respostaEntrega === '') {
                        $respostaEntrega = 'Ajustes realizados conforme ressalvas da Comissão.';
                    }
                    $entrega->status_validacao = 'CORRIGIDA';
                    $entrega->homologado = 0;
                    $entrega->save();

                    PlanoEntregaEntregaValidacao::create([
                        'plano_entrega_id' => $plano->id,
                        'plano_entrega_entrega_id' => $entrega->id,
                        'janela_elaboracao_id' => $plano->janela_elaboracao_id,
                        'avaliador_id' => $usuario->id,
                        'acao' => 'REENVIADA',
                        'resposta_unidade' => $respostaEntrega,
                    ]);
                    $submetidas++;
                }
            }

            if ($submetidas === 0 && $plano->entregas->every(fn($e) => $e->status_validacao === 'APROVADA')) {
                app(StatusService::class)->atualizaStatus($plano, 'ATIVO', 'Todas as entregas já aprovadas pela Comissão.', $usuario->id);
            } else {
                if ($submetidas === 0) {
                    throw new ValidateException('Não há entregas pendentes ou devolvidas para submeter à Comissão.', 422);
                }
                app(StatusService::class)->atualizaStatus(
                    $plano,
                    'HOMOLOGANDO',
                    trim((string) ($dados['justificativa'] ?? 'Plano submetido/reenviado para análise da Comissão de Planejamento.')),
                    $usuario->id
                );
            }

            return [
                'plano_id' => $plano->id,
                'status' => $plano->fresh()->status,
                'entregas_enviadas' => $submetidas,
            ];
        });
    }

    public function sincronizarStatusPlanoAposValidacao(PlanoEntrega $plano, Usuario $usuario): string
    {
        $entregas = $plano->entregas()->whereNull('deleted_at')->get();
        $total = $entregas->count();
        if ($total === 0) {
            return $plano->status;
        }

        $pendentes = $entregas->whereIn('status_validacao', ['RASCUNHO', 'AGUARDANDO_VALIDACAO', 'CORRIGIDA'])->count();
        $devolvidas = $entregas->where('status_validacao', 'DEVOLVIDA_RESSALVA')->count();
        $aprovadas = $entregas->where('status_validacao', 'APROVADA')->count();

        $statusService = app(StatusService::class);

        if ($aprovadas === $total) {
            if ($plano->status !== 'ATIVO') {
                $statusService->atualizaStatus(
                    $plano,
                    'ATIVO',
                    'Todas as ações/entregas setoriais foram aprovadas pela Comissão de Planejamento.',
                    $usuario->id
                );
            }
            return 'ATIVO';
        }

        if ($pendentes === 0 && $devolvidas > 0) {
            if ($plano->status !== 'INCLUIDO') {
                $statusService->atualizaStatus(
                    $plano,
                    'INCLUIDO',
                    "Comissão concluiu a revisão e devolveu {$devolvidas} ação(ões) com ressalvas para ajuste da unidade.",
                    $usuario->id
                );
            }
            return 'INCLUIDO';
        }

        if ($plano->status !== 'HOMOLOGANDO') {
            $statusService->atualizaStatus(
                $plano,
                'HOMOLOGANDO',
                'Plano em análise pela Comissão de Planejamento.',
                $usuario->id
            );
        }

        return 'HOMOLOGANDO';
    }
}
