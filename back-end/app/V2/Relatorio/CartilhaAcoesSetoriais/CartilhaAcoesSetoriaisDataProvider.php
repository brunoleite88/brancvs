<?php

declare(strict_types=1);

namespace App\V2\Relatorio\CartilhaAcoesSetoriais;

use App\Models\Usuario;
use App\Repository\UnidadeRepository;
use App\Support\UnidadeVinculoChecker;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Consolida os dados reais do banco para a Cartilha de Ações Setoriais:
 * - Capítulo 01 (Metas Pactuadas): KRs estratégicos (`planejamentos_objetivos`) vinculados às entregas
 *   do escopo, agrupados por Eixo Temático e Objetivo Estratégico.
 * - Capítulo 02 (Ações e Subações Sugeridas): Entregas (`planos_entregas_entregas`) estruturadas em
 *   O Quê (`descricao`), Como (`descricao_entrega` + subações aninhadas se houver), Quando (prazo
 *   extraído de `descricao_meta`/`etiquetas`/vigência) e Com Quem (unidade, gestor, papel, coexecutores e responsável).
 */
class CartilhaAcoesSetoriaisDataProvider
{
    public function __construct(private readonly UnidadeRepository $unidadeRepository) {}

    /**
     * @param list<string>|null $unidadesPermitidas null = escopo total
     */
    public function getOpcoes(Usuario $usuario, bool $escopoTotal, ?array $unidadesPermitidas): array
    {
        $conn = DB::connection('tenant');

        $unidadesQuery = $conn->table('unidades as u')
            ->whereNull('u.deleted_at')
            ->whereNull('u.data_inativacao')
            ->orderBy('u.sigla')
            ->orderBy('u.nome');

        if ($unidadesPermitidas !== null) {
            if ($unidadesPermitidas === []) {
                $unidadesQuery->whereRaw('1 = 0');
            } else {
                $unidadesQuery->whereIn('u.id', $unidadesPermitidas);
            }
        }

        $planosPorUnidade = $conn->table('planos_entregas')
            ->whereNull('deleted_at')
            ->selectRaw('unidade_id, COUNT(*) as total_planos')
            ->groupBy('unidade_id')
            ->pluck('total_planos', 'unidade_id')
            ->all();

        $unidades = $unidadesQuery->get(['u.id', 'u.sigla', 'u.nome'])
            ->map(fn ($u) => [
                'id' => (string) $u->id,
                'sigla' => (string) $u->sigla,
                'nome' => (string) $u->nome,
                'qtd_planos' => (int) ($planosPorUnidade[$u->id] ?? 0),
            ])
            ->values()
            ->all();

        $eixos = [];
        if (Schema::connection('tenant')->hasTable('eixos_tematicos')) {
            $eixos = $conn->table('eixos_tematicos')
                ->whereNull('deleted_at')
                ->orderBy('nome')
                ->get(['id', 'nome', 'cor'])
                ->map(fn ($e) => [
                    'id' => (string) $e->id,
                    'nome' => (string) $e->nome,
                    'cor' => (string) ($e->cor ?? ''),
                ])
                ->values()
                ->all();
        }

        $vinculadas = UnidadeVinculoChecker::unidadesVinculadasIds($usuario);
        $unidadePadraoId = null;
        if (!$escopoTotal) {
            $unidadePadraoId = $vinculadas[0] ?? ($unidades[0]['id'] ?? null);
        } elseif ($vinculadas !== []) {
            // Se a unidade vinculada do usuário tiver plano de entrega, sugere ela; senão, escopo institucional (null)
            foreach ($vinculadas as $uid) {
                if (($planosPorUnidade[$uid] ?? 0) > 0) {
                    $unidadePadraoId = $uid;
                    break;
                }
            }
        }

        return [
            'escopo_total' => $escopoTotal,
            'unidade_padrao_id' => $unidadePadraoId,
            'unidades' => $unidades,
            'eixos' => $eixos,
        ];
    }

