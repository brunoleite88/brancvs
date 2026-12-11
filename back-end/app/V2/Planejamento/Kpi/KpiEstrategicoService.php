<?php

declare(strict_types=1);

namespace App\V2\Planejamento\Kpi;

use App\Enums\StatusEnum;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidateException;
use App\Models\PlanejamentoObjetivo;
use App\Models\PlanejamentoObjetivoMedicao;
use App\Models\Usuario;
use App\V2\PlanoEntrega\Execucao\ProgressoEntregaHelper;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class KpiEstrategicoService
{
    public function __construct(
        private readonly KpiEstrategicoAuthorization $authorization,
    ) {}

    public function obterPainelKpis(Usuario $usuario, array $filtros = []): array
    {
        $ano = (int) ($filtros['ano'] ?? now()->year);
        if ($ano < 2026 || $ano > 2030) {
            $ano = max(2026, min(2030, now()->year));
        }

        $eixoFiltroId = trim((string) ($filtros['eixo_id'] ?? ''));
        $unidadeFiltroId = trim((string) ($filtros['unidade_id'] ?? ''));
        $farolFiltro = mb_strtoupper(trim((string) ($filtros['farol'] ?? '')));
        $busca = trim((string) ($filtros['busca'] ?? ''));
        $statusPlanos = mb_strtoupper(trim((string) ($filtros['status_planos'] ?? 'VALIDOS')));

        $statusPermitidos = $statusPlanos === 'ATIVO'
            ? [StatusEnum::ATIVO->value]
            : [StatusEnum::ATIVO->value, StatusEnum::CONCLUIDO->value, StatusEnum::AVALIADO->value, StatusEnum::HOMOLOGANDO->value];

        $podeEditarFicha = $this->authorization->podeEditarFicha($usuario);
        $podeEditarPesos = $this->authorization->podeEditarPesos($usuario);

        $eixosRows = Schema::hasTable('eixos_tematicos')
            ? DB::table('eixos_tematicos')
                ->whereNull('deleted_at')
                ->orderBy('nome')
                ->get(['id', 'nome', 'cor'])
            : collect();

        $eixosPorId = [];
        foreach ($eixosRows as $ex) {
            $eixosPorId[(string) $ex->id] = [
                'id' => (string) $ex->id,
                'nome' => (string) $ex->nome,
                'cor' => (string) ($ex->cor ?: '#1e293b'),
            ];
        }

        $objetivosRows = Schema::hasTable('planejamentos_objetivos')
            ? DB::table('planejamentos_objetivos')
                ->whereNull('deleted_at')
                ->orderBy('sequencia')
                ->orderBy('nome')
                ->get()
            : collect();

        $paisPorId = [];
        $krsRows = [];
        foreach ($objetivosRows as $obj) {
            if (empty($obj->objetivo_pai_id)) {
                $paisPorId[(string) $obj->id] = $obj;
            } else {
                $krsRows[] = $obj;
            }
        }

        // Caso não existam KRs filhos explícitos, usar objetivos com integra_okr=1
        if (empty($krsRows)) {
            foreach ($objetivosRows as $obj) {
                if (!empty($obj->integra_okr)) {
                    $krsRows[] = $obj;
                }
            }
        }

        $krIds = array_map(fn ($k) => (string) $k->id, $krsRows);

        // Carregar todas as entregas vinculadas aos KRs (com peso)
        $entregasPorKr = [];
        $unidadesFiltroMapa = [];
        $hoje = now()->startOfDay();
        $temPeso = Schema::hasTable('planos_entregas_entregas_objetivos')
            && Schema::hasColumn('planos_entregas_entregas_objetivos', 'peso');

        if (!empty($krIds) && Schema::hasTable('planos_entregas_entregas_objetivos')) {
            $selects = [
                'peo.id as vinculo_id',
                'peo.planejamento_objetivo_id as kr_id',
                'pee.id as entrega_id',
                'pee.progresso_realizado',
                'pee.data_fim',
                'pe.unidade_id',
                'u.sigla as unidade_sigla',
                'u.nome as unidade_nome',
            ];
            if ($temPeso) {
                $selects[] = 'peo.peso';
            }

            $vinculos = DB::table('planos_entregas_entregas_objetivos as peo')
                ->join('planos_entregas_entregas as pee', 'pee.id', '=', 'peo.entrega_id')
                ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
                ->leftJoin('unidades as u', 'u.id', '=', 'pe.unidade_id')
                ->whereNull('peo.deleted_at')
                ->whereNull('pee.deleted_at')
                ->whereNull('pe.deleted_at')
                ->whereNull('pe.data_arquivamento')
                ->whereIn('pe.status', $statusPermitidos)
                ->whereIn('peo.planejamento_objetivo_id', $krIds)
                ->get($selects);

            foreach ($vinculos as $v) {
                $uid = (string) ($v->unidade_id ?? '');
                if ($uid !== '' && !isset($unidadesFiltroMapa[$uid])) {
                    $unidadesFiltroMapa[$uid] = [
                        'id' => $uid,
                        'sigla' => (string) ($v->unidade_sigla ?? ''),
                        'nome' => (string) ($v->unidade_nome ?? ''),
                    ];
                }

                if ($unidadeFiltroId !== '' && $uid !== $unidadeFiltroId) {
                    continue;
                }

                $prog = round((float) ($v->progresso_realizado ?? 0), 1);
                $dtFim = $v->data_fim ? $this->parseData($v->data_fim) : null;
                $atrasada = $dtFim !== null && $prog < 100.0 && $dtFim->copy()->startOfDay()->lt($hoje);

                $entregasPorKr[(string) $v->kr_id][] = [
                    'entrega_id' => (string) $v->entrega_id,
                    'progresso' => $prog,
                    'peso' => $temPeso ? max(0.01, (float) ($v->peso ?? 1.0)) : 1.0,
                    'concluida' => $prog >= 100.0,
                    'atrasada' => $atrasada,
                    'unidade_id' => $uid,
                    'unidade_sigla' => (string) ($v->unidade_sigla ?? ''),
                ];
            }
        }

        // Contagem de medições por KR
        $contagemMedicoes = [];
        if (!empty($krIds) && Schema::hasTable('planejamentos_objetivos_medicoes')) {
            $rows = DB::table('planejamentos_objetivos_medicoes')
                ->whereNull('deleted_at')
                ->whereIn('planejamento_objetivo_id', $krIds)
                ->selectRaw('planejamento_objetivo_id, COUNT(*) as total')
                ->groupBy('planejamento_objetivo_id')
                ->get();

            foreach ($rows as $r) {
                $contagemMedicoes[(string) $r->planejamento_objetivo_id] = (int) $r->total;
            }
        }

        $eixosAgrupados = [];
        $totalKrs = 0;
        $krsComFicha = 0;
        $krsMedidos = 0;
        $somaAtingimentoKpi = 0.0;
        $somaProgressoAcoes = 0.0;
        $noAlvo = 0;
        $atencao = 0;
        $critico = 0;
        $semMedicao = 0;
        $buscaLower = mb_strtolower($busca);

        foreach ($krsRows as $kr) {
            $krId = (string) $kr->id;
            $pai = !empty($kr->objetivo_pai_id) ? ($paisPorId[(string) $kr->objetivo_pai_id] ?? null) : null;
            $eixoId = (string) ($kr->eixo_tematico_id ?: ($pai->eixo_tematico_id ?? 'sem-eixo'));

            if ($eixoFiltroId !== '' && $eixoId !== $eixoFiltroId) {
                continue;
            }

            $listaEntregas = $entregasPorKr[$krId] ?? [];
            if ($unidadeFiltroId !== '' && empty($listaEntregas)) {
                continue;
            }

            $metasAnuais = $this->decodificarMetasAnuais($kr->metas_anuais ?? null);
            $baseline = $kr->baseline !== null ? round((float) $kr->baseline, 2) : null;
            $metaFinal = $kr->meta_final !== null ? round((float) $kr->meta_final, 2) : null;
            $metaAno = KpiCalculoHelper::resolverMetaDoAno($metasAnuais, $ano, $metaFinal);
            $valorApurado = $kr->valor_apurado !== null ? round((float) $kr->valor_apurado, 2) : null;
            $polaridade = (string) ($kr->polaridade ?: 'MAIOR_MELHOR');
            $unidadeMedida = $kr->unidade_medida !== null ? (string) $kr->unidade_medida : null;

            $atingimentoKpi = KpiCalculoHelper::calcularAtingimentoKpi($baseline, $metaAno, $valorApurado, $polaridade);
            $progressoPonderado = KpiCalculoHelper::calcularRollupPonderado($listaEntregas);
            $acoesConcluidas = count(array_filter($listaEntregas, fn ($e) => $e['concluida']));
            $acoesAtrasadas = count(array_filter($listaEntregas, fn ($e) => $e['atrasada']));
            $somaPesos = round(array_sum(array_map(fn ($e) => (float) $e['peso'], $listaEntregas)), 2);
            $unidadesSiglas = array_values(array_unique(array_filter(array_map(fn ($e) => $e['unidade_sigla'], $listaEntregas))));
            sort($unidadesSiglas);

            $farol = KpiCalculoHelper::classificarFarol($atingimentoKpi, $progressoPonderado, $acoesAtrasadas);

            if ($farolFiltro !== '' && $farolFiltro !== 'TODOS' && $farol !== $farolFiltro) {
                continue;
            }

            $codigo = KpiCalculoHelper::extrairCodigoKr((string) $kr->nome);
            $tituloLimpo = KpiCalculoHelper::limparTituloKr((string) $kr->nome);
            $objetivoNome = $pai ? (string) $pai->nome : '';
            $eixoInfo = $eixosPorId[$eixoId] ?? ['id' => $eixoId, 'nome' => 'Sem Eixo Temático', 'cor' => '#475569'];

            if ($buscaLower !== '') {
                $palheiro = mb_strtolower(implode(' ', [
                    $codigo,
                    $tituloLimpo,
                    $objetivoNome,
                    $eixoInfo['nome'],
                    implode(' ', $unidadesSiglas),
                    (string) ($kr->fonte_verificacao ?? ''),
                ]));
                if (!str_contains($palheiro, $buscaLower)) {
                    continue;
                }
            }

            $totalKrs++;
            if ($metaFinal !== null || $metaAno !== null) {
                $krsComFicha++;
            }
            if ($atingimentoKpi !== null) {
                $krsMedidos++;
                $somaAtingimentoKpi += $atingimentoKpi;
            }
            $somaProgressoAcoes += $progressoPonderado;

            match ($farol) {
                'NO_ALVO' => $noAlvo++,
                'ATENCAO' => $atencao++,
                'CRITICO' => $critico++,
                default => $semMedicao++,
            };

            if (!isset($eixosAgrupados[$eixoId])) {
                $eixosAgrupados[$eixoId] = [
                    'id' => $eixoInfo['id'],
                    'nome' => $eixoInfo['nome'],
                    'cor' => $eixoInfo['cor'],
                    'total_krs' => 0,
                    'krs_medidos' => 0,
                    'soma_atingimento_kpi' => 0.0,
                    'soma_progresso_acoes' => 0.0,
                    'krs' => [],
                ];
            }

            $eixosAgrupados[$eixoId]['total_krs']++;
            if ($atingimentoKpi !== null) {
                $eixosAgrupados[$eixoId]['krs_medidos']++;
                $eixosAgrupados[$eixoId]['soma_atingimento_kpi'] += $atingimentoKpi;
            }
            $eixosAgrupados[$eixoId]['soma_progresso_acoes'] += $progressoPonderado;

            $eixosAgrupados[$eixoId]['krs'][] = [
                'id' => $krId,
                'codigo' => $codigo,
                'nome' => (string) $kr->nome,
                'titulo' => $tituloLimpo,
                'objetivo_pai_nome' => $objetivoNome,
                'eixo_id' => $eixoInfo['id'],
                'eixo_nome' => $eixoInfo['nome'],
                'unidade_medida' => $unidadeMedida,
                'polaridade' => $polaridade,
                'periodicidade' => (string) ($kr->periodicidade ?: 'TRIMESTRAL'),
                'baseline' => $baseline,
                'meta_ano' => $metaAno,
                'meta_final' => $metaFinal,
                'ano_meta_final' => $kr->ano_meta_final !== null ? (int) $kr->ano_meta_final : 2030,
                'metas_anuais' => $metasAnuais,
                'valor_apurado' => $valorApurado,
                'data_ultima_apuracao' => $kr->data_ultima_apuracao ? substr((string) $kr->data_ultima_apuracao, 0, 10) : null,
                'formula_calculo' => $kr->formula_calculo ? (string) $kr->formula_calculo : null,
                'fonte_verificacao' => $kr->fonte_verificacao ? (string) $kr->fonte_verificacao : null,
                'atingimento_kpi' => $atingimentoKpi,
                'progresso_ponderado_acoes' => $progressoPonderado,
                'total_acoes' => count($listaEntregas),
                'acoes_concluidas' => $acoesConcluidas,
                'acoes_atrasadas' => $acoesAtrasadas,
                'soma_pesos' => $somaPesos,
                'total_medicoes' => $contagemMedicoes[$krId] ?? 0,
                'unidades_envolvidas' => $unidadesSiglas,
                'farol' => $farol,
                'pode_editar_ficha' => $podeEditarFicha,
                'pode_registrar_medicao' => $this->authorization->podeRegistrarMedicao($usuario, $krId),
            ];
        }

        $eixosLista = [];
        foreach ($eixosAgrupados as $ex) {
            usort($ex['krs'], fn (array $a, array $b) => strcmp($a['codigo'], $b['codigo']));
            $eixosLista[] = [
                'id' => $ex['id'],
                'nome' => $ex['nome'],
                'cor' => $ex['cor'],
                'total_krs' => $ex['total_krs'],
                'krs_medidos' => $ex['krs_medidos'],
                'atingimento_medio_kpi' => $ex['krs_medidos'] > 0
                    ? round($ex['soma_atingimento_kpi'] / $ex['krs_medidos'], 1)
                    : null,
                'progresso_ponderado_acoes' => $ex['total_krs'] > 0
                    ? round($ex['soma_progresso_acoes'] / $ex['total_krs'], 1)
                    : 0.0,
                'krs' => $ex['krs'],
            ];
        }
        usort($eixosLista, fn (array $a, array $b) => strcmp($a['nome'], $b['nome']));

        $unidadesFiltro = array_values($unidadesFiltroMapa);
        usort($unidadesFiltro, fn (array $a, array $b) => strcmp($a['sigla'], $b['sigla']));

        return [
            'ano_referencia' => $ano,
            'anos_disponiveis' => KpiCalculoHelper::ANOS_CICLO,
            'resumo' => [
                'total_krs' => $totalKrs,
                'krs_com_ficha' => $krsComFicha,
                'krs_medidos' => $krsMedidos,
                'atingimento_medio_kpi' => $krsMedidos > 0 ? round($somaAtingimentoKpi / $krsMedidos, 1) : null,
                'progresso_ponderado_acoes' => $totalKrs > 0 ? round($somaProgressoAcoes / $totalKrs, 1) : 0.0,
                'no_alvo' => $noAlvo,
                'atencao' => $atencao,
                'critico' => $critico,
                'sem_medicao' => $semMedicao,
            ],
            'eixos' => $eixosLista,
            'filtros_disponiveis' => [
                'eixos' => array_values($eixosPorId),
                'unidades' => $unidadesFiltro,
            ],
            'permissoes' => [
                'pode_editar_ficha' => $podeEditarFicha,
                'pode_editar_pesos' => $podeEditarPesos,
            ],
        ];
    }

    public function obterDetalheKr(Usuario $usuario, string $objetivoId, array $filtros = []): array
    {
        $ano = (int) ($filtros['ano'] ?? now()->year);
        if ($ano < 2026 || $ano > 2030) {
            $ano = max(2026, min(2030, now()->year));
        }

        $kr = DB::table('planejamentos_objetivos')
            ->where('id', $objetivoId)
            ->whereNull('deleted_at')
            ->first();

        if (!$kr) {
            throw new NotFoundException('KR / Objetivo estratégico não encontrado.');
        }

        $pai = !empty($kr->objetivo_pai_id)
            ? DB::table('planejamentos_objetivos')->where('id', $kr->objetivo_pai_id)->first(['id', 'nome', 'eixo_tematico_id'])
            : null;
        $eixoId = $kr->eixo_tematico_id ?: ($pai->eixo_tematico_id ?? null);
        $eixo = $eixoId
            ? DB::table('eixos_tematicos')->where('id', $eixoId)->first(['id', 'nome'])
            : null;

        $metasAnuais = $this->decodificarMetasAnuais($kr->metas_anuais ?? null);
        $baseline = $kr->baseline !== null ? round((float) $kr->baseline, 2) : null;
        $metaFinal = $kr->meta_final !== null ? round((float) $kr->meta_final, 2) : null;
        $metaAno = KpiCalculoHelper::resolverMetaDoAno($metasAnuais, $ano, $metaFinal);
        $valorApurado = $kr->valor_apurado !== null ? round((float) $kr->valor_apurado, 2) : null;
        $polaridade = (string) ($kr->polaridade ?: 'MAIOR_MELHOR');

        // Medições históricas do KPI
        $medicoes = [];
        if (Schema::hasTable('planejamentos_objetivos_medicoes')) {
            $medRows = DB::table('planejamentos_objetivos_medicoes as m')
                ->leftJoin('usuarios as u', 'u.id', '=', 'm.usuario_id')
                ->where('m.planejamento_objetivo_id', $objetivoId)
                ->whereNull('m.deleted_at')
                ->orderByDesc('m.data_referencia')
                ->orderByDesc('m.created_at')
                ->get([
                    'm.id',
                    'm.data_referencia',
                    'm.valor_apurado',
                    'm.observacao',
                    'm.processo_sei',
                    'm.link_evidencia',
                    'm.created_at',
                    DB::raw('COALESCE(u.apelido, u.nome) as usuario_nome'),
                ]);

            foreach ($medRows as $m) {
                $medicoes[] = [
                    'id' => (string) $m->id,
                    'data_referencia' => substr((string) $m->data_referencia, 0, 10),
                    'valor_apurado' => round((float) $m->valor_apurado, 2),
                    'observacao' => $m->observacao ? (string) $m->observacao : null,
                    'processo_sei' => $m->processo_sei ? (string) $m->processo_sei : null,
                    'link_evidencia' => $m->link_evidencia ? (string) $m->link_evidencia : null,
                    'usuario_nome' => $m->usuario_nome ?: null,
                    'created_at' => $m->created_at ? (string) $m->created_at : null,
                ];
            }
        }

        // Entregas vinculadas (drill-down até unidade, responsável, peso, check-in e evidência SEI)
        $entregas = [];
        $hoje = now()->startOfDay();
        $temPeso = Schema::hasColumn('planos_entregas_entregas_objetivos', 'peso');
        $temResponsavel = Schema::hasColumn('planos_entregas_entregas', 'responsavel_id');
        $temCacheEvidencia = Schema::hasColumn('planos_entregas_entregas', 'ultima_evidencia_sei');

        $selects = [
            'peo.id as vinculo_id',
            'pee.id as entrega_id',
            'pee.plano_entrega_id',
            'pee.descricao',
            'pee.progresso_realizado',
            'pee.data_fim',
            'pe.numero as plano_numero',
            'pe.status as plano_status',
            'pe.unidade_id',
            'u.sigla as unidade_sigla',
            'u.nome as unidade_nome',
        ];
        if ($temPeso) {
            $selects[] = 'peo.peso';
        }
        if ($temResponsavel) {
            $selects[] = DB::raw('COALESCE(resp.apelido, resp.nome) as responsavel_nome');
        }
        if ($temCacheEvidencia) {
            $selects[] = 'pee.ultimo_progresso_at';
            $selects[] = 'pee.ultimo_registro_execucao';
            $selects[] = 'pee.ultima_evidencia_sei';
            $selects[] = 'pee.ultimo_link_evidencia';
        }

        $qEntregas = DB::table('planos_entregas_entregas_objetivos as peo')
            ->join('planos_entregas_entregas as pee', 'pee.id', '=', 'peo.entrega_id')
            ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
            ->leftJoin('unidades as u', 'u.id', '=', 'pe.unidade_id')
            ->where('peo.planejamento_objetivo_id', $objetivoId)
            ->whereNull('peo.deleted_at')
            ->whereNull('pee.deleted_at')
            ->whereNull('pe.deleted_at')
            ->whereNull('pe.data_arquivamento')
            ->whereIn('pe.status', [
                StatusEnum::ATIVO->value,
                StatusEnum::CONCLUIDO->value,
                StatusEnum::AVALIADO->value,
                StatusEnum::HOMOLOGANDO->value,
            ]);

        if ($temResponsavel) {
            $qEntregas->leftJoin('usuarios as resp', 'resp.id', '=', 'pee.responsavel_id');
        }

        $rows = $qEntregas->orderBy('u.sigla')->orderBy('pee.descricao')->get($selects);

        $rollupInput = [];
        $acoesAtrasadas = 0;

        foreach ($rows as $r) {
            $prog = round((float) ($r->progresso_realizado ?? 0), 1);
            $peso = $temPeso ? round(max(0.01, (float) ($r->peso ?? 1.0)), 2) : 1.0;
            $dtFim = $r->data_fim ? $this->parseData($r->data_fim) : null;
            $atrasada = $dtFim !== null && $prog < 100.0 && $dtFim->copy()->startOfDay()->lt($hoje);
            if ($atrasada) {
                $acoesAtrasadas++;
            }

            $rollupInput[] = ['progresso' => $prog, 'peso' => $peso];

            $entregas[] = [
                'vinculo_id' => (string) $r->vinculo_id,
                'entrega_id' => (string) $r->entrega_id,
                'plano_entrega_id' => (string) $r->plano_entrega_id,
                'plano_numero' => $r->plano_numero,
                'plano_status' => (string) $r->plano_status,
                'unidade_id' => (string) $r->unidade_id,
                'unidade_sigla' => (string) ($r->unidade_sigla ?? ''),
                'unidade_nome' => (string) ($r->unidade_nome ?? ''),
                'responsavel_nome' => $temResponsavel ? ($r->responsavel_nome ?: null) : null,
                'descricao' => (string) $r->descricao,
                'progresso_realizado' => $prog,
                'peso' => $peso,
                'data_fim' => $dtFim?->format('Y-m-d'),
                'atrasada' => $atrasada,
                'ultimo_progresso_at' => $temCacheEvidencia && !empty($r->ultimo_progresso_at)
                    ? substr((string) $r->ultimo_progresso_at, 0, 10)
                    : null,
                'ultimo_registro_execucao' => $temCacheEvidencia ? ($r->ultimo_registro_execucao ?: null) : null,
                'ultima_evidencia_sei' => $temCacheEvidencia ? ($r->ultima_evidencia_sei ?: null) : null,
                'ultimo_link_evidencia' => $temCacheEvidencia ? ($r->ultimo_link_evidencia ?: null) : null,
            ];
        }

        $atingimentoKpi = KpiCalculoHelper::calcularAtingimentoKpi($baseline, $metaAno, $valorApurado, $polaridade);
        $progressoPonderado = KpiCalculoHelper::calcularRollupPonderado($rollupInput);
        $farol = KpiCalculoHelper::classificarFarol($atingimentoKpi, $progressoPonderado, $acoesAtrasadas);

        return [
            'ano_referencia' => $ano,
            'kr' => [
                'id' => (string) $kr->id,
                'codigo' => KpiCalculoHelper::extrairCodigoKr((string) $kr->nome),
                'nome' => (string) $kr->nome,
                'titulo' => KpiCalculoHelper::limparTituloKr((string) $kr->nome),
                'objetivo_pai_nome' => $pai ? (string) $pai->nome : '',
                'eixo_nome' => $eixo ? (string) $eixo->nome : 'Sem Eixo Temático',
                'unidade_medida' => $kr->unidade_medida !== null ? (string) $kr->unidade_medida : null,
                'polaridade' => $polaridade,
                'periodicidade' => (string) ($kr->periodicidade ?: 'TRIMESTRAL'),
                'baseline' => $baseline,
                'meta_ano' => $metaAno,
                'meta_final' => $metaFinal,
                'ano_meta_final' => $kr->ano_meta_final !== null ? (int) $kr->ano_meta_final : 2030,
                'metas_anuais' => $metasAnuais,
                'valor_apurado' => $valorApurado,
                'data_ultima_apuracao' => $kr->data_ultima_apuracao ? substr((string) $kr->data_ultima_apuracao, 0, 10) : null,
                'formula_calculo' => $kr->formula_calculo ? (string) $kr->formula_calculo : null,
                'fonte_verificacao' => $kr->fonte_verificacao ? (string) $kr->fonte_verificacao : null,
                'atingimento_kpi' => $atingimentoKpi,
                'progresso_ponderado_acoes' => $progressoPonderado,
                'farol' => $farol,
                'soma_pesos' => round(array_sum(array_column($entregas, 'peso')), 2),
            ],
            'medicoes' => $medicoes,
            'entregas' => $entregas,
            'permissoes' => [
                'pode_editar_ficha' => $this->authorization->podeEditarFicha($usuario),
                'pode_editar_pesos' => $this->authorization->podeEditarPesos($usuario),
                'pode_registrar_medicao' => $this->authorization->podeRegistrarMedicao($usuario, $objetivoId),
            ],
        ];
    }

    public function atualizarFichaKpi(Usuario $usuario, string $objetivoId, array $dados): array
    {
        if (!$this->authorization->podeEditarFicha($usuario)) {
            throw new ForbiddenException(KpiEstrategicoAuthorization::MSG_EDICAO_FICHA_NEGADA);
        }

        $existe = DB::table('planejamentos_objetivos')
            ->where('id', $objetivoId)
            ->whereNull('deleted_at')
            ->exists();

        if (!$existe) {
            throw new NotFoundException('KR / Objetivo estratégico não encontrado.');
        }

        $metasAnuaisLimpo = [];
        if (isset($dados['metas_anuais']) && is_array($dados['metas_anuais'])) {
            foreach ($dados['metas_anuais'] as $anoKey => $valor) {
                $anoInt = (int) $anoKey;
                if ($anoInt >= 2025 && $anoInt <= 2035 && $valor !== null && $valor !== '') {
                    $metasAnuaisLimpo[(string) $anoInt] = round((float) $valor, 2);
                }
            }
        }

        DB::table('planejamentos_objetivos')
            ->where('id', $objetivoId)
            ->update([
                'unidade_medida' => isset($dados['unidade_medida']) ? trim((string) $dados['unidade_medida']) : null,
                'polaridade' => in_array($dados['polaridade'] ?? '', KpiCalculoHelper::POLARIDADES, true)
                    ? $dados['polaridade']
                    : 'MAIOR_MELHOR',
                'periodicidade' => in_array($dados['periodicidade'] ?? '', KpiCalculoHelper::PERIODICIDADES, true)
                    ? $dados['periodicidade']
                    : 'TRIMESTRAL',
                'baseline' => array_key_exists('baseline', $dados) && $dados['baseline'] !== null && $dados['baseline'] !== ''
                    ? round((float) $dados['baseline'], 2)
                    : null,
                'meta_final' => array_key_exists('meta_final', $dados) && $dados['meta_final'] !== null && $dados['meta_final'] !== ''
                    ? round((float) $dados['meta_final'], 2)
                    : null,
                'ano_meta_final' => !empty($dados['ano_meta_final']) ? (int) $dados['ano_meta_final'] : null,
                'metas_anuais' => !empty($metasAnuaisLimpo) ? json_encode($metasAnuaisLimpo) : null,
                'formula_calculo' => isset($dados['formula_calculo']) && trim((string) $dados['formula_calculo']) !== ''
                    ? trim((string) $dados['formula_calculo'])
                    : null,
                'fonte_verificacao' => isset($dados['fonte_verificacao']) && trim((string) $dados['fonte_verificacao']) !== ''
                    ? trim((string) $dados['fonte_verificacao'])
                    : null,
                'updated_at' => now(),
            ]);

        return $this->obterDetalheKr($usuario, $objetivoId);
    }

    public function registrarMedicao(Usuario $usuario, string $objetivoId, array $dados): array
    {
        if (!$this->authorization->podeRegistrarMedicao($usuario, $objetivoId)) {
            throw new ForbiddenException(KpiEstrategicoAuthorization::MSG_MEDICAO_NEGADA);
        }

        $existe = DB::table('planejamentos_objetivos')
            ->where('id', $objetivoId)
            ->whereNull('deleted_at')
            ->exists();

        if (!$existe) {
            throw new NotFoundException('KR / Objetivo estratégico não encontrado.');
        }

        $link = ProgressoEntregaHelper::normalizarLinkEvidencia($dados['link_evidencia'] ?? null);
        $seiRaw = trim((string) ($dados['processo_sei'] ?? ''));
        $sei = $seiRaw !== '' ? mb_substr($seiRaw, 0, 60) : null;
        $dataRef = Carbon::parse((string) $dados['data_referencia'])->format('Y-m-d');
        $valor = round((float) $dados['valor_apurado'], 2);
        $obs = isset($dados['observacao']) && trim((string) $dados['observacao']) !== ''
            ? trim((string) $dados['observacao'])
            : null;

        DB::transaction(function () use ($usuario, $objetivoId, $dataRef, $valor, $obs, $sei, $link): void {
            DB::table('planejamentos_objetivos_medicoes')->insert([
                'id' => (string) Str::uuid(),
                'planejamento_objetivo_id' => $objetivoId,
                'usuario_id' => (string) $usuario->id,
                'data_referencia' => $dataRef,
                'valor_apurado' => $valor,
                'observacao' => $obs,
                'processo_sei' => $sei,
                'link_evidencia' => $link,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->sincronizarUltimaMedicao($objetivoId);
        });

        return $this->obterDetalheKr($usuario, $objetivoId);
    }

    public function excluirMedicao(Usuario $usuario, string $medicaoId): array
    {
        $medicao = DB::table('planejamentos_objetivos_medicoes')
            ->where('id', $medicaoId)
            ->whereNull('deleted_at')
            ->first();

        if (!$medicao) {
            throw new NotFoundException('Medição de KPI não encontrada.');
        }

        $objetivoId = (string) $medicao->planejamento_objetivo_id;
        if (!$this->authorization->podeRegistrarMedicao($usuario, $objetivoId)) {
            throw new ForbiddenException(KpiEstrategicoAuthorization::MSG_MEDICAO_NEGADA);
        }

        DB::transaction(function () use ($medicaoId, $objetivoId): void {
            DB::table('planejamentos_objetivos_medicoes')
                ->where('id', $medicaoId)
                ->update(['deleted_at' => now(), 'updated_at' => now()]);

            $this->sincronizarUltimaMedicao($objetivoId);
        });

        return $this->obterDetalheKr($usuario, $objetivoId);
    }

    /** @param list<array{vinculo_id: string, peso: float|int}> $itens */
    public function atualizarPesosEntregas(Usuario $usuario, string $objetivoId, array $itens): array
    {
        if (!$this->authorization->podeEditarPesos($usuario)) {
            throw new ForbiddenException(KpiEstrategicoAuthorization::MSG_EDICAO_FICHA_NEGADA);
        }

        if (empty($itens)) {
            throw new ValidateException('Informe ao menos um vínculo de ação para atualizar o peso.');
        }

        DB::transaction(function () use ($objetivoId, $itens): void {
            foreach ($itens as $item) {
                $peso = round((float) $item['peso'], 2);
                if ($peso <= 0.0 || $peso > 100.0) {
                    throw new ValidateException('O peso da ação deve estar entre 0,1 e 100.');
                }

                DB::table('planos_entregas_entregas_objetivos')
                    ->where('id', (string) $item['vinculo_id'])
                    ->where('planejamento_objetivo_id', $objetivoId)
                    ->whereNull('deleted_at')
                    ->update([
                        'peso' => $peso,
                        'updated_at' => now(),
                    ]);
            }
        });

        return $this->obterDetalheKr($usuario, $objetivoId);
    }

    private function sincronizarUltimaMedicao(string $objetivoId): void
    {
        $ultima = DB::table('planejamentos_objetivos_medicoes')
            ->where('planejamento_objetivo_id', $objetivoId)
            ->whereNull('deleted_at')
            ->orderByDesc('data_referencia')
            ->orderByDesc('created_at')
            ->first(['valor_apurado', 'data_referencia']);

        DB::table('planejamentos_objetivos')
            ->where('id', $objetivoId)
            ->update([
                'valor_apurado' => $ultima ? round((float) $ultima->valor_apurado, 2) : null,
                'data_ultima_apuracao' => $ultima ? substr((string) $ultima->data_referencia, 0, 10) : null,
                'updated_at' => now(),
            ]);
    }

    /** @return array<string, float> */
    private function decodificarMetasAnuais(mixed $raw): array
    {
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }

        $res = [];
        foreach ($raw as $k => $v) {
            if ($v !== null && $v !== '') {
                $res[(string) $k] = round((float) $v, 2);
            }
        }

        return $res;
    }

    private function parseData(mixed $valor): ?Carbon
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        try {
            return Carbon::parse((string) $valor);
        } catch (\Throwable) {
            return null;
        }
    }
}
