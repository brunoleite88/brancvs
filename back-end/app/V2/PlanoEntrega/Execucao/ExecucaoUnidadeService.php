<?php

declare(strict_types=1);

namespace App\V2\PlanoEntrega\Execucao;

use App\Enums\StatusEnum;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\PlanoEntrega;
use App\Models\PlanoEntregaEntrega;
use App\Models\PlanoEntregaEntregaProgresso;
use App\Models\Usuario;
use App\Support\UnidadeVinculoChecker;
use App\V2\PlanoEntrega\Prazo\PrazoAcaoSyncService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ExecucaoUnidadeService
{
    public function __construct(
        private readonly ExecucaoUnidadeAuthorization $authorization,
        private readonly PrazoAcaoSyncService $prazoSyncService,
    ) {}

    public function obterPainelExecucao(Usuario $usuario, array $filtros = []): array
    {
        $escopoGlobal = $this->authorization->ehEscopoGlobal($usuario);
        $podeAjustarPrazo = $this->authorization->podeAjustarPrazo($usuario);
        $unidadesVinculadasDiretas = UnidadeVinculoChecker::unidadesVinculadasIds($usuario);

        $unidadesDisponiveis = $this->listarUnidadesDisponiveis($usuario, $escopoGlobal, $unidadesVinculadasDiretas);
        $incluirSubordinadas = filter_var($filtros['incluir_subordinadas'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $statusPlanoFiltro = mb_strtoupper(trim((string) ($filtros['status_plano'] ?? StatusEnum::ATIVO->value)));
        $statusPlanos = $statusPlanoFiltro === 'VALIDOS'
            ? [StatusEnum::ATIVO->value, StatusEnum::CONCLUIDO->value, StatusEnum::AVALIADO->value]
            : [StatusEnum::ATIVO->value];

        $responsavelFiltro = trim((string) ($filtros['responsavel_id'] ?? ''));
        $unidadeSolicitada = trim((string) ($filtros['unidade_id'] ?? ''));
        $modoMinhasTodasUnidades = mb_strtoupper($responsavelFiltro) === 'MEUS' && $unidadeSolicitada === '';

        $unidadeSelecionadaId = $modoMinhasTodasUnidades
            ? null
            : $this->resolverUnidadeSelecionada(
                $usuario,
                $unidadeSolicitada,
                $unidadesDisponiveis,
                $unidadesVinculadasDiretas,
                $escopoGlobal
            );

        if (!$modoMinhasTodasUnidades && $unidadeSelecionadaId === null) {
            return [
                'unidade_selecionada_id' => null,
                'unidades_disponiveis' => [],
                'planos' => [],
                'responsaveis_disponiveis' => [],
                'resumo' => $this->resumoVazio(),
                'entregas' => [],
                'permissoes' => [
                    'escopo_global' => $escopoGlobal,
                    'pode_registrar_checkin' => false,
                    'pode_delegar' => false,
                ],
            ];
        }

        $unidadesAlvoIds = $modoMinhasTodasUnidades
            ? $this->authorization->unidadesComDelegacaoIds($usuario)
            : $this->expandirUnidadesAlvo((string) $unidadeSelecionadaId, $incluirSubordinadas);

        $unidadesPermitidasSemDelegacao = $escopoGlobal ? [] : $this->authorization->unidadesPermitidasIds($usuario);
        $restringirSomenteDelegadas = $modoMinhasTodasUnidades
            || (!$escopoGlobal && !in_array($unidadeSelecionadaId, $unidadesPermitidasSemDelegacao, true));

        $planos = empty($unidadesAlvoIds)
            ? collect()
            : PlanoEntrega::query()
                ->whereNull('deleted_at')
                ->whereNull('data_arquivamento')
                ->whereIn('status', $statusPlanos)
                ->whereIn('unidade_id', $unidadesAlvoIds)
                ->with('unidade:id,sigla,nome')
                ->orderByRaw("CASE status WHEN 'ATIVO' THEN 1 WHEN 'CONCLUIDO' THEN 2 ELSE 3 END")
                ->orderByDesc('data_inicio')
                ->get(['id', 'numero', 'nome', 'status', 'unidade_id', 'data_inicio', 'data_fim']);

        $planosPorId = $planos->keyBy('id');
        $planoIds = $planos->pluck('id')->all();

        $entregas = empty($planoIds)
            ? collect()
            : PlanoEntregaEntrega::query()
                ->whereNull('deleted_at')
                ->whereIn('plano_entrega_id', $planoIds)
                ->when($restringirSomenteDelegadas, fn ($q) => $q->where('responsavel_id', (string) $usuario->id))
                ->with([
                    'planoEntrega:id,numero,nome,status,unidade_id,data_inicio,data_fim',
                    'unidade:id,sigla,nome',
                    'responsavel:id,nome,apelido',
                    'entrega:id,nome,tipo_indicador,lista_qualitativos',
                    'objetivos' => fn ($q) => $q->whereNull('deleted_at')->with([
                        'objetivo:id,nome,sequencia,integra_okr,eixo_tematico_id,objetivo_pai_id,objetivo_superior_id,periodicidade,meta_final,unidade_medida,ano_meta_final',
                        'objetivo.eixoTematico:id,nome,cor,pilar_bsc_id',
                        'objetivo.eixoTematico.pilarBsc:id,nome,cor,ordem',
                        'objetivo.objetivoPai:id,nome,eixo_tematico_id',
                        'objetivo.objetivoPai.eixoTematico:id,nome,cor,pilar_bsc_id',
                        'objetivo.objetivoPai.eixoTematico.pilarBsc:id,nome,cor,ordem',
                        'objetivo.objetivoSuperior:id,nome,eixo_tematico_id',
                        'objetivo.objetivoSuperior.eixoTematico:id,nome,cor,pilar_bsc_id',
                        'objetivo.objetivoSuperior.eixoTematico.pilarBsc:id,nome,cor,ordem',
                    ]),
                ])
                ->orderBy('data_fim')
                ->orderBy('descricao')
                ->get();

        $ultimosProgressos = $this->carregarUltimosProgressos($entregas->pluck('id')->all());

        $hoje = now();
        $inicioMes = $hoje->copy()->startOfMonth();
        $limiteVencendo = $hoje->copy()->addDays(30);

        $somaProgresso = 0.0;
        $concluidas = 0;
        $emAndamento = 0;
        $atrasadas = 0;
        $semCheckinMes = 0;
        $venceEmBreve = 0;
        $minhasAcoes = 0;
        $algumaEditavel = false;
        $algumaDelegavel = false;

        $contagemPorPlano = [];
        foreach ($planos as $p) {
            $contagemPorPlano[(string) $p->id] = [
                'total' => 0,
                'com_registro' => 0,
                'sem_registro' => 0,
                'soma_progresso' => 0.0,
            ];
        }

        $itensCompletos = [];
        foreach ($entregas as $entrega) {
            $plano = $planosPorId->get($entrega->plano_entrega_id) ?? $entrega->planoEntrega;
            $ultProg = $ultimosProgressos[$entrega->id] ?? null;

            $planoKey = (string) $entrega->plano_entrega_id;
            if (isset($contagemPorPlano[$planoKey])) {
                $contagemPorPlano[$planoKey]['total']++;
                if ($ultProg !== null) {
                    $contagemPorPlano[$planoKey]['com_registro']++;
                } else {
                    $contagemPorPlano[$planoKey]['sem_registro']++;
                }
                $contagemPorPlano[$planoKey]['soma_progresso'] += round((float) ($entrega->progresso_realizado ?? 0), 2);
            }

            $ultimoProgressoAtCarbon = $this->parseData($entrega->ultimo_progresso_at ?? $ultProg?->data_progresso ?? null);

            $progressoRealizado = round((float) ($entrega->progresso_realizado ?? 0), 2);
            $somaProgresso += $progressoRealizado;

            $dtInicio = $this->parseData($entrega->data_inicio ?? $plano?->data_inicio);
            $dtFim = $this->parseData($entrega->data_fim);
            $jaVigente = $dtInicio === null || $hoje->gte($dtInicio);
            $estaConcluida = $progressoRealizado >= 100.0;
            $estaAtrasada = !$estaConcluida && $dtFim !== null && $dtFim->lt($hoje);
            $venceBreve = !$estaConcluida && !$estaAtrasada && $dtFim !== null && $dtFim->lte($limiteVencendo);
            $semCheckin = $jaVigente && !$estaConcluida && ($ultimoProgressoAtCarbon === null || $ultimoProgressoAtCarbon->lt($inicioMes));

            if ($estaConcluida) {
                $concluidas++;
            } else {
                $emAndamento++;
            }
            if ($estaAtrasada) {
                $atrasadas++;
            }
            if ($venceBreve) {
                $venceEmBreve++;
            }
            if ($semCheckin) {
                $semCheckinMes++;
            }

            $podeEditar = $this->authorization->podeRegistrarCheckin($usuario, $entrega);
            if ($podeEditar) {
                $algumaEditavel = true;
            }
            $podeDelegar = $this->authorization->podeDelegarEntrega($usuario, $entrega);
            if ($podeDelegar) {
                $algumaDelegavel = true;
            }
            $delegadaParaMim = $this->authorization->ehResponsavelEntrega($usuario, $entrega);
            if ($delegadaParaMim) {
                $minhasAcoes++;
            }

            $objetivos = [];
            foreach ($entrega->objetivos as $vinculo) {
                if (!$vinculo->objetivo) {
                    continue;
                }
                $obj = $vinculo->objetivo;
                $objPai = $obj->objetivoPai ?? $obj->objetivoSuperior;
                $eixo = $obj->eixoTematico ?? $objPai?->eixoTematico;
                $pilar = $eixo?->pilarBsc;
                $objetivos[] = [
                    'id' => (string) $obj->id,
                    'nome' => (string) $obj->nome,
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
            }

            $ultimoRegistro = $entrega->ultimo_registro_execucao ?? $ultProg?->registro_execucao ?? null;
            $ultimaEvidenciaSei = $entrega->ultima_evidencia_sei ?? $ultProg?->processo_sei ?? null;
            $ultimoLinkEvidencia = $entrega->ultimo_link_evidencia ?? $ultProg?->link_evidencia ?? null;
            $statusExecucao = $ultProg?->status_execucao
                ?? ProgressoEntregaHelper::normalizarStatusExecucao(null, $progressoRealizado);

            $itensCompletos[] = [
                'id' => (string) $entrega->id,
                'plano_entrega_id' => (string) $entrega->plano_entrega_id,
                'plano_numero' => $plano?->numero,
                'plano_nome' => $plano?->nome ?? '',
                'plano_status' => $plano?->status ?? '',
                'unidade_id' => (string) ($entrega->unidade_id ?? $plano?->unidade_id ?? ''),
                'unidade_sigla' => $entrega->unidade?->sigla ?? $plano?->unidade?->sigla ?? '',
                'unidade_nome' => $entrega->unidade?->nome ?? $plano?->unidade?->nome ?? '',
                'responsavel_id' => $entrega->responsavel_id ? (string) $entrega->responsavel_id : null,
                'responsavel_nome' => $entrega->responsavel ? ($entrega->responsavel->apelido ?: $entrega->responsavel->nome) : null,
                'delegada_para_mim' => $delegadaParaMim,
                'pode_delegar' => $podeDelegar,
                'descricao' => (string) $entrega->descricao,
                'descricao_entrega' => (string) ($entrega->descricao_entrega ?? ''),
                'descricao_meta' => (string) ($entrega->descricao_meta ?? ''),
                'destinatario' => (string) ($entrega->destinatario ?? ''),
                'data_inicio' => $this->formatarDataIso($entrega->data_inicio),
                'data_fim' => $dtFim?->toIso8601String(),
                'prazo_texto' => PrazoAcaoSyncService::extrairPrazoTextoEntrega($entrega),
                'pode_ajustar_prazo' => $podeAjustarPrazo,
                'tipo_indicador' => $entrega->entrega?->tipo_indicador ?? 'QUANTIDADE',
                'lista_qualitativos' => $entrega->entrega?->lista_qualitativos ?? [],
                'meta' => $entrega->meta,
                'meta_valor' => ProgressoEntregaHelper::extrairValorNumerico($entrega->meta),
                'realizado' => $entrega->realizado,
                'realizado_valor' => ProgressoEntregaHelper::extrairValorNumerico($entrega->realizado),
                'progresso_esperado' => round((float) ($entrega->progresso_esperado ?? 100), 2),
                'progresso_realizado' => $progressoRealizado,
                'checklist' => is_array($entrega->checklist) ? $entrega->checklist : [],
                'etiquetas' => is_array($entrega->etiquetas) ? $entrega->etiquetas : [],
                'objetivos' => $objetivos,
                'status_validacao' => $entrega->status_validacao ?? 'APROVADA',
                'ultimo_progresso_at' => $ultimoProgressoAtCarbon?->toIso8601String(),
                'ultimo_registro_execucao' => $ultimoRegistro,
                'ultima_evidencia_sei' => $ultimaEvidenciaSei,
                'ultimo_link_evidencia' => $ultimoLinkEvidencia,
                'ultimo_status_execucao' => $statusExecucao,
                'ultimo_usuario_nome' => $ultProg?->usuario_nome ?? null,
                'dias_sem_atualizar' => $ultimoProgressoAtCarbon ? (int) $ultimoProgressoAtCarbon->diffInDays($hoje) : null,
                'sem_checkin_mes' => $semCheckin,
                'atrasada' => $estaAtrasada,
                'vence_em_breve' => $venceBreve,
                'pode_editar' => $podeEditar,
            ];
        }

        $total = count($itensCompletos);
        $resumo = [
            'total_entregas' => $total,
            'progresso_medio' => $total > 0 ? round($somaProgresso / $total, 1) : 0.0,
            'concluidas' => $concluidas,
            'em_andamento' => $emAndamento,
            'atrasadas' => $atrasadas,
            'vence_em_breve' => $venceEmBreve,
            'sem_checkin_mes' => $semCheckinMes,
            'minhas_acoes' => $minhasAcoes,
        ];

        $planosResumo = $planos->map(function (PlanoEntrega $p) use ($usuario, $contagemPorPlano): array {
            $cnt = $contagemPorPlano[(string) $p->id] ?? ['total' => 0, 'com_registro' => 0, 'sem_registro' => 0, 'soma_progresso' => 0.0];
            $media = $cnt['total'] > 0 ? round($cnt['soma_progresso'] / $cnt['total'], 1) : 0.0;

            return [
                'id' => (string) $p->id,
                'numero' => $p->numero,
                'nome' => (string) $p->nome,
                'status' => (string) $p->status,
                'unidade_id' => (string) $p->unidade_id,
                'unidade_sigla' => (string) ($p->unidade?->sigla ?? ''),
                'unidade_nome' => (string) ($p->unidade?->nome ?? ''),
                'data_inicio' => $this->formatarDataIso($p->data_inicio),
                'data_fim' => $this->formatarDataIso($p->data_fim),
                'total_entregas' => $cnt['total'],
                'entregas_com_registro' => $cnt['com_registro'],
                'entregas_sem_registro' => $cnt['sem_registro'],
                'progresso_medio' => $media,
                'pode_concluir' => $this->authorization->podeConcluirPlano($usuario, $p),
                'pode_cancelar_conclusao' => $this->authorization->podeCancelarConclusaoPlano($usuario, $p),
            ];
        })->values()->all();

        $entregasFiltradas = $this->aplicarFiltrosLista(
            $itensCompletos,
            mb_strtoupper(trim((string) ($filtros['filtro_situacao'] ?? 'TODAS'))),
            trim((string) ($filtros['busca'] ?? '')),
            trim((string) ($filtros['responsavel_id'] ?? '')),
            (string) ($usuario->id ?? '')
        );

        $unidadesParaResponsaveis = $unidadeSelecionadaId !== null
            ? $this->expandirUnidadesAlvo($unidadeSelecionadaId, true)
            : $unidadesAlvoIds;
        $responsaveisDisponiveis = $this->listarResponsaveisDisponiveis($unidadesParaResponsaveis, $entregas);

        return [
            'unidade_selecionada_id' => $unidadeSelecionadaId,
            'unidades_disponiveis' => $unidadesDisponiveis,
            'planos' => $planosResumo,
            'responsaveis_disponiveis' => $responsaveisDisponiveis,
            'resumo' => $resumo,
            'entregas' => $entregasFiltradas,
            'permissoes' => [
                'escopo_global' => $escopoGlobal,
                'pode_registrar_checkin' => $algumaEditavel,
                'pode_delegar' => $algumaDelegavel,
                'pode_ajustar_prazo' => $podeAjustarPrazo,
            ],
        ];
    }

    /** @param list<array<string, mixed>> $itens */
    public function registrarCheckinLote(Usuario $usuario, array $itens): array
    {
        return DB::connection('tenant')->transaction(function () use ($usuario, $itens): array {
            $agora = now();
            $atualizadas = [];

            foreach ($itens as $item) {
                $entregaId = (string) $item['entrega_id'];

                /** @var PlanoEntregaEntrega|null $entrega */
                $entrega = PlanoEntregaEntrega::query()
                    ->whereNull('deleted_at')
                    ->with(['planoEntrega', 'entrega'])
                    ->find($entregaId);

                if ($entrega === null) {
                    throw new NotFoundException("Ação/entrega {$entregaId} não encontrada.");
                }

                $this->authorization->exigirPermissaoCheckin($usuario, $entrega);

                $progressoInformado = array_key_exists('progresso_realizado', $item) && $item['progresso_realizado'] !== null && $item['progresso_realizado'] !== ''
                    ? (float) $item['progresso_realizado']
                    : null;
                $valorInformado = $item['realizado_valor'] ?? null;

                $realizadoArray = ProgressoEntregaHelper::montarValorRealizado($entrega, $valorInformado, $progressoInformado);
                $progressoCalculado = ProgressoEntregaHelper::calcularProgressoRealizado(
                    $entrega->meta,
                    $realizadoArray,
                    $progressoInformado
                );

                $processoSei = trim((string) ($item['processo_sei'] ?? ''));
                $processoSei = $processoSei !== '' ? $processoSei : null;

                $linkEvidencia = ProgressoEntregaHelper::normalizarLinkEvidencia($item['link_evidencia'] ?? null);
                $statusExecucao = ProgressoEntregaHelper::normalizarStatusExecucao($item['status_execucao'] ?? null, $progressoCalculado);
                $registroExecucao = trim((string) ($item['registro_execucao'] ?? ''));
                $dataProgresso = !empty($item['data_progresso']) ? Carbon::parse((string) $item['data_progresso']) : $agora;

                $progresso = new PlanoEntregaEntregaProgresso([
                    'id' => (string) Str::uuid(),
                    'usuario_id' => $usuario->id,
                    'plano_entrega_entrega_id' => $entrega->id,
                    'data_progresso' => $dataProgresso,
                    'data_inicio' => $entrega->data_inicio,
                    'data_fim' => $entrega->data_fim,
                    'homologado' => (int) ($entrega->homologado ?? 0),
                    'meta' => $entrega->meta ?? [],
                    'realizado' => $realizadoArray,
                    'progresso_esperado' => $entrega->progresso_esperado ?? 100,
                    'progresso_realizado' => $progressoCalculado,
                    'registro_execucao' => $registroExecucao,
                    'processo_sei' => $processoSei,
                    'link_evidencia' => $linkEvidencia,
                    'status_execucao' => $statusExecucao,
                ]);
                $progresso->save();

                $sync = ProgressoEntregaHelper::dadosSincronizacaoEntrega($progresso, true);
                if (array_key_exists('checklist', $item) && is_array($item['checklist'])) {
                    $sync['checklist'] = $item['checklist'];
                }

                $entrega->forceFill($sync)->saveQuietly();

                $atualizadas[] = [
                    'entrega_id' => (string) $entrega->id,
                    'progresso_id' => (string) $progresso->id,
                    'progresso_realizado' => $progressoCalculado,
                    'realizado' => $realizadoArray,
                    'status_execucao' => $statusExecucao,
                    'processo_sei' => $processoSei,
                    'link_evidencia' => $linkEvidencia,
                    'ultimo_progresso_at' => $dataProgresso->toIso8601String(),
                ];
            }

            return $atualizadas;
        });
    }

    public function delegarResponsavel(Usuario $usuario, string $entregaId, ?string $responsavelId): array
    {
        /** @var PlanoEntregaEntrega|null $entrega */
        $entrega = PlanoEntregaEntrega::query()
            ->whereNull('deleted_at')
            ->with(['planoEntrega', 'responsavel:id,nome,apelido'])
            ->find($entregaId);

        if ($entrega === null) {
            throw new NotFoundException('Ação/entrega não encontrada.');
        }

        $this->authorization->exigirPermissaoDelegacao($usuario, $entrega);

        $responsavel = null;
        $respLimpo = $responsavelId !== null ? trim($responsavelId) : '';
        if ($respLimpo !== '') {
            $responsavel = Usuario::query()
                ->whereNull('deleted_at')
                ->find($respLimpo, ['id', 'nome', 'apelido']);
            if ($responsavel === null) {
                throw new ValidateException('Servidor selecionado para delegação não foi encontrado.');
            }
        }

        $entrega->forceFill([
            'responsavel_id' => $responsavel?->id,
        ])->saveQuietly();

        return [
            'entrega_id' => (string) $entrega->id,
            'responsavel_id' => $responsavel ? (string) $responsavel->id : null,
            'responsavel_nome' => $responsavel ? ($responsavel->apelido ?: $responsavel->nome) : null,
        ];
    }

    public function ajustarPrazo(
        Usuario $usuario,
        string $entregaId,
        ?string $prazoTexto = null,
        ?string $dataFim = null,
        ?string $justificativa = null,
        ?string $processoSei = null,
    ): array {
        $this->authorization->exigirPermissaoAjustePrazo($usuario);

        /** @var PlanoEntregaEntrega|null $entrega */
        $entrega = PlanoEntregaEntrega::query()
            ->whereNull('deleted_at')
            ->with(['planoEntrega:id,unidade_id,data_inicio,data_fim', 'planoEntrega.unidade:id,sigla', 'unidade:id,sigla'])
            ->find($entregaId);

        if ($entrega === null) {
            throw new NotFoundException('Ação/entrega não encontrada.');
        }

        if (trim((string) ($prazoTexto ?? '')) === '' && trim((string) ($dataFim ?? '')) === '') {
            throw new ValidateException('Informe o texto descritivo do prazo ou uma data-alvo.');
        }

        return $this->prazoSyncService->sincronizarPrazoEntrega(
            entrega: $entrega,
            prazoTexto: $prazoTexto,
            dataFimExplicita: $dataFim,
            usuario: $usuario,
            justificativa: $justificativa,
            processoSei: $processoSei,
            registrarAuditoria: true,
        );
    }

    public function listarHistoricoEntrega(Usuario $usuario, string $entregaId): array
    {
        /** @var PlanoEntregaEntrega|null $entrega */
        $entrega = PlanoEntregaEntrega::query()
            ->whereNull('deleted_at')
            ->with(['planoEntrega', 'entrega'])
            ->find($entregaId);

        if ($entrega === null) {
            throw new NotFoundException('Ação/entrega não encontrada.');
        }

        if (!$this->authorization->podeConsultarEntrega($usuario, $entrega)) {
            throw new ForbiddenException(ExecucaoUnidadeAuthorization::MSG_CONSULTA_NEGADA);
        }

        $progressos = PlanoEntregaEntregaProgresso::query()
            ->where('plano_entrega_entrega_id', $entrega->id)
            ->whereNull('deleted_at')
            ->with('usuario:id,nome,apelido')
            ->orderByDesc('data_progresso')
            ->orderByDesc('created_at')
            ->get();

        return $progressos->map(function (PlanoEntregaEntregaProgresso $p) use ($entrega) {
            return [
                'id' => (string) $p->id,
                'data_progresso' => $this->formatarDataIso($p->data_progresso),
                'usuario_nome' => $p->usuario?->apelido ?: ($p->usuario?->nome ?? 'Sistema'),
                'progresso_realizado' => round((float) ($p->progresso_realizado ?? 0), 2),
                'progresso_esperado' => round((float) ($p->progresso_esperado ?? 100), 2),
                'meta' => $p->meta,
                'realizado' => $p->realizado,
                'realizado_valor' => ProgressoEntregaHelper::extrairValorNumerico($p->realizado),
                'meta_valor' => ProgressoEntregaHelper::extrairValorNumerico($p->meta ?? $entrega->meta),
                'registro_execucao' => $p->registro_execucao,
                'processo_sei' => $p->processo_sei,
                'link_evidencia' => $p->link_evidencia,
                'status_execucao' => $p->status_execucao ?: ProgressoEntregaHelper::normalizarStatusExecucao(null, (float) ($p->progresso_realizado ?? 0)),
            ];
        })->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function listarUnidadesDisponiveis(Usuario $usuario, bool $escopoGlobal, array $vinculadasDiretas): array
    {
        $query = DB::connection('tenant')->table('unidades as u')
            ->whereNull('u.deleted_at')
            ->whereNull('u.data_inativacao');

        if ($escopoGlobal) {
            $query->where(function ($outer) use ($vinculadasDiretas) {
                $outer->whereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('planos_entregas as pe')
                        ->whereColumn('pe.unidade_id', 'u.id')
                        ->whereNull('pe.deleted_at')
                        ->whereNull('pe.data_arquivamento')
                        ->whereIn('pe.status', [StatusEnum::ATIVO->value, StatusEnum::CONCLUIDO->value, StatusEnum::AVALIADO->value]);
                });
                if (!empty($vinculadasDiretas)) {
                    $outer->orWhereIn('u.id', $vinculadasDiretas);
                }
            });
        } else {
            $permitidas = array_values(array_unique(array_merge(
                $this->authorization->unidadesPermitidasIds($usuario),
                $this->authorization->unidadesComDelegacaoIds($usuario)
            )));
            if (empty($permitidas)) {
                return [];
            }
            $query->whereIn('u.id', $permitidas);
        }

        $rows = $query->orderBy('u.sigla')->get(['u.id', 'u.sigla', 'u.nome']);
        $vinculadasSet = array_flip($vinculadasDiretas);

        $lista = $rows->map(fn ($r) => [
            'id' => (string) $r->id,
            'sigla' => (string) $r->sigla,
            'nome' => (string) $r->nome,
            'vinculada' => isset($vinculadasSet[$r->id]),
        ])->values()->all();

        usort($lista, function (array $a, array $b): int {
            if ($a['vinculada'] !== $b['vinculada']) {
                return $a['vinculada'] ? -1 : 1;
            }
            return strcmp($a['sigla'], $b['sigla']);
        });

        return $lista;
    }

    private function resolverUnidadeSelecionada(
        Usuario $usuario,
        ?string $unidadeSolicitada,
        array $unidadesDisponiveis,
        array $vinculadasDiretas,
        bool $escopoGlobal,
    ): ?string {
        $solicitada = trim((string) ($unidadeSolicitada ?? ''));
        if ($solicitada !== '') {
            if (!$this->authorization->podeConsultarUnidade($usuario, $solicitada)) {
                throw new ForbiddenException(ExecucaoUnidadeAuthorization::MSG_CONSULTA_NEGADA);
            }
            return $solicitada;
        }

        if (!empty($vinculadasDiretas)) {
            $comPlano = DB::connection('tenant')->table('planos_entregas')
                ->whereNull('deleted_at')
                ->whereNull('data_arquivamento')
                ->where('status', StatusEnum::ATIVO->value)
                ->whereIn('unidade_id', $vinculadasDiretas)
                ->pluck('unidade_id')
                ->first();

            if ($comPlano) {
                return (string) $comPlano;
            }

            return (string) $vinculadasDiretas[0];
        }

        return $unidadesDisponiveis[0]['id'] ?? ($escopoGlobal ? null : null);
    }

    /** @return list<string> */
    private function expandirUnidadesAlvo(string $unidadeId, bool $incluirSubordinadas): array
    {
        if (!$incluirSubordinadas) {
            return [$unidadeId];
        }

        $ids = DB::connection('tenant')->table('unidades')
            ->whereNull('deleted_at')
            ->whereNull('data_inativacao')
            ->where(function ($q) use ($unidadeId) {
                $q->where('id', $unidadeId)
                  ->orWhere('path', 'LIKE', "%/{$unidadeId}%")
                  ->orWhere('path', 'LIKE', "{$unidadeId}%");
            })
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();

        return !empty($ids) ? $ids : [$unidadeId];
    }

    /** @param list<string> $entregaIds */
    private function carregarUltimosProgressos(array $entregaIds): array
    {
        if (empty($entregaIds) || !Schema::connection('tenant')->hasTable('planos_entregas_entregas_progressos')) {
            return [];
        }

        $rows = DB::connection('tenant')->table('planos_entregas_entregas_progressos as p')
            ->leftJoin('usuarios as u', 'u.id', '=', 'p.usuario_id')
            ->whereNull('p.deleted_at')
            ->whereIn('p.plano_entrega_entrega_id', $entregaIds)
            ->orderByDesc('p.data_progresso')
            ->orderByDesc('p.created_at')
            ->get([
                'p.plano_entrega_entrega_id',
                'p.data_progresso',
                'p.registro_execucao',
                'p.processo_sei',
                'p.link_evidencia',
                'p.status_execucao',
                DB::raw('COALESCE(u.apelido, u.nome) as usuario_nome'),
            ]);

        $mapa = [];
        foreach ($rows as $row) {
            if (!isset($mapa[$row->plano_entrega_entrega_id])) {
                $mapa[$row->plano_entrega_entrega_id] = $row;
            }
        }

        return $mapa;
    }

    /**
     * @param list<string> $unidadesAlvoIds
     * @param \Illuminate\Support\Collection<int, PlanoEntregaEntrega> $entregas
     * @return list<array<string, mixed>>
     */
    private function listarResponsaveisDisponiveis(array $unidadesAlvoIds, $entregas): array
    {
        $mapa = [];

        if (!empty($unidadesAlvoIds) && Schema::connection('tenant')->hasTable('unidades_integrantes')) {
            $query = DB::connection('tenant')->table('unidades_integrantes as ui')
                ->join('usuarios as us', 'us.id', '=', 'ui.usuario_id')
                ->join('unidades as un', 'un.id', '=', 'ui.unidade_id')
                ->whereIn('ui.unidade_id', $unidadesAlvoIds)
                ->whereNull('ui.deleted_at')
                ->whereNull('us.deleted_at')
                ->whereNull('un.deleted_at');

            if (Schema::connection('tenant')->hasTable('unidades_integrantes_atribuicoes')) {
                $query->whereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('unidades_integrantes_atribuicoes as uia')
                        ->whereColumn('uia.unidade_integrante_id', 'ui.id')
                        ->whereNull('uia.deleted_at');
                });
            }

            $rows = $query->orderBy('us.nome')
                ->get(['us.id', 'us.nome', 'us.apelido', 'un.sigla as unidade_sigla']);

            foreach ($rows as $row) {
                $uid = (string) $row->id;
                if (!isset($mapa[$uid])) {
                    $mapa[$uid] = [
                        'id' => $uid,
                        'nome' => (string) $row->nome,
                        'apelido' => (string) ($row->apelido ?: $row->nome),
                        'unidade_sigla' => (string) ($row->unidade_sigla ?? ''),
                    ];
                }
            }
        }

        foreach ($entregas as $entrega) {
            if ($entrega->responsavel && !isset($mapa[(string) $entrega->responsavel->id])) {
                $uid = (string) $entrega->responsavel->id;
                $mapa[$uid] = [
                    'id' => $uid,
                    'nome' => (string) $entrega->responsavel->nome,
                    'apelido' => (string) ($entrega->responsavel->apelido ?: $entrega->responsavel->nome),
                    'unidade_sigla' => (string) ($entrega->unidade?->sigla ?? ''),
                ];
            }
        }

        $lista = array_values($mapa);
        usort($lista, fn (array $a, array $b) => strcmp($a['nome'], $b['nome']));

        return $lista;
    }

    /** @param list<array<string, mixed>> $itens */
    private function aplicarFiltrosLista(
        array $itens,
        string $situacao,
        string $busca,
        string $responsavelFiltro = '',
        string $usuarioLogadoId = '',
    ): array {
        $buscaLower = mb_strtolower($busca);
        $respUpper = mb_strtoupper($responsavelFiltro);

        return array_values(array_filter($itens, function (array $item) use ($situacao, $buscaLower, $responsavelFiltro, $respUpper, $usuarioLogadoId): bool {
            if ($situacao === 'SEM_CHECKIN_MES' || $situacao === 'SEM_CHECKIN') {
                if (!$item['sem_checkin_mes']) {
                    return false;
                }
            }
            if ($situacao === 'ATRASADAS' && !$item['atrasada']) {
                return false;
            }
            if ($situacao === 'EM_ANDAMENTO' && (float) $item['progresso_realizado'] >= 100.0) {
                return false;
            }
            if ($situacao === 'CONCLUIDAS' && (float) $item['progresso_realizado'] < 100.0) {
                return false;
            }

            if ($respUpper === 'MEUS') {
                if ($usuarioLogadoId === '' || ($item['responsavel_id'] ?? '') !== $usuarioLogadoId) {
                    return false;
                }
            } elseif ($respUpper === 'SEM_RESPONSAVEL') {
                if (!empty($item['responsavel_id'])) {
                    return false;
                }
            } elseif ($responsavelFiltro !== '') {
                if (($item['responsavel_id'] ?? '') !== $responsavelFiltro) {
                    return false;
                }
            }

            if ($buscaLower !== '') {
                $objs = implode(' ', array_map(fn ($o) => $o['nome'] ?? '', $item['objetivos'] ?? []));
                $palheiro = mb_strtolower(implode(' ', [
                    $item['descricao'] ?? '',
                    $item['descricao_entrega'] ?? '',
                    $item['ultima_evidencia_sei'] ?? '',
                    $item['unidade_sigla'] ?? '',
                    $item['responsavel_nome'] ?? '',
                    $objs,
                ]));
                if (!str_contains($palheiro, $buscaLower)) {
                    return false;
                }
            }

            return true;
        }));
    }

    private function parseData(mixed $valor): ?Carbon
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if ($valor instanceof Carbon) {
            return $valor;
        }
        if ($valor instanceof \DateTimeInterface) {
            return Carbon::instance($valor);
        }
        try {
            return Carbon::parse((string) $valor);
        } catch (\Throwable) {
            return null;
        }
    }

    private function formatarDataIso(mixed $valor): ?string
    {
        return $this->parseData($valor)?->toIso8601String();
    }

    private function resumoVazio(): array
    {
        return [
            'total_entregas' => 0,
            'progresso_medio' => 0.0,
            'concluidas' => 0,
            'em_andamento' => 0,
            'atrasadas' => 0,
            'vence_em_breve' => 0,
            'sem_checkin_mes' => 0,
            'minhas_acoes' => 0,
        ];
    }
}