    /**
     * @param list<string>|null $unidadesPermitidas null = escopo total
     */
    public function getCartilha(array $params, ?array $unidadesPermitidas = null): array
    {
        $conn = DB::connection('tenant');
        $hoje = now();
        $orientacao = ($params['orientacao'] ?? 'paisagem') === 'retrato' ? 'retrato' : 'paisagem';

        $unidadeIdsFiltro = $this->resolverUnidadesFiltro(
            $params['unidade_id'] ?? null,
            (bool) ($params['incluir_unidades_subordinadas'] ?? false),
            $unidadesPermitidas
        );

        $entidadeInfo = $this->carregarEntidade();

        $query = $conn->table('planos_entregas as pe')
            ->join('unidades as u', 'u.id', '=', 'pe.unidade_id')
            ->whereNull('pe.deleted_at')
            ->whereNull('u.deleted_at')
            ->orderBy('u.sigla')
            ->orderBy('pe.numero');

        if ($unidadeIdsFiltro !== null) {
            if ($unidadeIdsFiltro === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('pe.unidade_id', $unidadeIdsFiltro);
            }
        }

        if (!empty($params['somente_vigentes'])) {
            $query->whereDate('pe.data_inicio', '<=', $hoje)
                ->where(function ($q) use ($hoje) {
                    $q->whereNull('pe.data_fim')->orWhereDate('pe.data_fim', '>=', $hoje);
                });
        }

        if (!empty($params['periodoInicio']) && !empty($params['periodoFim'])) {
            $query->where(function ($q) use ($params) {
                $q->whereDate('pe.data_inicio', '<=', $params['periodoFim'])
                    ->where(function ($inner) use ($params) {
                        $inner->whereNull('pe.data_fim')->orWhereDate('pe.data_fim', '>=', $params['periodoInicio']);
                    });
            });
        } elseif (!empty($params['periodoInicio'])) {
            $query->whereDate('pe.data_inicio', '>=', $params['periodoInicio']);
        } elseif (!empty($params['periodoFim'])) {
            $query->whereDate('pe.data_fim', '<=', $params['periodoFim']);
        }

        if (!empty($params['numero'])) {
            $query->where('pe.numero', 'like', '%' . $params['numero'] . '%');
        }

        if (!empty($params['status']) && Schema::connection('tenant')->hasTable('status_justificativas')) {
            $query->whereExists(function ($sub) use ($params) {
                $sub->selectRaw('1')
                    ->from('status_justificativas as sj')
                    ->whereColumn('sj.plano_entrega_id', 'pe.id')
                    ->where('sj.status', $params['status'])
                    ->orderByDesc('sj.created_at')
                    ->limit(1);
            });
        }

        $planos = $query->get([
            'pe.id', 'pe.numero', 'pe.nome', 'pe.data_inicio', 'pe.data_fim',
            'pe.unidade_id', 'u.nome as unidade_nome', 'u.sigla as unidade_sigla',
        ]);

        $planoIds = $planos->pluck('id')->all();
        $unidadeIdsPresentes = $planos->pluck('unidade_id')->unique()->values()->all();
        if (!empty($params['unidade_id']) && !in_array($params['unidade_id'], $unidadeIdsPresentes, true)) {
            $unidadeIdsPresentes[] = $params['unidade_id'];
        }

        $gestoresPorUnidade = $this->carregarGestoresPorUnidade($unidadeIdsPresentes);

        // Carrega todas as entregas dos planos selecionados em lote
        $entregasPorPlano = [];
        $todasEntregasIds = [];
        if ($planoIds !== []) {
            $temResponsavel = Schema::connection('tenant')->hasColumn('planos_entregas_entregas', 'responsavel_id');
            $temEtiquetas = Schema::connection('tenant')->hasColumn('planos_entregas_entregas', 'etiquetas');
            $temProgresso = Schema::connection('tenant')->hasColumn('planos_entregas_entregas', 'progresso_realizado');

            $entregasQuery = $conn->table('planos_entregas_entregas as pee')
                ->leftJoin('unidades as ud', 'ud.id', '=', 'pee.unidade_id')
                ->whereIn('pee.plano_entrega_id', $planoIds)
                ->whereNull('pee.deleted_at')
                ->orderBy('pee.data_inicio')
                ->orderBy('pee.descricao');

            if ($temResponsavel) {
                $entregasQuery->leftJoin('usuarios as ur', 'ur.id', '=', 'pee.responsavel_id');
            }

            $cols = [
                'pee.id', 'pee.plano_entrega_id', 'pee.entrega_pai_id',
                'pee.descricao', 'pee.descricao_entrega', 'pee.descricao_meta',
                'pee.meta', 'pee.destinatario', 'pee.data_inicio', 'pee.data_fim',
                'pee.unidade_id', 'ud.nome as unidade_demanda_nome', 'ud.sigla as unidade_demanda_sigla',
            ];
            if ($temResponsavel) {
                $cols[] = 'ur.nome as responsavel_nome';
            }
            if ($temEtiquetas) {
                $cols[] = 'pee.etiquetas';
            }
            if ($temProgresso) {
                $cols[] = 'pee.progresso_realizado';
            }

            foreach ($entregasQuery->get($cols) as $row) {
                $entregasPorPlano[$row->plano_entrega_id][] = $row;
                $todasEntregasIds[] = (string) $row->id;
            }
        }

        // Carrega KRs / Objetivos / Eixos vinculados às entregas em lote
        $objetivosPorEntrega = $this->carregarObjetivosPorEntrega($todasEntregasIds);

        $eixoFiltroId = $params['eixo_tematico_id'] ?? null;
        $buscaLower = !empty($params['busca']) ? mb_strtolower((string) $params['busca'], 'UTF-8') : null;

        // Agregadores do Capítulo 01 (Metas Pactuadas por Eixo) e Capítulo 02 (Ações por Unidade/Plano)
        $eixosMap = [];
        $metasAgregadas = [];
        $unidadesMap = [];
        $governancaMap = [];

        $totalAcoes = 0;
        $totalSubacoes = 0;
        $somaProgresso = 0.0;
        $qtdComProgresso = 0;
        $minInicio = null;
        $maxFim = null;

        foreach ($planos as $plano) {
            if (!empty($plano->data_inicio) && ($minInicio === null || $plano->data_inicio < $minInicio)) {
                $minInicio = $plano->data_inicio;
            }
            if (!empty($plano->data_fim) && ($maxFim === null || $plano->data_fim > $maxFim)) {
                $maxFim = $plano->data_fim;
            }

            $rawEntregas = $entregasPorPlano[$plano->id] ?? [];

            // Indexa filhos por entrega_pai_id para suportar subações aninhadas se existirem
            $filhosPorPai = [];
            $raizes = [];
            $idsNoPlano = [];
            foreach ($rawEntregas as $row) {
                $idsNoPlano[(string) $row->id] = true;
            }
            foreach ($rawEntregas as $row) {
                $paiId = (string) ($row->entrega_pai_id ?? '');
                if ($paiId !== '' && isset($idsNoPlano[$paiId])) {
                    $filhosPorPai[$paiId][] = $row;
                } else {
                    $raizes[] = $row;
                }
            }

            $acoesDoPlano = [];
            $gestorUnidade = $gestoresPorUnidade[$plano->unidade_id] ?? 'Gestor não designado';

            foreach ($raizes as $row) {
                $objs = $objetivosPorEntrega[(string) $row->id] ?? [];
                $metaPrincipal = $objs[0] ?? null;

                // Filtro por eixo temático
                if ($eixoFiltroId !== null) {
                    $bateEixo = false;
                    foreach ($objs as $o) {
                        if (($o['eixo_id'] ?? null) === $eixoFiltroId) {
                            $bateEixo = true;
                            break;
                        }
                    }
                    if (!$bateEixo) {
                        continue;
                    }
                }

                $acaoFormatada = $this->formatarAcao(
                    $row,
                    $plano,
                    $gestorUnidade,
                    $objs,
                    $filhosPorPai
                );

                // Filtro textual (busca em ação, subação, KR, eixo, coexecutores, SEI, prazo)
                if ($buscaLower !== null && !$this->acaoCombinaBusca($acaoFormatada, $buscaLower)) {
                    continue;
                }

                $acoesDoPlano[] = $acaoFormatada;
                $totalAcoes++;
                if ($acaoFormatada['como'] !== '' || !empty($acaoFormatada['subacoes'])) {
                    $totalSubacoes += max(1, count($acaoFormatada['subacoes']));
                }

                $prog = (float) $acaoFormatada['progresso_realizado'];
                $somaProgresso += $prog;
                $qtdComProgresso++;

                // Atualiza governança da unidade
                $uId = (string) $plano->unidade_id;
                if (!isset($governancaMap[$uId])) {
                    $governancaMap[$uId] = [
                        'id' => $uId,
                        'sigla' => (string) $plano->unidade_sigla,
                        'nome' => (string) $plano->unidade_nome,
                        'gestor' => $gestorUnidade,
                        'krs_ids' => [],
                        'qtd_acoes' => 0,
                        'coexecutores' => [],
                        'soma_progresso' => 0.0,
                    ];
                }
                $governancaMap[$uId]['qtd_acoes']++;
                $governancaMap[$uId]['soma_progresso'] += $prog;
                foreach ($acaoFormatada['coexecutores_lista'] as $coex) {
                    if ($coex !== '' && mb_strtoupper($coex, 'UTF-8') !== mb_strtoupper((string) $plano->unidade_sigla, 'UTF-8')) {
                        $governancaMap[$uId]['coexecutores'][$coex] = true;
                    }
                }

                // Alimenta Capítulo 01 (Metas Pactuadas — KRs estratégicos)
                $metasAlvo = $objs !== [] ? $objs : [[
                    'kr_id' => 'sem-kr:' . $plano->id . ':' . $row->id,
                    'kr_codigo' => 'META',
                    'kr_nome_limpo' => $acaoFormatada['acao'],
                    'kr_nome_completo' => $acaoFormatada['acao'],
                    'kr_sequencia' => 9999,
                    'objetivo_nome' => 'Meta Setorial Pactuada no Plano de Entrega',
                    'eixo_id' => 'sem-eixo',
                    'eixo_nome' => 'Metas Complementares dos Planos de Entrega',
                    'eixo_cor' => '#475569',
                ]];

                foreach ($metasAlvo as $metaInfo) {
                    if ($eixoFiltroId !== null && ($metaInfo['eixo_id'] ?? null) !== $eixoFiltroId) {
                        continue;
                    }
                    $krKey = (string) $metaInfo['kr_id'];
                    $governancaMap[$uId]['krs_ids'][$krKey] = true;

                    $eixoKey = (string) ($metaInfo['eixo_id'] ?: 'sem-eixo');
                    if (!isset($eixosMap[$eixoKey])) {
                        $eixosMap[$eixoKey] = [
                            'id' => $eixoKey,
                            'nome' => (string) ($metaInfo['eixo_nome'] ?: 'Metas Complementares dos Planos de Entrega'),
                            'cor' => (string) ($metaInfo['eixo_cor'] ?: '#0F2B4C'),
                            'metas_keys' => [],
                        ];
                    }
                    $eixosMap[$eixoKey]['metas_keys'][$krKey] = true;

                    if (!isset($metasAgregadas[$krKey])) {
                        $metasAgregadas[$krKey] = [
                            'id' => $krKey,
                            'codigo' => (string) $metaInfo['kr_codigo'],
                            'nome' => (string) $metaInfo['kr_nome_limpo'],
                            'nome_completo' => (string) $metaInfo['kr_nome_completo'],
                            'sequencia' => (int) ($metaInfo['kr_sequencia'] ?? 9999),
                            'objetivo_nome' => (string) ($metaInfo['objetivo_nome'] ?: '—'),
                            'eixo_id' => $eixoKey,
                            'eixo_nome' => $eixosMap[$eixoKey]['nome'],
                            'qtd_acoes' => 0,
                            'unidades_siglas' => [],
                            'soma_progresso' => 0.0,
                        ];
                    }
                    $metasAgregadas[$krKey]['qtd_acoes']++;
                    $metasAgregadas[$krKey]['unidades_siglas'][(string) $plano->unidade_sigla] = true;
                    $metasAgregadas[$krKey]['soma_progresso'] += $prog;
                }
            }

            if ($acoesDoPlano === []) {
                continue;
            }

            // Ordena ações do plano por código do KR e depois descrição
            usort($acoesDoPlano, static fn (array $a, array $b): int => strcmp($a['kr_codigo'] . '|' . $a['acao'], $b['kr_codigo'] . '|' . $b['acao']));

            $uId = (string) $plano->unidade_id;
            if (!isset($unidadesMap[$uId])) {
                $unidadesMap[$uId] = [
                    'id' => $uId,
                    'sigla' => (string) $plano->unidade_sigla,
                    'nome' => (string) $plano->unidade_nome,
                    'gestor' => $gestorUnidade,
                    'planos' => [],
                ];
            }

            $unidadesMap[$uId]['planos'][] = [
                'id' => (string) $plano->id,
                'numero' => (int) $plano->numero,
                'nome' => (string) $plano->nome,
                'data_inicio' => $this->formatarData($plano->data_inicio),
                'data_fim' => $this->formatarData($plano->data_fim),
                'vigencia' => $this->formatarData($plano->data_inicio) . ' a ' . $this->formatarData($plano->data_fim),
                'qtd_acoes' => count($acoesDoPlano),
                'acoes' => $acoesDoPlano,
            ];
        }

        // Monta estrutura final do Capítulo 01 (metas_por_eixo) ordenada naturalmente
        $metasPorEixo = [];
        uasort($eixosMap, static fn (array $a, array $b): int => strnatcasecmp($a['nome'], $b['nome']));
        foreach ($eixosMap as $eixo) {
            $listaMetas = [];
            foreach (array_keys($eixo['metas_keys']) as $krKey) {
                $m = $metasAgregadas[$krKey];
                $siglas = array_keys($m['unidades_siglas']);
                sort($siglas, SORT_NATURAL | SORT_FLAG_CASE);
                $listaMetas[] = [
                    'id' => $m['id'],
                    'codigo' => $m['codigo'],
                    'nome' => $m['nome'],
                    'nome_completo' => $m['nome_completo'],
                    'sequencia' => $m['sequencia'],
                    'objetivo_nome' => $m['objetivo_nome'],
                    'qtd_acoes' => $m['qtd_acoes'],
                    'unidades_siglas' => implode(', ', $siglas),
                    'progresso_medio' => $m['qtd_acoes'] > 0 ? round($m['soma_progresso'] / $m['qtd_acoes'], 1) : 0.0,
                ];
            }
            usort($listaMetas, static function (array $a, array $b): int {
                $cmp = $a['sequencia'] <=> $b['sequencia'];
                return $cmp !== 0 ? $cmp : strnatcasecmp($a['codigo'], $b['codigo']);
            });

            $metasPorEixo[] = [
                'id' => $eixo['id'],
                'nome' => $eixo['nome'],
                'cor' => $eixo['cor'],
                'qtd_metas' => count($listaMetas),
                'qtd_acoes' => array_sum(array_column($listaMetas, 'qtd_acoes')),
                'metas' => $listaMetas,
            ];
        }

        // Monta Governança por Unidade (Seção 2.2)
        $governancaUnidades = [];
        foreach ($governancaMap as $g) {
            $parceiros = array_keys($g['coexecutores']);
            sort($parceiros, SORT_NATURAL | SORT_FLAG_CASE);
            $governancaUnidades[] = [
                'id' => $g['id'],
                'sigla' => $g['sigla'],
                'nome' => $g['nome'],
                'gestor' => $g['gestor'],
                'qtd_metas' => count($g['krs_ids']),
                'qtd_acoes' => $g['qtd_acoes'],
                'progresso_medio' => $g['qtd_acoes'] > 0 ? round($g['soma_progresso'] / $g['qtd_acoes'], 1) : 0.0,
                'coexecutores' => $parceiros !== [] ? implode(', ', $parceiros) : 'Execução direta na unidade',
            ];
        }
        usort($governancaUnidades, static fn (array $a, array $b): int => strnatcasecmp($a['sigla'], $b['sigla']));

        // Resolve unidade raiz selecionada (mesmo que não tenha entregas após filtro)
        $unidadeRaiz = null;
        if (!empty($params['unidade_id'])) {
            $rowU = $conn->table('unidades')->where('id', $params['unidade_id'])->first(['id', 'sigla', 'nome']);
            if ($rowU) {
                $unidadeRaiz = [
                    'id' => (string) $rowU->id,
                    'sigla' => (string) $rowU->sigla,
                    'nome' => (string) $rowU->nome,
                    'gestor' => $gestoresPorUnidade[(string) $rowU->id] ?? 'Gestor não designado',
                ];
            }
        }

        $vigenciaConsolidada = $this->resolverVigenciaConsolidada(
            $params['periodoInicio'] ?? null,
            $params['periodoFim'] ?? null,
            $minInicio,
            $maxFim
        );

        $filtrosAplicados = $this->descreverFiltros($params, $eixosMap);

        $qtdUnidades = count($unidadesMap);
        $escopoLabel = $unidadeRaiz
            ? "{$unidadeRaiz['sigla']} – {$unidadeRaiz['nome']}" . (!empty($params['incluir_unidades_subordinadas']) ? ' (inclui subordinadas)' : '')
            : 'Institucional Consolidado (' . $qtdUnidades . ' ' . ($qtdUnidades === 1 ? 'unidade' : 'unidades') . ')';

        $cicloLabel = $this->resolverCicloLabel($minInicio, $maxFim);
        $subtitulo = $unidadeRaiz
            ? "{$unidadeRaiz['sigla']} – {$unidadeRaiz['nome']} ({$cicloLabel})"
            : "Consolidado Institucional ({$cicloLabel})";

        $progressoMedioGeral = $qtdComProgresso > 0 ? round($somaProgresso / $qtdComProgresso, 1) : 0.0;

        return [
            'titulo' => 'Cartilha de Ações Setoriais',
            'subtitulo' => $subtitulo,
            'entidade' => $entidadeInfo,
            'local_emissao' => $entidadeInfo['local_emissao'],
            'gerado_em' => $hoje->format('d/m/Y H:i'),
            'ano_emissao' => $hoje->format('Y'),
            'periodo' => $vigenciaConsolidada,
            'ciclo' => $cicloLabel,
            'abrangencia_label' => $escopoLabel,
            'filtros_aplicados' => $filtrosAplicados,
            'opcoes_documento' => [
                'orientacao' => $orientacao,
            ],
            'apresentacao' => 'Esta Cartilha de Ações Setoriais consolida, em formato operacional e normativo, as metas estratégicas pactuadas (KRs) e o desdobramento prático das ações e subações sob responsabilidade setorial, detalhando o quê executar, como operacionalizar, quando entregar e com quem articular a execução no ciclo vigente.',
            'orientacao' => 'Os prazos, responsáveis, papéis, coexecutores e detalhamentos metodológicos refletem integralmente os registros oficiais mantidos no SIGMA na data de emissão.',
            'fonte' => 'Fonte: ' . ($entidadeInfo['sigla'] ?: $entidadeInfo['nome']) . ' / SIGMA (' . $hoje->format('Y') . ').',
            'unidade_raiz' => $unidadeRaiz,
            'capitulos' => self::estruturaCapitulos(),
            'totais' => [
                'unidades' => count($unidadesMap),
                'planos' => array_sum(array_map(static fn (array $u): int => count($u['planos']), $unidadesMap)),
                'eixos' => count($metasPorEixo),
                'metas' => count($metasAgregadas),
                'acoes' => $totalAcoes,
                'subacoes' => $totalSubacoes,
                'progresso_medio' => $progressoMedioGeral,
            ],
            'metas_por_eixo' => $metasPorEixo,
            'unidades' => array_values($unidadesMap),
            'governanca_unidades' => $governancaUnidades,
        ];
    }

