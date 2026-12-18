<?php

declare(strict_types=1);

namespace App\V2\Calendario;

use App\Enums\StatusEnum;
use App\Exceptions\ForbiddenException;
use App\Models\Usuario;
use App\Support\UnidadeVinculoChecker;
use App\V2\PlanoEntrega\Execucao\ExecucaoUnidadeAuthorization;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CalendarioService
{
    public const TIPOS_VALIDOS = ['ACAO', 'PROJETO', 'TAREFA', 'CORREGEDORIA'];
    private const HORIZONTE_PADRAO_IMPORTACAO = '2030-12-31';

    private const NOMES_MESES = [
        1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março', 4 => 'Abril',
        5 => 'Maio', 6 => 'Junho', 7 => 'Julho', 8 => 'Agosto',
        9 => 'Setembro', 10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro',
    ];

    public function __construct(
        private readonly ExecucaoUnidadeAuthorization $authorization,
    ) {}

    public function obterCalendario(Usuario $usuario, array $filtros = []): array
    {
        $escopo = mb_strtoupper(trim((string) ($filtros['escopo'] ?? 'SETORIAL')));
        if (!in_array($escopo, ['SETORIAL', 'INDIVIDUAL'], true)) {
            $escopo = 'SETORIAL';
        }

        [$janelaInicio, $janelaFim] = $this->resolverJanela(
            $filtros['data_inicio'] ?? null,
            $filtros['data_fim'] ?? null
        );

        $tipos = $this->normalizarTipos($filtros['tipos'] ?? null);
        $busca = trim((string) ($filtros['busca'] ?? ''));
        $incluirSubordinadas = filter_var($filtros['incluir_subordinadas'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $escopoGlobal = $this->authorization->ehEscopoGlobal($usuario);
        $unidadesVinculadasDiretas = UnidadeVinculoChecker::unidadesVinculadasIds($usuario);
        $unidadesDisponiveis = $this->listarUnidadesDisponiveis($usuario, $escopoGlobal, $unidadesVinculadasDiretas);

        $unidadeSelecionadaId = null;
        $unidadesAlvoIds = [];
        $unidadesAlvoSiglas = [];
        $isSede = false;

        if ($escopo === 'SETORIAL') {
            $unidadeSelecionadaId = $this->resolverUnidadeSelecionada(
                $usuario,
                $filtros['unidade_id'] ?? null,
                $unidadesDisponiveis,
                $unidadesVinculadasDiretas
            );

            if ($unidadeSelecionadaId !== null) {
                $unidadesAlvoIds = $this->expandirUnidadesAlvo($unidadeSelecionadaId, $incluirSubordinadas);
                if (Schema::hasTable('unidades')) {
                    $unidadesAlvoSiglas = DB::table('unidades')
                        ->whereIn('id', $unidadesAlvoIds)
                        ->pluck('sigla')
                        ->filter()
                        ->map(fn ($s) => (string) $s)
                        ->values()
                        ->all();
                }
                $isSede = in_array('PGE-MA', $unidadesAlvoSiglas, true) || count($unidadesAlvoIds) >= 40;
            }
        }

        $eventos = [];

        if (in_array('ACAO', $tipos, true)) {
            $eventos = array_merge(
                $eventos,
                $this->coletarAcoesSetoriais($usuario, $escopo, $unidadesAlvoIds, $janelaInicio, $janelaFim)
            );
        }

        if (in_array('PROJETO', $tipos, true)) {
            $eventos = array_merge(
                $eventos,
                $this->coletarProjetosEMarcos($usuario, $escopo, $unidadesAlvoIds, $unidadesAlvoSiglas, $isSede, $janelaInicio, $janelaFim)
            );
        }

        if (in_array('TAREFA', $tipos, true)) {
            $eventos = array_merge(
                $eventos,
                $this->coletarTarefas($usuario, $escopo, $unidadesAlvoIds, $janelaInicio, $janelaFim)
            );
        }

        if (in_array('CORREGEDORIA', $tipos, true)) {
            $eventos = array_merge(
                $eventos,
                $this->coletarCorregedoria($usuario, $escopo, $janelaInicio, $janelaFim)
            );
        }

        if ($busca !== '') {
            $buscaLower = mb_strtolower($busca);
            $eventos = array_values(array_filter($eventos, function (array $ev) use ($buscaLower): bool {
                $texto = mb_strtolower(implode(' ', [
                    $ev['titulo'] ?? '',
                    $ev['descricao'] ?? '',
                    $ev['unidade_sigla'] ?? '',
                    $ev['responsavel_nome'] ?? '',
                    $ev['codigo_ref'] ?? '',
                    $ev['prazo_label'] ?? '',
                    $ev['subtipo'] ?? '',
                ]));

                return str_contains($texto, $buscaLower);
            }));
        }

        usort($eventos, function (array $a, array $b): int {
            $dataA = $a['data_iso'] ?? ($a['mes_referencia'] . '-99');
            $dataB = $b['data_iso'] ?? ($b['mes_referencia'] . '-99');
            if ($dataA !== $dataB) {
                return strcmp($dataA, $dataB);
            }
            if ($a['atrasado'] !== $b['atrasado']) {
                return $a['atrasado'] ? -1 : 1;
            }

            return strcmp((string) $a['titulo'], (string) $b['titulo']);
        });

        $fixos = 0;
        $aproximados = 0;
        $atrasados = 0;
        $porTipo = ['ACAO' => 0, 'PROJETO' => 0, 'TAREFA' => 0, 'CORREGEDORIA' => 0];

        foreach ($eventos as $ev) {
            if ($ev['precisao'] === 'EXATA') {
                $fixos++;
            } else {
                $aproximados++;
            }
            if ($ev['atrasado']) {
                $atrasados++;
            }
            if (isset($porTipo[$ev['tipo']])) {
                $porTipo[$ev['tipo']]++;
            }
        }

        return [
            'escopo' => $escopo,
            'data_inicio' => $janelaInicio->format('Y-m-d'),
            'data_fim' => $janelaFim->format('Y-m-d'),
            'unidade_selecionada_id' => $unidadeSelecionadaId,
            'unidades_disponiveis' => $unidadesDisponiveis,
            'pode_ver_setorial' => !empty($unidadesDisponiveis),
            'resumo' => [
                'total_periodo' => count($eventos),
                'datas_fixas' => $fixos,
                'mes_aproximado' => $aproximados,
                'atrasados' => $atrasados,
                'por_tipo' => $porTipo,
            ],
            'eventos' => $eventos,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function coletarAcoesSetoriais(
        Usuario $usuario,
        string $escopo,
        array $unidadesAlvoIds,
        Carbon $janelaInicio,
        Carbon $janelaFim,
    ): array {
        if (!Schema::hasTable('planos_entregas_entregas') || !Schema::hasTable('planos_entregas')) {
            return [];
        }
        if ($escopo === 'SETORIAL' && empty($unidadesAlvoIds)) {
            return [];
        }

        $temResponsavel = Schema::hasColumn('planos_entregas_entregas', 'responsavel_id');
        if ($escopo === 'INDIVIDUAL' && !$temResponsavel) {
            return [];
        }

        $query = DB::table('planos_entregas_entregas as pee')
            ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
            ->leftJoin('unidades as u', 'u.id', '=', DB::raw('COALESCE(pee.unidade_id, pe.unidade_id)'))
            ->whereNull('pee.deleted_at')
            ->whereNull('pe.deleted_at')
            ->whereNull('pe.data_arquivamento')
            ->whereIn('pe.status', [
                StatusEnum::ATIVO->value,
                StatusEnum::CONCLUIDO->value,
                StatusEnum::AVALIADO->value,
            ]);

        if ($temResponsavel) {
            $query->leftJoin('usuarios as resp', 'resp.id', '=', 'pee.responsavel_id');
        }

        if ($escopo === 'INDIVIDUAL') {
            $query->where('pee.responsavel_id', (string) $usuario->id);
        } else {
            $query->whereIn('pe.unidade_id', $unidadesAlvoIds);
        }

        $selects = [
            'pee.id',
            'pee.plano_entrega_id',
            'pee.descricao',
            'pee.descricao_entrega',
            'pee.data_inicio',
            'pee.data_fim',
            'pee.progresso_realizado',
            'pee.created_at',
            'pe.numero as plano_numero',
            'pe.unidade_id as plano_unidade_id',
            'u.sigla as unidade_sigla',
        ];
        if (Schema::hasColumn('planos_entregas_entregas', 'descricao_meta')) {
            $selects[] = 'pee.descricao_meta';
        }
        if (Schema::hasColumn('planos_entregas_entregas', 'etiquetas')) {
            $selects[] = 'pee.etiquetas';
        }
        if ($temResponsavel) {
            $selects[] = 'pee.responsavel_id';
            $selects[] = DB::raw('COALESCE(resp.apelido, resp.nome) as responsavel_nome');
        }

        $entregas = $query->get($selects);
        if ($entregas->isEmpty()) {
            return [];
        }

        // Mapa de iniciativas SGPE para enriquecer entregas que ainda estão com data_fim = 2030-12-31
        $sgpeMapa = [];
        $precisaSgpe = $entregas->contains(function ($e): bool {
            $dt = $this->parseData($e->data_fim);
            return $dt === null || $dt->format('Y-m-d') === self::HORIZONTE_PADRAO_IMPORTACAO;
        });

        if ($precisaSgpe && Schema::hasTable('sgpe_iniciativas')) {
            $siglasUnicas = $entregas->pluck('unidade_sigla')->filter()->unique()->values()->all();
            if (!empty($siglasUnicas)) {
                $inics = DB::table('sgpe_iniciativas')
                    ->whereIn('sigla_unidade', $siglasUnicas)
                    ->get(['sigla_unidade', 'acao', 'prazo', 'kr_codigo', 'created_at']);

                foreach ($inics as $inic) {
                    $chave = mb_strtolower(trim((string) $inic->sigla_unidade) . '|' . trim((string) $inic->acao));
                    if (!isset($sgpeMapa[$chave])) {
                        $sgpeMapa[$chave] = $inic;
                    }
                }
            }
        }

        $hoje = now()->startOfDay();
        $mesAtual = now()->format('Y-m');
        $eventos = [];

        foreach ($entregas as $entrega) {
            $progresso = round((float) ($entrega->progresso_realizado ?? 0), 1);
            $concluido = $progresso >= 100.0;
            $sigla = (string) ($entrega->unidade_sigla ?? '');
            $titulo = trim((string) $entrega->descricao);
            $dtFim = $this->parseData($entrega->data_fim);
            $chaveSgpe = mb_strtolower(trim($sigla) . '|' . $titulo);
            $inic = $sgpeMapa[$chaveSgpe] ?? null;

            $rota = $escopo === 'INDIVIDUAL'
                ? ['gestao', 'plano-entrega', 'minhas-acoes']
                : ['gestao', 'plano-entrega', 'minha-unidade'];

            $queryParams = array_filter([
                'unidade_id' => $escopo === 'SETORIAL' ? (string) $entrega->plano_unidade_id : null,
                'busca' => Str::limit($titulo, 45, ''),
            ], fn ($v) => $v !== null && $v !== '');

            $ehDataFixa = $dtFim !== null && $dtFim->format('Y-m-d') !== self::HORIZONTE_PADRAO_IMPORTACAO;
            $prazoTexto = $this->extrairPrazoTextoDaLinha($entrega, $inic?->prazo);
            $temCadencia = $prazoTexto !== '' && CalendarioPrazoParser::contemCadenciaRecorrente(mb_strtolower($prazoTexto));
            $mesesJaEmitidos = [];

            if ($ehDataFixa) {
                if ($dtFim->copy()->startOfDay()->betweenIncluded($janelaInicio, $janelaFim)) {
                    $dataIso = $dtFim->format('Y-m-d');
                    $atrasado = !$concluido && $dtFim->copy()->startOfDay()->lt($hoje);
                    $mesesJaEmitidos[$dtFim->format('Y-m')] = true;

                    $eventos[] = [
                        'id' => 'acao-' . $entrega->id,
                        'tipo' => 'ACAO',
                        'subtipo' => 'Ação Setorial',
                        'precisao' => 'EXATA',
                        'data_iso' => $dataIso,
                        'hora' => null,
                        'mes_referencia' => $dtFim->format('Y-m'),
                        'prazo_label' => $prazoTexto !== '' && mb_strlen($prazoTexto) <= 52 ? $prazoTexto : $dtFim->format('d/m/Y'),
                        'titulo' => $titulo,
                        'descricao' => trim((string) ($entrega->descricao_entrega ?? '')),
                        'unidade_sigla' => $sigla,
                        'responsavel_nome' => $temResponsavel ? ($entrega->responsavel_nome ?: null) : null,
                        'status' => $concluido ? 'Concluída' : ($progresso > 0 ? 'Em andamento' : 'Não iniciada'),
                        'progresso' => $progresso,
                        'atrasado' => $atrasado,
                        'concluido' => $concluido,
                        'codigo_ref' => $inic?->kr_codigo ?: ($entrega->plano_numero ? "Plano #{$entrega->plano_numero}" : null),
                        'origem_id' => (string) $entrega->id,
                        'rota' => $rota,
                        'query_params' => $queryParams,
                    ];
                }

                // Se não possui recorrência periódica além do marco inicial, encerra aqui
                if (!$temCadencia) {
                    continue;
                }
            }

            // Projetar ocorrências pelo texto de prazo (etiqueta/descricao_meta ou SGPE)
            if ($prazoTexto !== '') {
                $ancora = $this->parseData($entrega->data_inicio ?? $inic?->created_at ?? $entrega->created_at);
                $ocorrencias = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
                    $prazoTexto,
                    $janelaInicio,
                    $janelaFim,
                    $ancora
                );

                foreach ($ocorrencias as $idx => $occ) {
                    if (isset($mesesJaEmitidos[$occ['mes_referencia']])) {
                        continue;
                    }
                    $mesesJaEmitidos[$occ['mes_referencia']] = true;
                    $atrasado = !$concluido && (
                        $occ['data_iso'] !== null
                            ? Carbon::parse($occ['data_iso'])->lt($hoje)
                            : strcmp($occ['mes_referencia'], $mesAtual) < 0
                    );

                    $eventos[] = [
                        'id' => 'acao-' . $entrega->id . '-' . $occ['mes_referencia'] . '-' . $idx,
                        'tipo' => 'ACAO',
                        'subtipo' => 'Ação Setorial',
                        'precisao' => $occ['precisao'],
                        'data_iso' => $occ['data_iso'],
                        'hora' => null,
                        'mes_referencia' => $occ['mes_referencia'],
                        'prazo_label' => $occ['prazo_label'],
                        'titulo' => $titulo,
                        'descricao' => trim((string) ($entrega->descricao_entrega ?? '')),
                        'unidade_sigla' => $sigla,
                        'responsavel_nome' => $temResponsavel ? ($entrega->responsavel_nome ?: null) : null,
                        'status' => $concluido ? 'Concluída' : ($progresso > 0 ? 'Em andamento' : 'Não iniciada'),
                        'progresso' => $progresso,
                        'atrasado' => $atrasado,
                        'concluido' => $concluido,
                        'codigo_ref' => $inic?->kr_codigo ?: ($entrega->plano_numero ? "Plano #{$entrega->plano_numero}" : null),
                        'origem_id' => (string) $entrega->id,
                        'rota' => $rota,
                        'query_params' => $queryParams,
                    ];
                }
                continue;
            }

            // Fallback: mostrar na própria data 2030-12-31 somente se o usuário navegar até lá
            if ($dtFim !== null && $dtFim->copy()->startOfDay()->betweenIncluded($janelaInicio, $janelaFim)) {
                $eventos[] = [
                    'id' => 'acao-' . $entrega->id,
                    'tipo' => 'ACAO',
                    'subtipo' => 'Ação Setorial',
                    'precisao' => 'EXATA',
                    'data_iso' => $dtFim->format('Y-m-d'),
                    'hora' => null,
                    'mes_referencia' => $dtFim->format('Y-m'),
                    'prazo_label' => $dtFim->format('d/m/Y'),
                    'titulo' => $titulo,
                    'descricao' => trim((string) ($entrega->descricao_entrega ?? '')),
                    'unidade_sigla' => $sigla,
                    'responsavel_nome' => $temResponsavel ? ($entrega->responsavel_nome ?: null) : null,
                    'status' => $concluido ? 'Concluída' : ($progresso > 0 ? 'Em andamento' : 'Não iniciada'),
                    'progresso' => $progresso,
                    'atrasado' => !$concluido && $dtFim->copy()->startOfDay()->lt($hoje),
                    'concluido' => $concluido,
                    'codigo_ref' => $entrega->plano_numero ? "Plano #{$entrega->plano_numero}" : null,
                    'origem_id' => (string) $entrega->id,
                    'rota' => $rota,
                    'query_params' => $queryParams,
                ];
            }
        }

        return $eventos;
    }

    private function extrairPrazoTextoDaLinha(object $entrega, ?string $prazoSgpe): string
    {
        $rawTags = $entrega->etiquetas ?? null;
        $tags = is_string($rawTags) ? json_decode($rawTags, true) : (is_array($rawTags) ? $rawTags : []);
        if (is_array($tags)) {
            foreach ($tags as $tag) {
                if (is_array($tag) && ($tag['key'] ?? null) === 'prazo') {
                    $val = trim((string) ($tag['value'] ?? ''));
                    if ($val !== '') {
                        return $val;
                    }
                }
            }
        }

        $meta = trim((string) ($entrega->descricao_meta ?? ''));
        if ($meta !== '' && preg_match('/(?:^|\|\s*)Prazo\s*:\s*([^|]+)/iu', $meta, $m)) {
            $val = trim($m[1]);
            if ($val !== '') {
                return $val;
            }
        }

        return trim((string) ($prazoSgpe ?? ''));
    }

    /** @return list<array<string, mixed>> */
    private function coletarProjetosEMarcos(
        Usuario $usuario,
        string $escopo,
        array $unidadesAlvoIds,
        array $unidadesAlvoSiglas,
        bool $isSede,
        Carbon $janelaInicio,
        Carbon $janelaFim,
    ): array {
        $eventos = [];
        $hoje = now()->startOfDay();
        $mesAtual = now()->format('Y-m');
        $usuarioId = (string) $usuario->id;

        // 1. Tarefas e Marcos formais cadastrados em projetos_tarefas
        if (Schema::hasTable('projetos_tarefas') && Schema::hasTable('projetos')) {
            $query = DB::table('projetos_tarefas as pt')
                ->join('projetos as p', 'p.id', '=', 'pt.projeto_id')
                ->leftJoin('usuarios as u', 'u.id', '=', 'pt.usuario_id')
                ->whereNull('pt.deleted_at')
                ->whereNull('p.deleted_at')
                ->whereNotIn('pt.status', ['CANCELADO'])
                ->whereNotIn('p.status', ['CANCELADO']);

            if ($escopo === 'INDIVIDUAL') {
                $query->where(function ($q) use ($usuarioId) {
                    $q->where('pt.usuario_id', $usuarioId)
                      ->orWhere('p.usuario_id', $usuarioId);

                    if (Schema::hasTable('projetos_alocacoes') && Schema::hasTable('projetos_recursos')) {
                        $q->orWhereExists(function ($sub) use ($usuarioId) {
                            $sub->select(DB::raw(1))
                                ->from('projetos_alocacoes as pa')
                                ->join('projetos_recursos as pr', 'pr.id', '=', 'pa.recurso_id')
                                ->whereColumn('pa.tarefa_id', 'pt.id')
                                ->where('pr.usuario_id', $usuarioId)
                                ->whereNull('pa.deleted_at')
                                ->whereNull('pr.deleted_at');
                        });
                    }
                });
            } elseif (!$isSede) {
                $usuariosUnidade = $this->listarUsuariosDasUnidades($unidadesAlvoIds);
                $codigosPermitidos = $this->codigosSgpeProjetosDasSiglas($unidadesAlvoSiglas);
                $query->where(function ($q) use ($usuariosUnidade, $codigosPermitidos) {
                    if (!empty($usuariosUnidade)) {
                        $q->whereIn('pt.usuario_id', $usuariosUnidade)
                          ->orWhereIn('p.usuario_id', $usuariosUnidade);
                    }
                    foreach ($codigosPermitidos as $cod) {
                        $q->orWhere('p.nome', 'like', "%{$cod}%");
                    }
                    if (empty($usuariosUnidade) && empty($codigosPermitidos)) {
                        $q->whereRaw('1 = 0');
                    }
                });
            }

            $tarefas = $query->get([
                'pt.id',
                'pt.nome',
                'pt.descricao',
                'pt.data_inicio',
                'pt.data_fim',
                'pt.inicio_marco',
                'pt.termino_marco',
                'pt.progresso',
                'pt.status',
                'p.id as projeto_id',
                'p.nome as projeto_nome',
                DB::raw('COALESCE(u.apelido, u.nome) as responsavel_nome'),
            ]);

            foreach ($tarefas as $t) {
                $concluido = $t->status === 'CONCLUIDO' || (float) ($t->progresso ?? 0) >= 100.0;
                $dtInicio = $this->parseData($t->data_inicio);
                $dtFim = $this->parseData($t->data_fim);
                $codProjeto = $this->extrairCodigoProjeto((string) $t->projeto_nome);

                if ((bool) $t->inicio_marco && $dtInicio && $dtInicio->copy()->startOfDay()->betweenIncluded($janelaInicio, $janelaFim)) {
                    $eventos[] = [
                        'id' => 'proj-marco-ini-' . $t->id,
                        'tipo' => 'PROJETO',
                        'subtipo' => 'Marco de Projeto',
                        'precisao' => 'EXATA',
                        'data_iso' => $dtInicio->format('Y-m-d'),
                        'hora' => $this->extrairHoraSignificativa($dtInicio),
                        'mes_referencia' => $dtInicio->format('Y-m'),
                        'prazo_label' => $dtInicio->format('d/m/Y') . ' (Início)',
                        'titulo' => trim((string) $t->nome),
                        'descricao' => trim((string) ($t->descricao ?: $t->projeto_nome)),
                        'unidade_sigla' => $codProjeto ?: 'Projeto',
                        'responsavel_nome' => $t->responsavel_nome ?: null,
                        'status' => $this->traduzirStatusProjeto((string) $t->status),
                        'progresso' => round((float) ($t->progresso ?? 0), 1),
                        'atrasado' => !$concluido && $dtInicio->copy()->startOfDay()->lt($hoje),
                        'concluido' => $concluido,
                        'codigo_ref' => $codProjeto,
                        'origem_id' => (string) $t->projeto_id,
                        'rota' => ['gestao', 'projeto'],
                        'query_params' => [],
                    ];
                }

                if ($dtFim && $dtFim->copy()->startOfDay()->betweenIncluded($janelaInicio, $janelaFim)) {
                    $ehMarco = (bool) $t->termino_marco;
                    $eventos[] = [
                        'id' => 'proj-tarefa-' . $t->id,
                        'tipo' => 'PROJETO',
                        'subtipo' => $ehMarco ? 'Marco de Projeto' : 'Tarefa de Projeto',
                        'precisao' => 'EXATA',
                        'data_iso' => $dtFim->format('Y-m-d'),
                        'hora' => $this->extrairHoraSignificativa($dtFim),
                        'mes_referencia' => $dtFim->format('Y-m'),
                        'prazo_label' => $dtFim->format('d/m/Y'),
                        'titulo' => trim((string) $t->nome),
                        'descricao' => trim((string) ($t->descricao ?: $t->projeto_nome)),
                        'unidade_sigla' => $codProjeto ?: 'Projeto',
                        'responsavel_nome' => $t->responsavel_nome ?: null,
                        'status' => $this->traduzirStatusProjeto((string) $t->status),
                        'progresso' => round((float) ($t->progresso ?? 0), 1),
                        'atrasado' => !$concluido && $dtFim->copy()->startOfDay()->lt($hoje),
                        'concluido' => $concluido,
                        'codigo_ref' => $codProjeto,
                        'origem_id' => (string) $t->projeto_id,
                        'rota' => ['gestao', 'projeto'],
                        'query_params' => [],
                    ];
                }
            }
        }

        // 2. Datas de entrega dos Projetos cadastrados (projetos.data_fim)
        if (Schema::hasTable('projetos')) {
            $projQuery = DB::table('projetos as p')
                ->leftJoin('usuarios as u', 'u.id', '=', 'p.usuario_id')
                ->whereNull('p.deleted_at')
                ->whereNotIn('p.status', ['CANCELADO'])
                ->whereNotNull('p.data_fim')
                ->whereBetween('p.data_fim', [$janelaInicio->copy()->startOfDay(), $janelaFim->copy()->endOfDay()]);

            if ($escopo === 'INDIVIDUAL') {
                $projQuery->where(function ($q) use ($usuarioId) {
                    $q->where('p.usuario_id', $usuarioId);
                    if (Schema::hasTable('projetos_alocacoes') && Schema::hasTable('projetos_recursos')) {
                        $q->orWhereExists(function ($sub) use ($usuarioId) {
                            $sub->select(DB::raw(1))
                                ->from('projetos_alocacoes as pa')
                                ->join('projetos_recursos as pr', 'pr.id', '=', 'pa.recurso_id')
                                ->whereColumn('pa.projeto_id', 'p.id')
                                ->where('pr.usuario_id', $usuarioId)
                                ->whereNull('pa.deleted_at')
                                ->whereNull('pr.deleted_at');
                        });
                    }
                });
            } elseif (!$isSede) {
                $usuariosUnidade = $this->listarUsuariosDasUnidades($unidadesAlvoIds);
                $codigosPermitidos = $this->codigosSgpeProjetosDasSiglas($unidadesAlvoSiglas);
                $projQuery->where(function ($q) use ($usuariosUnidade, $codigosPermitidos) {
                    if (!empty($usuariosUnidade)) {
                        $q->whereIn('p.usuario_id', $usuariosUnidade);
                    }
                    foreach ($codigosPermitidos as $cod) {
                        $q->orWhere('p.nome', 'like', "%{$cod}%");
                    }
                    if (empty($usuariosUnidade) && empty($codigosPermitidos)) {
                        $q->whereRaw('1 = 0');
                    }
                });
            }

            foreach ($projQuery->get([
                'p.id',
                'p.nome',
                'p.descricao',
                'p.status',
                'p.data_fim',
                'p.progresso',
                DB::raw('COALESCE(u.apelido, u.nome) as responsavel_nome'),
            ]) as $p) {
                $dtFim = $this->parseData($p->data_fim);
                if (!$dtFim) {
                    continue;
                }
                $concluido = $p->status === 'CONCLUIDO' || (float) ($p->progresso ?? 0) >= 100.0;
                $cod = $this->extrairCodigoProjeto((string) $p->nome);

                $eventos[] = [
                    'id' => 'projeto-fim-' . $p->id,
                    'tipo' => 'PROJETO',
                    'subtipo' => 'Encerramento de Projeto',
                    'precisao' => 'EXATA',
                    'data_iso' => $dtFim->format('Y-m-d'),
                    'hora' => null,
                    'mes_referencia' => $dtFim->format('Y-m'),
                    'prazo_label' => $dtFim->format('d/m/Y'),
                    'titulo' => trim((string) $p->nome),
                    'descricao' => trim((string) ($p->descricao ?? '')),
                    'unidade_sigla' => $cod ?: 'Projeto',
                    'responsavel_nome' => $p->responsavel_nome ?: null,
                    'status' => $this->traduzirStatusProjeto((string) $p->status),
                    'progresso' => round((float) ($p->progresso ?? 0), 1),
                    'atrasado' => !$concluido && $dtFim->copy()->startOfDay()->lt($hoje),
                    'concluido' => $concluido,
                    'codigo_ref' => $cod,
                    'origem_id' => (string) $p->id,
                    'rota' => ['gestao', 'projeto'],
                    'query_params' => [],
                ];
            }
        }

        // 3. Marcos aproximados dos Projetos Estruturantes / GTs (sgpe_projetos)
        if ($escopo === 'SETORIAL' && Schema::hasTable('sgpe_projetos') && !empty($unidadesAlvoIds)) {
            $sgpeQuery = DB::table('sgpe_projetos');
            if (!$isSede && !empty($unidadesAlvoSiglas)) {
                $sgpeQuery->where(function ($q) use ($unidadesAlvoSiglas) {
                    foreach ($unidadesAlvoSiglas as $sigla) {
                        $q->orWhere('lider', 'like', "%{$sigla}%")
                          ->orWhere('unidades_participantes', 'like', "%{$sigla}%");
                    }
                });
            }

            foreach ($sgpeQuery->get() as $sp) {
                $prazoTexto = trim((string) ($sp->prazo ?? ''));
                if ($prazoTexto === '') {
                    continue;
                }
                $ancora = $this->parseData($sp->created_at ?? null);
                $ocorrencias = CalendarioPrazoParser::resolverOcorrenciasNoPeriodo(
                    $prazoTexto,
                    $janelaInicio,
                    $janelaFim,
                    $ancora
                );
                $concluido = str_contains(mb_strtolower((string) ($sp->status ?? '')), 'conclu');

                foreach ($ocorrencias as $idx => $occ) {
                    $atrasado = !$concluido && (
                        $occ['data_iso'] !== null
                            ? Carbon::parse($occ['data_iso'])->lt($hoje)
                            : strcmp($occ['mes_referencia'], $mesAtual) < 0
                    );

                    $eventos[] = [
                        'id' => 'sgpe-proj-' . $sp->id . '-' . $occ['mes_referencia'] . '-' . $idx,
                        'tipo' => 'PROJETO',
                        'subtipo' => 'Marco de Projeto Estruturante',
                        'precisao' => $occ['precisao'],
                        'data_iso' => $occ['data_iso'],
                        'hora' => null,
                        'mes_referencia' => $occ['mes_referencia'],
                        'prazo_label' => $occ['prazo_label'],
                        'titulo' => "[{$sp->codigo}] {$sp->titulo}",
                        'descricao' => trim((string) ($sp->objetivo ?? '')),
                        'unidade_sigla' => (string) ($sp->lider ?? ''),
                        'responsavel_nome' => null,
                        'status' => (string) ($sp->status ?? 'Em andamento'),
                        'progresso' => null,
                        'atrasado' => $atrasado,
                        'concluido' => $concluido,
                        'codigo_ref' => (string) $sp->codigo,
                        'origem_id' => (string) $sp->id,
                        'rota' => ['gestao', 'projeto'],
                        'query_params' => [],
                    ];
                }
            }
        }

        return $eventos;
    }

    /** @return list<array<string, mixed>> */
    private function coletarTarefas(
        Usuario $usuario,
        string $escopo,
        array $unidadesAlvoIds,
        Carbon $janelaInicio,
        Carbon $janelaFim,
    ): array {
        if (!Schema::hasTable('atividades')) {
            return [];
        }
        if ($escopo === 'SETORIAL' && empty($unidadesAlvoIds)) {
            return [];
        }

        $query = DB::table('atividades as a')
            ->leftJoin('unidades as u', 'u.id', '=', 'a.unidade_id')
            ->leftJoin('usuarios as us', 'us.id', '=', 'a.usuario_id')
            ->whereNull('a.deleted_at')
            ->whereNull('a.data_arquivamento')
            ->whereRaw(
                'COALESCE(a.data_estipulada_entrega, a.data_entrega, a.data_inicio) BETWEEN ? AND ?',
                [$janelaInicio->copy()->startOfDay()->toDateTimeString(), $janelaFim->copy()->endOfDay()->toDateTimeString()]
            );

        if ($escopo === 'INDIVIDUAL') {
            $query->where('a.usuario_id', (string) $usuario->id);
        } else {
            $query->whereIn('a.unidade_id', $unidadesAlvoIds);
        }

        $atividades = $query->get([
            'a.id',
            'a.numero',
            'a.descricao',
            'a.status',
            'a.progresso',
            'a.data_estipulada_entrega',
            'a.data_entrega',
            'a.data_inicio',
            'u.sigla as unidade_sigla',
            DB::raw('COALESCE(us.apelido, us.nome) as responsavel_nome'),
        ]);

        $hoje = now()->startOfDay();
        $eventos = [];

        foreach ($atividades as $atv) {
            $dtRef = $this->parseData($atv->data_estipulada_entrega ?? $atv->data_entrega ?? $atv->data_inicio);
            if (!$dtRef) {
                continue;
            }
            $concluido = $atv->status === 'CONCLUIDO' || (float) ($atv->progresso ?? 0) >= 100.0;

            $eventos[] = [
                'id' => 'tarefa-' . $atv->id,
                'tipo' => 'TAREFA',
                'subtipo' => 'Tarefa Operacional',
                'precisao' => 'EXATA',
                'data_iso' => $dtRef->format('Y-m-d'),
                'hora' => $this->extrairHoraSignificativa($dtRef),
                'mes_referencia' => $dtRef->format('Y-m'),
                'prazo_label' => $dtRef->format('d/m/Y'),
                'titulo' => Str::limit(trim((string) $atv->descricao), 130),
                'descricao' => trim((string) $atv->descricao),
                'unidade_sigla' => (string) ($atv->unidade_sigla ?? ''),
                'responsavel_nome' => $atv->responsavel_nome ?: null,
                'status' => $concluido ? 'Concluída' : match ((string) $atv->status) {
                    'INICIADO' => 'Em andamento',
                    'PAUSADO' => 'Pausada',
                    default => 'Aberta',
                },
                'progresso' => round((float) ($atv->progresso ?? 0), 1),
                'atrasado' => !$concluido && $dtRef->copy()->startOfDay()->lt($hoje),
                'concluido' => $concluido,
                'codigo_ref' => $atv->numero ? "ATV-{$atv->numero}" : null,
                'origem_id' => (string) $atv->id,
                'rota' => ['gestao', 'atividade'],
                'query_params' => [],
            ];
        }

        return $eventos;
    }

    /** @return list<array<string, mixed>> */
    private function coletarCorregedoria(
        Usuario $usuario,
        string $escopo,
        Carbon $janelaInicio,
        Carbon $janelaFim,
    ): array {
        if (!Schema::hasTable('relatorios_corregedoria')) {
            return [];
        }

        $hoje = now()->startOfDay();
        $eventos = [];

        $cursor = $janelaInicio->copy()->startOfMonth();
        $fimMes = $janelaFim->copy()->endOfMonth();

        while ($cursor->lte($fimMes)) {
            $ano = $cursor->year;
            $mes = $cursor->month;
            $dtQuinto = CalendarioPrazoParser::calcularQuintoDiaUtil($ano, $mes);

            if ($dtQuinto->betweenIncluded($janelaInicio->copy()->startOfDay(), $janelaFim->copy()->endOfDay())) {
                $nomeMes = self::NOMES_MESES[$mes] ?? (string) $mes;

                if ($escopo === 'INDIVIDUAL') {
                    $rel = DB::table('relatorios_corregedoria')
                        ->where('usuario_id', (string) $usuario->id)
                        ->where('mes', $mes)
                        ->where('ano', $ano)
                        ->whereNull('deleted_at')
                        ->first(['id', 'status']);

                    $statusCod = $rel ? (string) $rel->status : 'NAO_INICIADO';
                    $concluido = in_array($statusCod, ['CONCLUIDO_ASSINADO', 'HOMOLOGADO'], true);
                    $statusLabel = match ($statusCod) {
                        'RASCUNHO' => 'Em rascunho',
                        'CONCLUIDO_ASSINADO' => 'Assinado (aguardando homologação)',
                        'HOMOLOGADO' => 'Homologado',
                        'RETIFICACAO' => 'Em retificação',
                        default => 'Pendente',
                    };

                    $eventos[] = [
                        'id' => "corregedoria-ind-{$ano}-{$mes}",
                        'tipo' => 'CORREGEDORIA',
                        'subtipo' => 'Relatório Mensal',
                        'precisao' => 'EXATA',
                        'data_iso' => $dtQuinto->format('Y-m-d'),
                        'hora' => null,
                        'mes_referencia' => sprintf('%04d-%02d', $ano, $mes),
                        'prazo_label' => $dtQuinto->format('d/m/Y') . ' (5º dia útil)',
                        'titulo' => "Relatório Mensal de Atividades ({$nomeMes}/{$ano})",
                        'descricao' => 'Fechamento e assinatura digital do Relatório Mensal da Corregedoria-Geral.',
                        'unidade_sigla' => 'CG',
                        'responsavel_nome' => $usuario->apelido ?: $usuario->nome,
                        'status' => $statusLabel,
                        'progresso' => $concluido ? 100.0 : ($statusCod === 'RASCUNHO' ? 50.0 : 0.0),
                        'atrasado' => !$concluido && $dtQuinto->lt($hoje),
                        'concluido' => $concluido,
                        'codigo_ref' => 'CG',
                        'origem_id' => $rel?->id ? (string) $rel->id : "cg-{$ano}-{$mes}",
                        'rota' => ['gestao', 'corregedoria', 'meu-relatorio'],
                        'query_params' => [],
                    ];
                } else {
                    $eventos[] = [
                        'id' => "corregedoria-set-{$ano}-{$mes}",
                        'tipo' => 'CORREGEDORIA',
                        'subtipo' => 'Marco Institucional',
                        'precisao' => 'EXATA',
                        'data_iso' => $dtQuinto->format('Y-m-d'),
                        'hora' => null,
                        'mes_referencia' => sprintf('%04d-%02d', $ano, $mes),
                        'prazo_label' => $dtQuinto->format('d/m/Y') . ' (5º dia útil)',
                        'titulo' => "Prazo de fechamento — Relatório Mensal ({$nomeMes}/{$ano})",
                        'descricao' => 'Data limite institucional (5º dia útil) para assinatura e envio dos relatórios mensais à Corregedoria.',
                        'unidade_sigla' => 'CG',
                        'responsavel_nome' => null,
                        'status' => $dtQuinto->lt($hoje) ? 'Encerrado' : 'Previsto',
                        'progresso' => null,
                        'atrasado' => false,
                        'concluido' => false,
                        'codigo_ref' => 'CG',
                        'origem_id' => "cg-{$ano}-{$mes}",
                        'rota' => ['gestao', 'corregedoria', 'meu-relatorio'],
                        'query_params' => [],
                    ];
                }
            }

            $cursor->addMonthNoOverflow();
        }

        return $eventos;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function resolverJanela(mixed $inicioRaw, mixed $fimRaw): array
    {
        $inicio = $this->parseData($inicioRaw)?->startOfDay() ?? now()->startOfMonth()->startOfDay();
        $fim = $this->parseData($fimRaw)?->endOfDay() ?? $inicio->copy()->endOfMonth()->endOfDay();

        if ($fim->lt($inicio)) {
            $fim = $inicio->copy()->endOfMonth()->endOfDay();
        }

        if ($inicio->diffInDays($fim) > 180) {
            $fim = $inicio->copy()->addDays(180)->endOfDay();
        }

        return [$inicio, $fim];
    }

    /** @return list<string> */
    private function normalizarTipos(mixed $raw): array
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return self::TIPOS_VALIDOS;
        }

        $lista = is_array($raw) ? $raw : explode(',', (string) $raw);
        $validos = array_values(array_intersect(
            self::TIPOS_VALIDOS,
            array_map(fn ($v) => mb_strtoupper(trim((string) $v)), $lista)
        ));

        return !empty($validos) ? $validos : self::TIPOS_VALIDOS;
    }

    /**
     * @param list<string> $vinculadasDiretas
     * @return list<array{id: string, sigla: string, nome: string, vinculada: bool}>
     */
    private function listarUnidadesDisponiveis(Usuario $usuario, bool $escopoGlobal, array $vinculadasDiretas): array
    {
        if (!Schema::hasTable('unidades')) {
            return [];
        }

        $query = DB::table('unidades')
            ->whereNull('deleted_at')
            ->whereNull('data_inativacao');

        if (!$escopoGlobal) {
            $permitidas = array_values(array_unique(array_merge(
                $this->authorization->unidadesPermitidasIds($usuario),
                $this->authorization->unidadesComDelegacaoIds($usuario)
            )));
            if (empty($permitidas)) {
                return [];
            }
            $query->whereIn('id', $permitidas);
        }

        $rows = $query->orderBy('sigla')->get(['id', 'sigla', 'nome']);

        $lista = $rows->map(fn ($u) => [
            'id' => (string) $u->id,
            'sigla' => (string) $u->sigla,
            'nome' => (string) $u->nome,
            'vinculada' => in_array((string) $u->id, $vinculadasDiretas, true),
        ])->values()->all();

        usort($lista, function (array $a, array $b): int {
            if ($a['vinculada'] !== $b['vinculada']) {
                return $a['vinculada'] ? -1 : 1;
            }

            return strcmp($a['sigla'], $b['sigla']);
        });

        return $lista;
    }

    /**
     * @param list<array{id: string, sigla: string, nome: string, vinculada: bool}> $unidadesDisponiveis
     * @param list<string> $vinculadasDiretas
     */
    private function resolverUnidadeSelecionada(
        Usuario $usuario,
        mixed $unidadeSolicitada,
        array $unidadesDisponiveis,
        array $vinculadasDiretas,
    ): ?string {
        $solicitada = trim((string) ($unidadeSolicitada ?? ''));
        if ($solicitada !== '') {
            if (!$this->authorization->podeConsultarUnidade($usuario, $solicitada)) {
                throw new ForbiddenException(ExecucaoUnidadeAuthorization::MSG_CONSULTA_NEGADA);
            }

            return $solicitada;
        }

        if (!empty($vinculadasDiretas)) {
            if (Schema::hasTable('planos_entregas')) {
                $comPlano = DB::table('planos_entregas')
                    ->whereNull('deleted_at')
                    ->whereNull('data_arquivamento')
                    ->where('status', StatusEnum::ATIVO->value)
                    ->whereIn('unidade_id', $vinculadasDiretas)
                    ->pluck('unidade_id')
                    ->first();

                if ($comPlano) {
                    return (string) $comPlano;
                }
            }

            return (string) $vinculadasDiretas[0];
        }

        return $unidadesDisponiveis[0]['id'] ?? null;
    }

    /** @return list<string> */
    private function expandirUnidadesAlvo(string $unidadeId, bool $incluirSubordinadas): array
    {
        if (!$incluirSubordinadas || !Schema::hasTable('unidades')) {
            return [$unidadeId];
        }

        $ids = DB::table('unidades')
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

    /** @return list<string> */
    private function listarUsuariosDasUnidades(array $unidadeIds): array
    {
        if (empty($unidadeIds) || !Schema::hasTable('unidades_integrantes')) {
            return [];
        }

        return DB::table('unidades_integrantes')
            ->whereIn('unidade_id', $unidadeIds)
            ->whereNull('deleted_at')
            ->pluck('usuario_id')
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();
    }

    /** @return list<string> */
    private function codigosSgpeProjetosDasSiglas(array $siglas): array
    {
        if (empty($siglas) || !Schema::hasTable('sgpe_projetos')) {
            return [];
        }

        return DB::table('sgpe_projetos')
            ->where(function ($q) use ($siglas) {
                foreach ($siglas as $sigla) {
                    $q->orWhere('lider', 'like', "%{$sigla}%")
                      ->orWhere('unidades_participantes', 'like', "%{$sigla}%");
                }
            })
            ->pluck('codigo')
            ->filter()
            ->map(fn ($c) => (string) $c)
            ->unique()
            ->values()
            ->all();
    }

    private function extrairCodigoProjeto(string $nome): ?string
    {
        if (preg_match('/\[([^\]]+)\]/', $nome, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    private function traduzirStatusProjeto(string $status): string
    {
        return match (mb_strtoupper($status)) {
            'PLANEJADO' => 'Planejado',
            'INICIADO' => 'Em andamento',
            'CONCLUIDO' => 'Concluído',
            'SUSPENSO' => 'Suspenso',
            'FALHO' => 'Com impedimento',
            'AGUARDANDO' => 'Aguardando',
            default => $status ?: 'Em andamento',
        };
    }

    private function extrairHoraSignificativa(Carbon $dt): ?string
    {
        $hora = $dt->format('H:i');
        if ($hora === '00:00' || $hora === '23:59') {
            return null;
        }

        return $hora;
    }

    private function parseData(mixed $valor): ?Carbon
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if ($valor instanceof Carbon) {
            return $valor->copy();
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
}