    /**
     * @return array<int, array{codigo: string, rotulo: string, id: string, titulo: string, subsecoes: array<int, array{codigo: string, id: string, titulo: string}>}>
     */
    public static function estruturaCapitulos(): array
    {
        return [
            [
                'codigo' => '1',
                'rotulo' => 'CAPÍTULO 01',
                'id' => 'cap-1',
                'titulo' => 'Metas Pactuadas',
                'subsecoes' => [
                    ['codigo' => '1.1', 'id' => 'sec-1-1', 'titulo' => 'Panorama Consolidado das Metas Pactuadas'],
                    ['codigo' => '1.2', 'id' => 'sec-1-2', 'titulo' => 'Detalhamento das Metas (KRs) por Eixo Temático'],
                ],
            ],
            [
                'codigo' => '2',
                'rotulo' => 'CAPÍTULO 02',
                'id' => 'cap-2',
                'titulo' => 'Ações e Subações Sugeridas',
                'subsecoes' => [
                    ['codigo' => '2.1', 'id' => 'sec-2-1', 'titulo' => 'Matriz Operacional de Execução (O Quê, Como, Quando e Com Quem)'],
                    ['codigo' => '2.2', 'id' => 'sec-2-2', 'titulo' => 'Governança e Articulação entre Unidades'],
                ],
            ],
        ];
    }

    /**
     * @param list<string>|null $unidadesPermitidas
     * @return list<string>|null null = todas as unidades
     */
    private function resolverUnidadesFiltro(?string $unidadeId, bool $subordinadas, ?array $unidadesPermitidas): ?array
    {
        if ($unidadeId === null || $unidadeId === '') {
            return $unidadesPermitidas; // null se escopo total, ou lista restrita se usuário comum
        }

        $solicitadas = $subordinadas
            ? $this->unidadeRepository->idsNaHierarquiaDe([$unidadeId])
            : [$unidadeId];

        if ($unidadesPermitidas === null) {
            return $solicitadas;
        }

        return array_values(array_intersect($solicitadas, $unidadesPermitidas));
    }

    private function carregarEntidade(): array
    {
        $conn = DB::connection('tenant');
        $query = $conn->table('entidades as e')->whereNull('e.deleted_at');

        if (Schema::connection('tenant')->hasTable('cidades')) {
            $row = $query->leftJoin('cidades as c', 'c.id', '=', 'e.cidade_id')
                ->first(['e.nome', 'e.sigla', 'c.nome as cidade_nome', 'c.uf as cidade_uf']);
        } else {
            $row = $query->first(['e.nome', 'e.sigla']);
        }

        $nome = trim((string) ($row->nome ?? 'Procuradoria Geral do Estado do Maranhão'));
        $sigla = trim((string) ($row->sigla ?? 'PGE-MA'));
        $cidade = trim((string) ($row->cidade_nome ?? ''));
        $uf = trim((string) ($row->cidade_uf ?? ''));
        $local = $cidade !== ''
            ? ($uf !== '' ? "{$cidade} – {$uf}" : $cidade)
            : 'São Luís – MA';

        return [
            'nome' => $nome,
            'sigla' => $sigla,
            'local_emissao' => $local,
        ];
    }

    /**
     * @param list<string> $unidadeIds
     * @return array<string, string>
     */
    private function carregarGestoresPorUnidade(array $unidadeIds): array
    {
        if (
            $unidadeIds === []
            || !Schema::connection('tenant')->hasTable('unidades_integrantes')
            || !Schema::connection('tenant')->hasTable('unidades_integrantes_atribuicoes')
        ) {
            return [];
        }

        $rows = DB::connection('tenant')->table('unidades_integrantes as ui')
            ->join('unidades_integrantes_atribuicoes as uia', 'uia.unidade_integrante_id', '=', 'ui.id')
            ->join('usuarios as us', 'us.id', '=', 'ui.usuario_id')
            ->whereIn('ui.unidade_id', $unidadeIds)
            ->whereIn('uia.atribuicao', ['GESTOR', 'GESTOR_SUBSTITUTO', 'GESTOR_DELEGADO'])
            ->whereNull('ui.deleted_at')
            ->whereNull('uia.deleted_at')
            ->whereNull('us.deleted_at')
            ->orderByRaw("CASE uia.atribuicao WHEN 'GESTOR' THEN 1 WHEN 'GESTOR_SUBSTITUTO' THEN 2 ELSE 3 END")
            ->get(['ui.unidade_id', 'us.nome']);

        $mapa = [];
        foreach ($rows as $row) {
            $uid = (string) $row->unidade_id;
            if (!isset($mapa[$uid])) {
                $mapa[$uid] = trim((string) $row->nome);
            }
        }

        return $mapa;
    }

    /**
     * @param list<string> $entregaIds
     * @return array<string, list<array<string, mixed>>>
     */
    private function carregarObjetivosPorEntrega(array $entregaIds): array
    {
        if (
            $entregaIds === []
            || !Schema::connection('tenant')->hasTable('planos_entregas_entregas_objetivos')
            || !Schema::connection('tenant')->hasTable('planejamentos_objetivos')
        ) {
            return [];
        }

        $temEixos = Schema::connection('tenant')->hasTable('eixos_tematicos');
        $query = DB::connection('tenant')->table('planos_entregas_entregas_objetivos as peeo')
            ->join('planejamentos_objetivos as kr', 'kr.id', '=', 'peeo.planejamento_objetivo_id')
            ->leftJoin('planejamentos_objetivos as obj', 'obj.id', '=', 'kr.objetivo_pai_id')
            ->whereIn('peeo.entrega_id', $entregaIds)
            ->whereNull('peeo.deleted_at')
            ->whereNull('kr.deleted_at');

        $cols = [
            'peeo.entrega_id',
            'kr.id as kr_id',
            'kr.nome as kr_nome',
            'kr.sequencia as kr_sequencia',
            'kr.eixo_tematico_id as kr_eixo_id',
            'obj.nome as obj_nome',
            'obj.eixo_tematico_id as obj_eixo_id',
        ];

        if ($temEixos) {
            $query->leftJoin('eixos_tematicos as et', function ($join) {
                $join->on('et.id', '=', DB::raw('COALESCE(kr.eixo_tematico_id, obj.eixo_tematico_id)'));
            });
            $cols[] = 'et.id as eixo_id';
            $cols[] = 'et.nome as eixo_nome';
            $cols[] = 'et.cor as eixo_cor';
        }

        $mapa = [];
        foreach ($query->get($cols) as $row) {
            [$codigo, $nomeLimpo] = $this->extrairCodigoENomeKr((string) $row->kr_nome);
            $mapa[(string) $row->entrega_id][] = [
                'kr_id' => (string) $row->kr_id,
                'kr_codigo' => $codigo,
                'kr_nome_limpo' => $nomeLimpo,
                'kr_nome_completo' => trim((string) $row->kr_nome),
                'kr_sequencia' => (int) ($row->kr_sequencia ?? 9999),
                'objetivo_nome' => trim((string) ($row->obj_nome ?? '')),
                'eixo_id' => (string) ($row->eixo_id ?? $row->kr_eixo_id ?? $row->obj_eixo_id ?? 'sem-eixo'),
                'eixo_nome' => trim((string) ($row->eixo_nome ?? '')) ?: 'Metas Estratégicas Institucionais',
                'eixo_cor' => trim((string) ($row->eixo_cor ?? '')) ?: '#0F2B4C',
            ];
        }

        return $mapa;
    }

    private function formatarAcao(
        object $row,
        object $plano,
        string $gestorUnidade,
        array $objetivos,
        array $filhosPorPai
    ): array {
        $metaParsed = $this->parseDescricaoMeta((string) ($row->descricao_meta ?? ''));
        $etiquetas = $this->parseEtiquetas($row->etiquetas ?? null);

        $acaoTexto = trim((string) ($row->descricao ?? ''));
        $comoTexto = trim((string) ($row->descricao_entrega ?? ''));
        if ($acaoTexto === '' && $comoTexto !== '') {
            $acaoTexto = $comoTexto;
            $comoTexto = '';
        }

        $quando = $metaParsed['prazo']
            ?: ($etiquetas['prazo'] ?? '')
            ?: ($this->formatarData($row->data_inicio) . ' a ' . $this->formatarData($row->data_fim));

        $papel = $metaParsed['papel'] ?: '';
        $coexecutoresLista = $metaParsed['coexecutores'];
        $coexecutoresTexto = $coexecutoresLista !== [] ? implode(', ', $coexecutoresLista) : '';
        $responsavel = trim((string) ($row->responsavel_nome ?? ''));
        $unidadeDemanda = trim((string) ($row->unidade_demanda_sigla ?? ''));

        $comQuemPartes = [];
        $baseUnidade = (string) $plano->unidade_sigla;
        if ($papel !== '') {
            $comQuemPartes[] = "{$baseUnidade} ({$papel})";
        } else {
            $comQuemPartes[] = $baseUnidade;
        }
        if ($coexecutoresTexto !== '') {
            $comQuemPartes[] = "Coexec.: {$coexecutoresTexto}";
        }
        if ($responsavel !== '') {
            $comQuemPartes[] = "Resp.: {$responsavel}";
        } elseif ($gestorUnidade !== '' && $gestorUnidade !== 'Gestor não designado') {
            $comQuemPartes[] = "Gestor: {$gestorUnidade}";
        }
        if ($unidadeDemanda !== '' && mb_strtoupper($unidadeDemanda, 'UTF-8') !== mb_strtoupper($baseUnidade, 'UTF-8')) {
            $comQuemPartes[] = "Demanda: {$unidadeDemanda}";
        }

        $subacoes = [];
        foreach ($filhosPorPai[(string) $row->id] ?? [] as $filho) {
            $subacoes[] = $this->formatarAcao($filho, $plano, $gestorUnidade, $objetivos, $filhosPorPai);
        }

        $primeiroObj = $objetivos[0] ?? null;

        return [
            'id' => (string) $row->id,
            'kr_codigo' => $primeiroObj['kr_codigo'] ?? '—',
            'kr_nome' => $primeiroObj['kr_nome_limpo'] ?? '',
            'eixo_nome' => $primeiroObj['eixo_nome'] ?? '',
            'acao' => $acaoTexto,
            'como' => $comoTexto,
            'quando' => $quando,
            'data_inicio' => $this->formatarData($row->data_inicio),
            'data_fim' => $this->formatarData($row->data_fim),
            'papel' => $papel,
            'coexecutores' => $coexecutoresTexto,
            'coexecutores_lista' => $coexecutoresLista,
            'responsavel' => $responsavel !== '' ? $responsavel : $gestorUnidade,
            'com_quem' => implode(' · ', $comQuemPartes),
            'processo_sei' => $metaParsed['sei'],
            'pilar' => $etiquetas['pilar'] ?? '',
            'status_execucao' => $etiquetas['status'] ?? '',
            'progresso_realizado' => isset($row->progresso_realizado) ? round((float) $row->progresso_realizado, 1) : 0.0,
            'subacoes' => $subacoes,
        ];
    }

    /**
     * Faz o parsing de `descricao_meta` no padrão:
     * "Prazo: Contínuo até 2030 | Papel: Coexecutor | Coexecutores: PGAAJ,SGA | Processo SEI: 2026..."
     *
     * @return array{prazo: string, papel: string, coexecutores: list<string>, sei: string}
     */
    public function parseDescricaoMeta(string $texto): array
    {
        $resultado = [
            'prazo' => '',
            'papel' => '',
            'coexecutores' => [],
            'sei' => '',
        ];

        $texto = trim($texto);
        if ($texto === '') {
            return $resultado;
        }

        $partes = array_map('trim', explode('|', $texto));
        foreach ($partes as $parte) {
            if (preg_match('/^Prazo\s*:\s*(.+)$/iu', $parte, $m)) {
                $resultado['prazo'] = trim($m[1]);
            } elseif (preg_match('/^Papel\s*:\s*(.+)$/iu', $parte, $m)) {
                $resultado['papel'] = trim($m[1]);
            } elseif (preg_match('/^Coexecutor(?:es)?\s*:\s*(.+)$/iu', $parte, $m)) {
                $itens = preg_split('/[,;\/]+/', trim($m[1])) ?: [];
                $resultado['coexecutores'] = array_values(array_filter(array_map('trim', $itens), static fn (string $v): bool => $v !== '' && $v !== '-'));
            } elseif (preg_match('/^(?:Processo\s*)?SEI\s*:\s*(.+)$/iu', $parte, $m)) {
                $resultado['sei'] = trim($m[1]);
            }
        }

        return $resultado;
    }

    /**
     * @return array<string, string>
     */
    private function parseEtiquetas(mixed $raw): array
    {
        if (empty($raw)) {
            return [];
        }

        $arr = is_string($raw) ? json_decode($raw, true) : $raw;
        if (!is_array($arr)) {
            return [];
        }

        $mapa = [];
        foreach ($arr as $item) {
            if (is_array($item) && !empty($item['key']) && isset($item['value'])) {
                $mapa[mb_strtolower((string) $item['key'], 'UTF-8')] = trim((string) $item['value']);
            }
        }

        return $mapa;
    }

    /**
     * Extrai código e descrição limpa de KRs como "[E9.O2.KR1] KR1: Garantir...".
     *
     * @return array{0: string, 1: string}
     */
    private function extrairCodigoENomeKr(string $nome): array
    {
        $nome = trim($nome);
        if (preg_match('/^\[([^\]]+)\]\s*(?:KR\d+\s*:\s*)?(.+)$/iu', $nome, $m)) {
            return [trim($m[1]), trim($m[2])];
        }
        if (preg_match('/^(KR\d+)\s*[:\-–]\s*(.+)$/iu', $nome, $m)) {
            return [trim($m[1]), trim($m[2])];
        }

        return ['KR', $nome];
    }

    private function acaoCombinaBusca(array $acao, string $buscaLower): bool
    {
        $campos = [
            $acao['kr_codigo'],
            $acao['kr_nome'],
            $acao['eixo_nome'],
            $acao['acao'],
            $acao['como'],
            $acao['quando'],
            $acao['com_quem'],
            $acao['processo_sei'],
            $acao['pilar'],
        ];
        foreach ($campos as $c) {
            if ($c !== '' && str_contains(mb_strtolower((string) $c, 'UTF-8'), $buscaLower)) {
                return true;
            }
        }
        foreach ($acao['subacoes'] as $sub) {
            if ($this->acaoCombinaBusca($sub, $buscaLower)) {
                return true;
            }
        }

        return false;
    }

    private function resolverVigenciaConsolidada(?string $pIni, ?string $pFim, mixed $minInicio, mixed $maxFim): string
    {
        if ($pIni || $pFim) {
            $i = $pIni ? $this->formatarData($pIni) : null;
            $f = $pFim ? $this->formatarData($pFim) : null;
            if ($i && $f) {
                return "{$i} a {$f}";
            }
            return $i ? "A partir de {$i}" : "Até {$f}";
        }

        if ($minInicio && $maxFim) {
            return $this->formatarData($minInicio) . ' a ' . $this->formatarData($maxFim);
        }

        return 'Ciclo 2027–2030';
    }

    private function resolverCicloLabel(mixed $minInicio, mixed $maxFim): string
    {
        if ($minInicio && $maxFim) {
            try {
                $anoIni = Carbon::parse($minInicio)->format('Y');
                $anoFim = Carbon::parse($maxFim)->format('Y');
                return $anoIni === $anoFim ? "Exercício {$anoIni}" : "Ciclo {$anoIni}–{$anoFim}";
            } catch (\Throwable) {
                return 'Ciclo 2027–2030';
            }
        }

        return 'Ciclo 2027–2030';
    }

    /**
     * @return list<string>
     */
    private function descreverFiltros(array $params, array $eixosMap): array
    {
        $filtros = [];
        if (!empty($params['incluir_unidades_subordinadas'])) {
            $filtros[] = 'Inclui unidades subordinadas';
        }
        if (!empty($params['somente_vigentes'])) {
            $filtros[] = 'Somente planos vigentes na data atual';
        }
        if (!empty($params['eixo_tematico_id'])) {
            $eixoNome = $eixosMap[$params['eixo_tematico_id']]['nome'] ?? null;
            if ($eixoNome === null && Schema::connection('tenant')->hasTable('eixos_tematicos')) {
                $eixoNome = (string) (DB::connection('tenant')->table('eixos_tematicos')->where('id', $params['eixo_tematico_id'])->value('nome') ?? '');
            }
            $filtros[] = 'Eixo: ' . ($eixoNome ?: $params['eixo_tematico_id']);
        }
        if (!empty($params['busca'])) {
            $filtros[] = 'Busca: "' . $params['busca'] . '"';
        }
        if (!empty($params['periodoInicio']) || !empty($params['periodoFim'])) {
            $filtros[] = 'Período filtrado: ' . $this->resolverVigenciaConsolidada($params['periodoInicio'] ?? null, $params['periodoFim'] ?? null, null, null);
        }
        $filtros[] = 'Orientação: ' . (($params['orientacao'] ?? 'paisagem') === 'retrato' ? 'Retrato (A4)' : 'Paisagem (A4)');

        return $filtros;
    }

    private function formatarData(mixed $valor): string
    {
        if (empty($valor)) {
            return '—';
        }
        try {
            return Carbon::parse($valor)->format('d/m/Y');
        } catch (\Throwable) {
            return (string) $valor;
        }
    }
}
