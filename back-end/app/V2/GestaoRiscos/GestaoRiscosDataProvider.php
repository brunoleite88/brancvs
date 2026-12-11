<?php

declare(strict_types=1);

namespace App\V2\GestaoRiscos;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GestaoRiscosDataProvider
{
    public function getPainel(array $filtros = []): array
    {
        $db = DB::connection('tenant');
        $hoje = Carbon::today();

        $todosRiscos = $db->table('riscos as r')
            ->leftJoin('unidades as ug', 'ug.id', '=', 'r.unidade_gestora_id')
            ->leftJoin('planejamentos as pl', 'pl.id', '=', 'r.planejamento_id')
            ->leftJoin('usuarios as resp', 'resp.id', '=', 'r.responsavel_usuario_id')
            ->whereNull('r.deleted_at')
            ->orderByRaw("CASE r.nivel_inerente WHEN 'CRITICO' THEN 1 WHEN 'ALTO' THEN 2 WHEN 'MEDIO' THEN 3 ELSE 4 END")
            ->orderBy('r.codigo')
            ->get([
                'r.*',
                'ug.sigla as unidade_gestora_sigla',
                'ug.nome as unidade_gestora_nome',
                'pl.nome as planejamento_nome',
                'resp.nome as responsavel_usuario_nome',
            ]);

        $riscoIds = $todosRiscos->pluck('id')->all();
        $agregados = $this->carregarAgregados($riscoIds, $hoje);

        $baseMatriz = $todosRiscos->filter(function ($r) use ($filtros, $agregados) {
            return $this->passaFiltrosEstruturais($r, $filtros, $agregados);
        })->values();

        $matriz = $this->montarMatriz($baseMatriz);
        $matrizProbabilidadeImpacto = $this->montarMatrizProbabilidadeImpacto($baseMatriz);

        $filtrados = $baseMatriz->filter(function ($r) use ($filtros) {
            if (!empty($filtros['relevancia']) && $r->relevancia !== $filtros['relevancia']) {
                return false;
            }
            if (!empty($filtros['necessidade_atuacao']) && $r->necessidade_atuacao !== $filtros['necessidade_atuacao']) {
                return false;
            }
            if (!empty($filtros['probabilidade']) && (int) $r->probabilidade !== (int) $filtros['probabilidade']) {
                return false;
            }
            if (!empty($filtros['impacto']) && (int) $r->impacto !== (int) $filtros['impacto']) {
                return false;
            }
            if (!empty($filtros['nivel_inerente']) && $r->nivel_inerente !== $filtros['nivel_inerente']) {
                return false;
            }
            if (!empty($filtros['status']) && $r->status !== $filtros['status']) {
                return false;
            }
            if (!empty($filtros['busca'])) {
                $termo = mb_strtolower(trim((string) $filtros['busca']));
                $haystack = mb_strtolower("{$r->codigo} {$r->titulo} {$r->descricao_evento} {$r->unidade_gestora_sigla}");
                if (!str_contains($haystack, $termo)) {
                    return false;
                }
            }
            return true;
        })->values();

        $itens = $filtrados->map(fn($r) => $this->hidratarRisco($r, $agregados, $hoje))->all();
        $resumo = $this->calcularResumo($itens);
        $eixosCatalogo = $this->listarEixosTematicos();
        $exposicaoPorEixo = $this->calcularExposicaoPorEixo($itens, $eixosCatalogo);

        return [
            'gerado_em' => now()->format('d/m/Y H:i'),
            'resumo' => $resumo,
            'matriz' => $matriz,
            'matriz_probabilidade_impacto' => $matrizProbabilidadeImpacto,
            'exposicao_por_eixo' => $exposicaoPorEixo,
            'riscos' => $itens,
            'catalogos' => array_merge(GestaoRiscosCatalogos::catalogosParaFrontEnd(), [
                'unidades' => $this->listarUnidades(),
                'planejamentos' => $this->listarPlanejamentos(),
                'eixos' => $eixosCatalogo,
                'objetivos_krs' => $this->listarObjetivosKrs(),
                'projetos' => $this->listarProjetos(),
                'processos' => $this->listarProcessos(),
            ]),
        ];
    }

    public function getPainelParaDocumento(array $filtros = []): array
    {
        $painel = $this->getPainel($filtros);
        $itens = $painel['riscos'];
        $gestoresPorUnidade = $this->carregarGestoresReaisPorUnidade();

        $painel['escopo_documento'] = $this->montarEscopoDocumento($filtros, $gestoresPorUnidade);
        $painel['governanca_unidades'] = $this->montarGovernancaUnidades($itens, $gestoresPorUnidade);
        $painel['cronograma_tratamento'] = $this->montarCronogramaTratamento($itens);
        $painel['plano_contingencias'] = $this->montarPlanoContingencias($itens, $gestoresPorUnidade);

        return $painel;
    }

    public function getRisco(string $id): ?array
    {
        $db = DB::connection('tenant');
        $row = $db->table('riscos as r')
            ->leftJoin('unidades as ug', 'ug.id', '=', 'r.unidade_gestora_id')
            ->leftJoin('planejamentos as pl', 'pl.id', '=', 'r.planejamento_id')
            ->leftJoin('usuarios as resp', 'resp.id', '=', 'r.responsavel_usuario_id')
            ->where('r.id', $id)
            ->whereNull('r.deleted_at')
            ->first([
                'r.*',
                'ug.sigla as unidade_gestora_sigla',
                'ug.nome as unidade_gestora_nome',
                'pl.nome as planejamento_nome',
                'resp.nome as responsavel_usuario_nome',
            ]);

        if ($row === null) {
            return null;
        }

        $hoje = Carbon::today();
        $agregados = $this->carregarAgregados([$row->id], $hoje);
        return $this->hidratarRisco($row, $agregados, $hoje);
    }

    public function buscarEntregasCatalogo(?string $unidadeId = null, ?string $busca = null): array
    {
        $query = DB::connection('tenant')->table('planos_entregas_entregas as pee')
            ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
            ->join('unidades as u', 'u.id', '=', 'pe.unidade_id')
            ->whereNull('pee.deleted_at')
            ->whereNull('pe.deleted_at')
            ->whereIn('pe.status', ['ATIVO', 'HOMOLOGANDO', 'PLANEJANDO', 'CONCLUIDO']);

        if (!empty($unidadeId)) {
            $query->where('pe.unidade_id', $unidadeId);
        }

        if (!empty($busca)) {
            $like = '%' . trim($busca) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('pee.descricao', 'like', $like)
                  ->orWhere('pee.descricao_entrega', 'like', $like)
                  ->orWhere('u.sigla', 'like', $like);
            });
        }

        return $query->orderBy('u.sigla')
            ->orderBy('pee.descricao')
            ->limit(100)
            ->get([
                'pee.id',
                'pee.descricao',
                'pee.progresso_esperado',
                'pee.progresso_realizado',
                'pee.data_inicio',
                'pee.data_fim',
                'pe.id as plano_entrega_id',
                'pe.nome as plano_nome',
                'u.id as unidade_id',
                'u.sigla as unidade_sigla',
                'u.nome as unidade_nome',
            ])
            ->map(fn($e) => [
                'id' => $e->id,
                'descricao' => $e->descricao,
                'plano_entrega_id' => $e->plano_entrega_id,
                'plano_nome' => $e->plano_nome,
                'unidade_id' => $e->unidade_id,
                'unidade_sigla' => $e->unidade_sigla,
                'unidade_nome' => $e->unidade_nome,
                'progresso_esperado' => round((float) ($e->progresso_esperado ?? 0), 1),
                'progresso_realizado' => round((float) ($e->progresso_realizado ?? 0), 1),
                'data_fim' => $e->data_fim ? Carbon::parse($e->data_fim)->format('d/m/Y') : null,
            ])
            ->all();
    }

    private function passaFiltrosEstruturais(object $r, array $filtros, array $agregados): bool
    {
        if (!empty($filtros['categoria']) && $r->categoria !== $filtros['categoria']) {
            return false;
        }
        if (!empty($filtros['planejamento_id']) && $r->planejamento_id !== $filtros['planejamento_id']) {
            return false;
        }
        if (!empty($filtros['unidade_id'])) {
            $uId = $filtros['unidade_id'];
            $unidadesVinculadas = $agregados['unidades'][$r->id] ?? [];
            $contingencias = $agregados['contingencias'][$r->id] ?? [];
            $entregas = $agregados['entregas'][$r->id] ?? [];
            $bateGestora = $r->unidade_gestora_id === $uId;
            $bateVinculo = collect($unidadesVinculadas)->contains(fn($u) => $u['unidade_id'] === $uId);
            $bateContingencia = collect($contingencias)->contains(fn($cg) => ($cg['unidade_responsavel_id'] ?? null) === $uId);
            $bateEntrega = collect($entregas)->contains(fn($en) => ($en['unidade_id'] ?? null) === $uId);
            if (!$bateGestora && !$bateVinculo && !$bateContingencia && !$bateEntrega) {
                return false;
            }
        }
        if (!empty($filtros['eixo_tematico_id'])) {
            $eixoId = $filtros['eixo_tematico_id'];
            $objs = $agregados['objetivos'][$r->id] ?? [];
            if (!collect($objs)->contains(fn($o) => $o['eixo_id'] === $eixoId)) {
                return false;
            }
        }
        if (!empty($filtros['planejamento_objetivo_id'])) {
            $objId = $filtros['planejamento_objetivo_id'];
            $objs = $agregados['objetivos'][$r->id] ?? [];
            if (!collect($objs)->contains(fn($o) => $o['planejamento_objetivo_id'] === $objId)) {
                return false;
            }
        }
        return true;
    }

    private function carregarAgregados(array $riscoIds, Carbon $hoje): array
    {
        $vazio = [
            'fatores' => [],
            'consequencias' => [],
            'medidas' => [],
            'contingencias' => [],
            'revisoes' => [],
            'incidentes' => [],
            'unidades' => [],
            'objetivos' => [],
            'entregas' => [],
            'projetos' => [],
            'processos' => [],
        ];

        if (empty($riscoIds)) {
            return $vazio;
        }

        $db = DB::connection('tenant');

        $fatores = $db->table('riscos_fatores')
            ->whereNull('deleted_at')
            ->whereIn('risco_id', $riscoIds)
            ->orderBy('ordem')
            ->orderBy('created_at')
            ->get();

        foreach ($fatores as $f) {
            $vazio['fatores'][$f->risco_id][] = [
                'id' => $f->id,
                'tipo' => $f->tipo,
                'tipo_label' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::TIPOS_FATOR, $f->tipo),
                'titulo' => $f->titulo,
                'descricao' => $f->descricao,
                'peso_causal' => $f->peso_causal,
                'controlavel' => (bool) $f->controlavel,
                'ordem' => (int) $f->ordem,
            ];
        }

        $consequencias = $db->table('riscos_consequencias')
            ->whereNull('deleted_at')
            ->whereIn('risco_id', $riscoIds)
            ->orderBy('ordem')
            ->orderBy('created_at')
            ->get();

        foreach ($consequencias as $c) {
            $vazio['consequencias'][$c->risco_id][] = [
                'id' => $c->id,
                'titulo' => $c->titulo,
                'descricao' => $c->descricao,
                'dimensao' => $c->dimensao,
                'dimensao_label' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::DIMENSOES_IMPACTO, $c->dimensao),
                'severidade' => $c->severidade,
                'ordem' => (int) $c->ordem,
            ];
        }

        $medidas = $db->table('riscos_medidas_avulsas')
            ->whereNull('deleted_at')
            ->whereIn('risco_id', $riscoIds)
            ->orderBy('tipo_medida')
            ->orderBy('ordem')
            ->orderBy('created_at')
            ->get();

        foreach ($medidas as $m) {
            $vazio['medidas'][$m->risco_id][] = [
                'id' => $m->id,
                'tipo_medida' => $m->tipo_medida,
                'categoria' => $m->categoria,
                'titulo' => $m->titulo,
                'descricao' => $m->descricao,
                'prioridade' => $m->prioridade,
                'status' => $m->status,
                'status_label' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::STATUS_MEDIDA, $m->status),
                'convertida_entrega_id' => $m->convertida_entrega_id,
                'ordem' => (int) $m->ordem,
            ];
        }

        $contingencias = $db->table('riscos_contingencias as c')
            ->leftJoin('unidades as u', 'u.id', '=', 'c.unidade_responsavel_id')
            ->whereNull('c.deleted_at')
            ->whereIn('c.risco_id', $riscoIds)
            ->orderBy('c.ordem')
            ->orderBy('c.created_at')
            ->get(['c.*', 'u.sigla as unidade_sigla', 'u.nome as unidade_nome']);

        foreach ($contingencias as $cg) {
            $vazio['contingencias'][$cg->risco_id][] = [
                'id' => $cg->id,
                'titulo' => $cg->titulo,
                'gatilho' => $cg->gatilho,
                'acao_contingencial' => $cg->acao_contingencial,
                'unidade_responsavel_id' => $cg->unidade_responsavel_id,
                'unidade_sigla' => $cg->unidade_sigla,
                'unidade_nome' => $cg->unidade_nome,
                'status' => $cg->status,
                'status_label' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::STATUS_CONTINGENCIA, $cg->status),
                'acionado_em' => $cg->acionado_em ? Carbon::parse($cg->acionado_em)->format('d/m/Y H:i') : null,
                'observacao_acionamento' => $cg->observacao_acionamento,
                'ordem' => (int) $cg->ordem,
            ];
        }

        $revisoes = $db->table('riscos_revisoes as rev')
            ->leftJoin('usuarios as u', 'u.id', '=', 'rev.revisado_por_id')
            ->whereNull('rev.deleted_at')
            ->whereIn('rev.risco_id', $riscoIds)
            ->orderByDesc('rev.data_revisao')
            ->orderByDesc('rev.created_at')
            ->get(['rev.*', 'u.nome as revisado_por_nome']);

        foreach ($revisoes as $rv) {
            $vazio['revisoes'][$rv->risco_id][] = [
                'id' => $rv->id,
                'data_revisao' => Carbon::parse($rv->data_revisao)->format('d/m/Y H:i'),
                'relevancia' => $rv->relevancia,
                'relevancia_label' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::RELEVANCIAS, $rv->relevancia),
                'necessidade_atuacao' => $rv->necessidade_atuacao,
                'atuacao_label' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::ATUACOES, $rv->necessidade_atuacao),
                'probabilidade' => (int) $rv->probabilidade,
                'impacto' => (int) $rv->impacto,
                'nivel_inerente' => $rv->nivel_inerente,
                'nivel_residual' => $rv->nivel_residual,
                'status_risco' => $rv->status_risco,
                'status_label' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::STATUS_RISCO, $rv->status_risco),
                'parecer_ciclo' => $rv->parecer_ciclo,
                'revisado_por_nome' => $rv->revisado_por_nome,
            ];
        }

        $incidentes = $db->table('riscos_incidentes as inc')
            ->leftJoin('usuarios as u', 'u.id', '=', 'inc.registrado_por_id')
            ->leftJoin('riscos_contingencias as cg', 'cg.id', '=', 'inc.contingencia_id')
            ->whereNull('inc.deleted_at')
            ->whereIn('inc.risco_id', $riscoIds)
            ->orderByDesc('inc.data_ocorrencia')
            ->orderByDesc('inc.created_at')
            ->get(['inc.*', 'u.nome as registrado_por_nome', 'cg.titulo as contingencia_titulo']);

        foreach ($incidentes as $inc) {
            $vazio['incidentes'][$inc->risco_id][] = [
                'id' => $inc->id,
                'contingencia_id' => $inc->contingencia_id,
                'contingencia_titulo' => $inc->contingencia_titulo,
                'origem' => $inc->origem,
                'data_ocorrencia' => Carbon::parse($inc->data_ocorrencia)->format('d/m/Y'),
                'descricao' => $inc->descricao,
                'impacto_real' => $inc->impacto_real,
                'registrado_por_nome' => $inc->registrado_por_nome,
            ];
        }

        $unidades = $db->table('riscos_unidades as ru')
            ->join('unidades as u', 'u.id', '=', 'ru.unidade_id')
            ->whereNull('ru.deleted_at')
            ->whereNull('u.deleted_at')
            ->whereIn('ru.risco_id', $riscoIds)
            ->orderBy('ru.papel')
            ->orderBy('u.sigla')
            ->get(['ru.risco_id', 'ru.unidade_id', 'ru.papel', 'u.sigla', 'u.nome']);

        foreach ($unidades as $un) {
            $vazio['unidades'][$un->risco_id][] = [
                'unidade_id' => $un->unidade_id,
                'sigla' => $un->sigla,
                'nome' => $un->nome,
                'papel' => $un->papel,
            ];
        }

        // 1. Objetivos / KRs vinculados (riscos_objetivos)
        $objetivos = $db->table('riscos_objetivos as ro')
            ->join('planejamentos_objetivos as po', 'po.id', '=', 'ro.planejamento_objetivo_id')
            ->leftJoin('planejamentos_objetivos as pai', 'pai.id', '=', 'po.objetivo_pai_id')
            ->leftJoin('eixos_tematicos as et', 'et.id', '=', 'po.eixo_tematico_id')
            ->whereNull('ro.deleted_at')
            ->whereNull('po.deleted_at')
            ->whereIn('ro.risco_id', $riscoIds)
            ->orderBy('et.nome')
            ->orderBy('po.sequencia')
            ->get([
                'ro.risco_id',
                'ro.planejamento_objetivo_id',
                'ro.tipo_vinculo',
                'ro.observacao',
                'po.nome as objetivo_nome',
                'po.integra_okr',
                'po.eixo_tematico_id as eixo_id',
                'et.nome as eixo_nome',
                'et.cor as eixo_cor',
                'pai.nome as objetivo_pai_nome',
            ]);

        foreach ($objetivos as $ob) {
            $vazio['objetivos'][$ob->risco_id][] = [
                'planejamento_objetivo_id' => $ob->planejamento_objetivo_id,
                'nome' => $ob->objetivo_nome,
                'integra_okr' => (bool) $ob->integra_okr,
                'eixo_id' => $ob->eixo_id,
                'eixo_nome' => $ob->eixo_nome,
                'eixo_cor' => $ob->eixo_cor ?: '#1351b4',
                'objetivo_pai_nome' => $ob->objetivo_pai_nome,
                'tipo_vinculo' => $ob->tipo_vinculo,
                'tipo_vinculo_label' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::PAPEIS_OBJETIVO, $ob->tipo_vinculo),
                'observacao' => $ob->observacao,
            ];
        }

        // 2. Entregas Setoriais vinculadas (riscos_entregas + planos_entregas_entregas)
        $entregas = $db->table('riscos_entregas as re')
            ->join('planos_entregas_entregas as pee', 'pee.id', '=', 're.plano_entrega_entrega_id')
            ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
            ->join('unidades as u', 'u.id', '=', 'pe.unidade_id')
            ->whereNull('re.deleted_at')
            ->whereNull('pee.deleted_at')
            ->whereNull('pe.deleted_at')
            ->whereIn('re.risco_id', $riscoIds)
            ->orderBy('u.sigla')
            ->orderBy('pee.descricao')
            ->get([
                're.risco_id',
                're.plano_entrega_entrega_id',
                're.papel',
                're.categoria_medida',
                're.observacao',
                'pee.descricao',
                'pee.progresso_esperado',
                'pee.progresso_realizado',
                'pee.data_inicio',
                'pee.data_fim',
                'pee.homologado',
                'pe.id as plano_entrega_id',
                'pe.nome as plano_nome',
                'u.id as unidade_id',
                'u.sigla as unidade_sigla',
                'u.nome as unidade_nome',
            ]);

        $entregaIds = $entregas->pluck('plano_entrega_entrega_id')->unique()->values()->all();
        $repactDetalhePorEntrega = [];
        if (!empty($entregaIds)) {
            $repacts = $db->table('planos_entregas_repactuacoes')
                ->whereNull('deleted_at')
                ->whereIn('plano_entrega_entrega_id', $entregaIds)
                ->where('status', 'PENDENTE')
                ->orderByDesc('created_at')
                ->get(['id', 'plano_entrega_entrega_id', 'tipo', 'motivo', 'data_nova', 'created_at']);
            foreach ($repacts as $rp) {
                $repactDetalhePorEntrega[$rp->plano_entrega_entrega_id][] = [
                    'id' => $rp->id,
                    'tipo' => $rp->tipo,
                    'motivo' => $rp->motivo,
                    'data_nova' => $rp->data_nova ? Carbon::parse($rp->data_nova)->format('d/m/Y') : null,
                    'created_at' => $rp->created_at ? Carbon::parse($rp->created_at)->format('d/m/Y') : null,
                ];
            }
        }

        foreach ($entregas as $en) {
            $realizado = round((float) ($en->progresso_realizado ?? 0), 1);
            $esperado = round((float) ($en->progresso_esperado ?? 0), 1);
            $atrasada = false;
            if ($realizado < 100.0 && !empty($en->data_fim)) {
                $atrasada = Carbon::parse($en->data_fim)->lt($hoje);
            }
            $repactsEntrega = $repactDetalhePorEntrega[$en->plano_entrega_entrega_id] ?? [];
            $vazio['entregas'][$en->risco_id][] = [
                'plano_entrega_entrega_id' => $en->plano_entrega_entrega_id,
                'plano_entrega_id' => $en->plano_entrega_id,
                'plano_nome' => $en->plano_nome,
                'unidade_id' => $en->unidade_id,
                'unidade_sigla' => $en->unidade_sigla,
                'unidade_nome' => $en->unidade_nome,
                'descricao' => $en->descricao,
                'progresso_esperado' => $esperado,
                'progresso_realizado' => $realizado,
                'data_inicio' => $en->data_inicio ? Carbon::parse($en->data_inicio)->format('d/m/Y') : null,
                'data_fim' => $en->data_fim ? Carbon::parse($en->data_fim)->format('d/m/Y') : null,
                'data_fim_iso' => $en->data_fim ? Carbon::parse($en->data_fim)->toDateString() : null,
                'homologado' => (bool) $en->homologado,
                'atrasada' => $atrasada,
                'repactuacoes_pendentes' => count($repactsEntrega),
                'repactuacoes_detalhes' => $repactsEntrega,
                'papel' => $en->papel,
                'papel_label' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::PAPEIS_ENTREGA, $en->papel),
                'categoria_medida' => $en->categoria_medida,
                'observacao' => $en->observacao,
            ];
        }

        // 3. Projetos Estruturantes vinculados (riscos_projetos + projetos)
        $projetos = $db->table('riscos_projetos as rp')
            ->join('projetos as p', 'p.id', '=', 'rp.projeto_id')
            ->whereNull('rp.deleted_at')
            ->whereNull('p.deleted_at')
            ->whereIn('rp.risco_id', $riscoIds)
            ->orderBy('p.nome')
            ->get([
                'rp.risco_id',
                'rp.projeto_id',
                'rp.papel',
                'p.nome',
                'p.status',
                'p.progresso',
                'p.numero_processo_sei',
                'p.data_inicio',
                'p.data_fim',
            ]);

        foreach ($projetos as $pr) {
            $vazio['projetos'][$pr->risco_id][] = [
                'projeto_id' => $pr->projeto_id,
                'nome' => $pr->nome,
                'status' => $pr->status,
                'progresso' => round((float) ($pr->progresso ?? 0), 1),
                'numero_processo_sei' => $pr->numero_processo_sei,
                'data_inicio' => $pr->data_inicio ? Carbon::parse($pr->data_inicio)->format('d/m/Y') : null,
                'data_fim' => $pr->data_fim ? Carbon::parse($pr->data_fim)->format('d/m/Y') : null,
                'data_fim_iso' => $pr->data_fim ? Carbon::parse($pr->data_fim)->toDateString() : null,
                'papel' => $pr->papel,
                'papel_label' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::PAPEIS_PROJETO, $pr->papel),
            ];
        }

        // 4. Processos da Cadeia de Valor vinculados (riscos_processos)
        $processos = $db->table('riscos_processos as rpr')
            ->join('cadeias_valores_processos as cvp', 'cvp.id', '=', 'rpr.cadeia_valor_processo_id')
            ->leftJoin('cadeias_valores as cv', 'cv.id', '=', 'cvp.cadeia_valor_id')
            ->whereNull('rpr.deleted_at')
            ->whereNull('cvp.deleted_at')
            ->whereIn('rpr.risco_id', $riscoIds)
            ->orderBy('cvp.nome')
            ->get([
                'rpr.risco_id',
                'rpr.cadeia_valor_processo_id',
                'cvp.nome',
                'cvp.path',
                'cv.nome as cadeia_valor_nome',
            ]);

        foreach ($processos as $pc) {
            $vazio['processos'][$pc->risco_id][] = [
                'cadeia_valor_processo_id' => $pc->cadeia_valor_processo_id,
                'nome' => $pc->nome,
                'path' => $pc->path,
                'cadeia_valor_nome' => $pc->cadeia_valor_nome,
            ];
        }

        return $vazio;
    }

    private function hidratarRisco(object $r, array $agregados, Carbon $hoje): array
    {
        $medidas = $agregados['medidas'][$r->id] ?? [];
        $medidasAdotadas = array_values(array_filter($medidas, fn($m) => $m['tipo_medida'] === 'ADOTADA'));
        $providenciasSugeridas = array_values(array_filter($medidas, fn($m) => $m['tipo_medida'] === 'SUGERIDA'));
        $fatores = $agregados['fatores'][$r->id] ?? [];
        $consequencias = $agregados['consequencias'][$r->id] ?? [];
        $contingencias = $agregados['contingencias'][$r->id] ?? [];
        $revisoes = $agregados['revisoes'][$r->id] ?? [];
        $incidentes = $agregados['incidentes'][$r->id] ?? [];
        $unidades = $agregados['unidades'][$r->id] ?? [];
        $objetivos = $agregados['objetivos'][$r->id] ?? [];
        $entregas = $agregados['entregas'][$r->id] ?? [];
        $projetos = $agregados['projetos'][$r->id] ?? [];
        $processos = $agregados['processos'][$r->id] ?? [];

        $revisaoAtrasada = !empty($r->proxima_revisao_em) && Carbon::parse($r->proxima_revisao_em)->lt($hoje);

        $responsaveisTexto = collect($unidades)->pluck('sigla')->filter()->unique()->values()->all();
        if (empty($responsaveisTexto) && !empty($r->unidade_gestora_sigla)) {
            $responsaveisTexto = [$r->unidade_gestora_sigla];
        }

        // Indicador real de mitigação a partir das entregas setoriais e projetos vinculados
        $progressos = [];
        $qtdAcoesAtrasadas = 0;
        $entregasEmAtraso = [];
        $repactuacoesPendentesLista = [];
        foreach ($entregas as $en) {
            $progressos[] = (float) $en['progresso_realizado'];
            $temAtraso = !empty($en['atrasada']);
            $repsEntrega = $en['repactuacoes_detalhes'] ?? [];
            if ($temAtraso || !empty($repsEntrega)) {
                $qtdAcoesAtrasadas++;
            }
            if ($temAtraso) {
                $entregasEmAtraso[] = [
                    'plano_entrega_entrega_id' => $en['plano_entrega_entrega_id'],
                    'unidade_sigla' => $en['unidade_sigla'],
                    'descricao' => $en['descricao'],
                    'progresso_realizado' => $en['progresso_realizado'],
                    'data_fim' => $en['data_fim'],
                ];
            }
            foreach ($repsEntrega as $rep) {
                $repactuacoesPendentesLista[] = [
                    'id' => $rep['id'],
                    'plano_entrega_entrega_id' => $en['plano_entrega_entrega_id'],
                    'unidade_sigla' => $en['unidade_sigla'],
                    'entrega_descricao' => $en['descricao'],
                    'tipo' => $rep['tipo'],
                    'motivo' => $rep['motivo'],
                    'data_nova' => $rep['data_nova'],
                ];
            }
        }
        foreach ($projetos as $pr) {
            $progressos[] = (float) $pr['progresso'];
        }
        $grauIntegral = false;
        $grauParcial = false;
        foreach ($entregas as $en) {
            $catMed = mb_strtolower(trim((string) ($en['categoria_medida'] ?? '')), 'UTF-8');
            if (str_contains($catMed, 'integral')) {
                $grauIntegral = true;
            } elseif (str_contains($catMed, 'parcial')) {
                $grauParcial = true;
            }
        }
        $grauMitigacao = $grauIntegral ? 'Integral' : ($grauParcial ? 'Parcial' : null);

        $indiceMitigacaoPct = !empty($progressos)
            ? round(array_sum($progressos) / count($progressos), 1)
            : null;

        $eixosRelacionados = [];
        foreach ($objetivos as $ob) {
            if (!empty($ob['eixo_id']) && !isset($eixosRelacionados[$ob['eixo_id']])) {
                $eixosRelacionados[$ob['eixo_id']] = [
                    'id' => $ob['eixo_id'],
                    'nome' => $ob['eixo_nome'],
                    'cor' => $ob['eixo_cor'],
                ];
            }
        }

        $contingenciasAcionadas = count(array_filter($contingencias, fn($c) => in_array($c['status'], ['EM_ALERTA', 'ACIONADO'], true)));
        $contingenciasEmAlerta = count(array_filter($contingencias, fn($c) => $c['status'] === 'EM_ALERTA'));
        $alertasDinamicos = [
            'possui_alerta_gatilho' => !empty($entregasEmAtraso) || !empty($repactuacoesPendentesLista),
            'qtd_entregas_atrasadas' => count($entregasEmAtraso),
            'qtd_repactuacoes_pendentes' => count($repactuacoesPendentesLista),
            'contingencias_em_alerta' => $contingenciasEmAlerta,
            'entregas_em_atraso' => $entregasEmAtraso,
            'repactuacoes_pendentes' => $repactuacoesPendentesLista,
        ];

        return [
            'id' => $r->id,
            'codigo' => $r->codigo,
            'titulo' => $r->titulo,
            'descricao_evento' => $r->descricao_evento,
            'categoria' => $r->categoria,
            'categoria_label' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::CATEGORIAS, $r->categoria),
            'origem_diagnostico' => $r->origem_diagnostico,
            'origem_referencia_texto' => $r->origem_referencia_texto,
            'planejamento_id' => $r->planejamento_id,
            'planejamento_nome' => $r->planejamento_nome,
            'unidade_gestora_id' => $r->unidade_gestora_id,
            'unidade_gestora_sigla' => $r->unidade_gestora_sigla,
            'unidade_gestora_nome' => $r->unidade_gestora_nome,
            'relevancia' => $r->relevancia,
            'relevancia_label' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::RELEVANCIAS, $r->relevancia),
            'necessidade_atuacao' => $r->necessidade_atuacao,
            'atuacao_label' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::ATUACOES, $r->necessidade_atuacao),
            'probabilidade' => (int) $r->probabilidade,
            'impacto' => (int) $r->impacto,
            'nivel_inerente' => $r->nivel_inerente,
            'nivel_inerente_label' => GestaoRiscosCatalogos::NIVEIS_LABELS[$r->nivel_inerente] ?? $r->nivel_inerente,
            'nivel_residual' => $r->nivel_residual,
            'nivel_residual_label' => GestaoRiscosCatalogos::NIVEIS_LABELS[$r->nivel_residual] ?? $r->nivel_residual,
            'risco_residual_sugerido' => $this->calcularResidualSugerido($r->nivel_inerente, $indiceMitigacaoPct, $qtdAcoesAtrasadas, $contingenciasAcionadas),
            'status' => $r->status,
            'status_label' => GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::STATUS_RISCO, $r->status),
            'proxima_revisao_em' => $r->proxima_revisao_em,
            'proxima_revisao_formatada' => $r->proxima_revisao_em ? Carbon::parse($r->proxima_revisao_em)->format('d/m/Y') : null,
            'revisao_atrasada' => $revisaoAtrasada,
            'numero_processo_sei' => $r->numero_processo_sei,
            'responsavel_usuario_id' => $r->responsavel_usuario_id,
            'responsavel_usuario_nome' => $r->responsavel_usuario_nome,
            'responsaveis_siglas' => implode(', ', $responsaveisTexto),
            'grau_mitigacao' => $grauMitigacao,
            'indice_mitigacao_pct' => $indiceMitigacaoPct,
            'qtd_acoes_atrasadas' => $qtdAcoesAtrasadas,
            'alertas_dinamicos' => $alertasDinamicos,
            'eixos_relacionados' => array_values($eixosRelacionados),
            'fatores' => $fatores,
            'consequencias' => $consequencias,
            'medidas_adotadas' => $medidasAdotadas,
            'providencias_sugeridas' => $providenciasSugeridas,
            'contingencias' => $contingencias,
            'unidades' => $unidades,
            'revisoes' => $revisoes,
            'incidentes' => $incidentes,
            'objetivos' => $objetivos,
            'entregas' => $entregas,
            'projetos' => $projetos,
            'processos' => $processos,
            'contadores' => [
                'fatores' => count($fatores),
                'consequencias' => count($consequencias),
                'medidas_adotadas' => count($medidasAdotadas),
                'providencias_sugeridas' => count($providenciasSugeridas),
                'contingencias' => count($contingencias),
                'contingencias_acionadas' => $contingenciasAcionadas,
                'revisoes' => count($revisoes),
                'incidentes' => count($incidentes),
                'objetivos' => count($objetivos),
                'entregas' => count($entregas),
                'projetos' => count($projetos),
                'processos' => count($processos),
            ],
            'atualizado_em' => $r->updated_at ? Carbon::parse($r->updated_at)->format('d/m/Y H:i') : null,
        ];
    }

    private function calcularResidualSugerido(
        string $nivelInerente,
        ?float $mitigacaoPct,
        int $acoesAtrasadas,
        int $contingenciasAcionadas
    ): string {
        $ordem = ['BAIXO' => 1, 'MEDIO' => 2, 'ALTO' => 3, 'CRITICO' => 4];
        $inv = [1 => 'BAIXO', 2 => 'MEDIO', 3 => 'ALTO', 4 => 'CRITICO'];
        $grau = $ordem[$nivelInerente] ?? 2;

        if ($mitigacaoPct !== null) {
            if ($mitigacaoPct >= 75.0 && $acoesAtrasadas === 0 && $contingenciasAcionadas === 0) {
                $grau = max(1, $grau - 2);
            } elseif ($mitigacaoPct >= 40.0 && $acoesAtrasadas === 0) {
                $grau = max(1, $grau - 1);
            }
        }

        if ($contingenciasAcionadas > 0 || $acoesAtrasadas > 0) {
            $grau = min(4, max($grau, $ordem[$nivelInerente] ?? 2));
        }

        return $inv[$grau] ?? $nivelInerente;
    }

    private function montarMatriz($riscos): array
    {
        $linhas = GestaoRiscosCatalogos::RELEVANCIAS;
        $colunas = array_reverse(GestaoRiscosCatalogos::ATUACOES);

        $contagem = [];
        foreach ($riscos as $r) {
            $key = "{$r->relevancia}|{$r->necessidade_atuacao}";
            $contagem[$key] = ($contagem[$key] ?? 0) + 1;
        }
        $maxTotal = !empty($contagem) ? max($contagem) : 0;

        $grade = [];
        foreach ($linhas as $rel) {
            $celulas = [];
            foreach ($colunas as $atu) {
                $nivel = GestaoRiscosCatalogos::nivelPorRelevanciaAtuacao($rel['value'], $atu['value']);
                $score = GestaoRiscosCatalogos::pesoRelevancia($rel['value']) * GestaoRiscosCatalogos::pesoAtuacao($atu['value']);
                $key = "{$rel['value']}|{$atu['value']}";
                $total = $contagem[$key] ?? 0;
                $celulas[] = [
                    'relevancia' => $rel['value'],
                    'necessidade_atuacao' => $atu['value'],
                    'score' => $score,
                    'nivel' => $nivel,
                    'nivel_label' => GestaoRiscosCatalogos::NIVEIS_LABELS[$nivel] ?? $nivel,
                    'total' => $total,
                    'intensidade' => GestaoRiscosCatalogos::intensidadeHeatmap($total, $maxTotal),
                ];
            }
            $grade[] = [
                'relevancia' => $rel['value'],
                'relevancia_label' => $rel['label'],
                'celulas' => $celulas,
            ];
        }

        return [
            'max_total' => $maxTotal,
            'colunas' => array_map(fn($c) => ['value' => $c['value'], 'label' => $c['label']], $colunas),
            'linhas' => $grade,
        ];
    }

    private function montarMatrizProbabilidadeImpacto($riscos): array
    {
        $linhas = GestaoRiscosCatalogos::PROBABILIDADES;
        $colunas = GestaoRiscosCatalogos::IMPACTOS;

        $contagem = [];
        foreach ($riscos as $r) {
            $p = max(1, min(5, (int) ($r->probabilidade ?? 3)));
            $i = max(1, min(5, (int) ($r->impacto ?? 3)));
            $key = "{$p}|{$i}";
            $contagem[$key] = ($contagem[$key] ?? 0) + 1;
        }
        $maxTotal = !empty($contagem) ? max($contagem) : 0;

        $grade = [];
        foreach ($linhas as $prob) {
            $celulas = [];
            foreach ($colunas as $imp) {
                $pVal = (int) $prob['value'];
                $iVal = (int) $imp['value'];
                $score = $pVal * $iVal;
                $nivel = GestaoRiscosCatalogos::nivelPorProbabilidadeImpacto($pVal, $iVal);
                $key = "{$pVal}|{$iVal}";
                $total = $contagem[$key] ?? 0;
                $celulas[] = [
                    'probabilidade' => $pVal,
                    'impacto' => $iVal,
                    'score' => $score,
                    'nivel' => $nivel,
                    'nivel_label' => GestaoRiscosCatalogos::NIVEIS_LABELS[$nivel] ?? $nivel,
                    'total' => $total,
                    'intensidade' => GestaoRiscosCatalogos::intensidadeHeatmap($total, $maxTotal),
                ];
            }
            $grade[] = [
                'probabilidade' => (int) $prob['value'],
                'probabilidade_label' => $prob['label'],
                'probabilidade_sigla' => $prob['sigla'],
                'celulas' => $celulas,
            ];
        }

        return [
            'max_total' => $maxTotal,
            'colunas' => array_map(fn($c) => ['value' => (int) $c['value'], 'label' => $c['label'], 'sigla' => $c['sigla']], $colunas),
            'linhas' => $grade,
        ];
    }

    private function calcularResumo(array $itens): array
    {
        $criticosAltos = 0;
        $atuacaoMaxima = 0;
        $contingenciasAlertaAcionadas = 0;
        $revisoesVencidas = 0;
        $totalMedidasAdotadas = 0;
        $totalProvidencias = 0;
        $mitigacoes = [];
        $entregasSet = [];
        $projetosSet = [];
        $krsSet = [];
        $acoesAtrasadas = 0;
        $riscosComAlertaGatilho = 0;
        $repactuacoesPendentesRiscos = 0;

        foreach ($itens as $item) {
            if (in_array($item['nivel_inerente'], ['CRITICO', 'ALTO'], true)) {
                $criticosAltos++;
            }
            if ($item['necessidade_atuacao'] === 'MAXIMA') {
                $atuacaoMaxima++;
            }
            if ($item['revisao_atrasada']) {
                $revisoesVencidas++;
            }
            $contingenciasAlertaAcionadas += $item['contadores']['contingencias_acionadas'];
            $totalMedidasAdotadas += $item['contadores']['medidas_adotadas'];
            $totalProvidencias += $item['contadores']['providencias_sugeridas'];
            $acoesAtrasadas += (int) ($item['qtd_acoes_atrasadas'] ?? 0);
            if (!empty($item['alertas_dinamicos']['possui_alerta_gatilho'])) {
                $riscosComAlertaGatilho++;
            }
            $repactuacoesPendentesRiscos += (int) ($item['alertas_dinamicos']['qtd_repactuacoes_pendentes'] ?? 0);

            if ($item['indice_mitigacao_pct'] !== null) {
                $mitigacoes[] = (float) $item['indice_mitigacao_pct'];
            }
            foreach ($item['entregas'] ?? [] as $en) {
                $entregasSet[$en['plano_entrega_entrega_id']] = true;
            }
            foreach ($item['projetos'] ?? [] as $pr) {
                $projetosSet[$pr['projeto_id']] = true;
            }
            foreach ($item['objetivos'] ?? [] as $ob) {
                $krsSet[$ob['planejamento_objetivo_id']] = true;
            }
        }

        return [
            'total_riscos' => count($itens),
            'criticos_altos' => $criticosAltos,
            'atuacao_maxima' => $atuacaoMaxima,
            'contingencias_alerta_acionadas' => $contingenciasAlertaAcionadas,
            'revisoes_vencidas' => $revisoesVencidas,
            'medidas_adotadas' => $totalMedidasAdotadas,
            'providencias_sugeridas' => $totalProvidencias,
            'indice_mitigacao_medio' => !empty($mitigacoes) ? round(array_sum($mitigacoes) / count($mitigacoes), 1) : null,
            'entregas_vinculadas' => count($entregasSet),
            'projetos_vinculados' => count($projetosSet),
            'krs_expostos' => count($krsSet),
            'acoes_atrasadas' => $acoesAtrasadas,
            'riscos_com_alerta_gatilho' => $riscosComAlertaGatilho,
            'repactuacoes_pendentes_riscos' => $repactuacoesPendentesRiscos,
        ];
    }

    private function calcularExposicaoPorEixo(array $itens, array $eixosCatalogo): array
    {
        $mapa = [];
        foreach ($eixosCatalogo as $ex) {
            $mapa[$ex['id']] = [
                'id' => $ex['id'],
                'nome' => $ex['nome'],
                'cor' => $ex['cor'],
                'riscos_ids' => [],
                'criticos_altos' => 0,
                'krs_ids' => [],
                'entregas_ids' => [],
                'mitigacoes' => [],
            ];
        }

        foreach ($itens as $item) {
            $eixosDoItem = [];
            foreach ($item['objetivos'] ?? [] as $ob) {
                $eid = $ob['eixo_id'] ?? null;
                if (!$eid || !isset($mapa[$eid])) {
                    continue;
                }
                $eixosDoItem[$eid] = true;
                $mapa[$eid]['krs_ids'][$ob['planejamento_objetivo_id']] = true;
            }

            foreach (array_keys($eixosDoItem) as $eid) {
                if (!isset($mapa[$eid]['riscos_ids'][$item['id']])) {
                    $mapa[$eid]['riscos_ids'][$item['id']] = true;
                    if (in_array($item['nivel_inerente'], ['CRITICO', 'ALTO'], true)) {
                        $mapa[$eid]['criticos_altos']++;
                    }
                    if ($item['indice_mitigacao_pct'] !== null) {
                        $mapa[$eid]['mitigacoes'][] = (float) $item['indice_mitigacao_pct'];
                    }
                    foreach ($item['entregas'] ?? [] as $en) {
                        $mapa[$eid]['entregas_ids'][$en['plano_entrega_entrega_id']] = true;
                    }
                }
            }
        }

        $resultado = [];
        foreach ($mapa as $row) {
            $totalRiscos = count($row['riscos_ids']);
            if ($totalRiscos === 0) {
                continue;
            }
            $resultado[] = [
                'id' => $row['id'],
                'nome' => $row['nome'],
                'cor' => $row['cor'],
                'total_riscos' => $totalRiscos,
                'criticos_altos' => $row['criticos_altos'],
                'krs_expostos' => count($row['krs_ids']),
                'entregas_vinculadas' => count($row['entregas_ids']),
                'mitigacao_media_pct' => !empty($row['mitigacoes'])
                    ? round(array_sum($row['mitigacoes']) / count($row['mitigacoes']), 1)
                    : null,
            ];
        }

        usort($resultado, fn($a, $b) => $b['total_riscos'] <=> $a['total_riscos']);
        return $resultado;
    }

    private function listarUnidades(): array
    {
        return DB::connection('tenant')->table('unidades')
            ->whereNull('deleted_at')
            ->whereNull('data_inativacao')
            ->orderBy('sigla')
            ->get(['id', 'sigla', 'nome'])
            ->map(fn($u) => ['id' => $u->id, 'sigla' => $u->sigla, 'nome' => $u->nome])
            ->all();
    }

    private function listarPlanejamentos(): array
    {
        return DB::connection('tenant')->table('planejamentos')
            ->whereNull('deleted_at')
            ->orderByRaw('CASE WHEN data_arquivamento IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('data_inicio')
            ->get(['id', 'nome', 'data_inicio', 'data_fim', 'swot', 'pestal'])
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'nome' => $p->nome,
                    'periodo' => Carbon::parse($p->data_inicio)->format('Y') . '–' . Carbon::parse($p->data_fim)->format('Y'),
                    'swot' => is_string($p->swot) ? json_decode($p->swot, true) : $p->swot,
                    'pestal' => is_string($p->pestal) ? json_decode($p->pestal, true) : $p->pestal,
                ];
            })
            ->all();
    }

    private function listarEixosTematicos(): array
    {
        return DB::connection('tenant')->table('eixos_tematicos')
            ->whereNull('deleted_at')
            ->orderBy('nome')
            ->get(['id', 'nome', 'cor'])
            ->map(fn($e) => ['id' => $e->id, 'nome' => $e->nome, 'cor' => $e->cor ?: '#1351b4'])
            ->all();
    }

    private function listarObjetivosKrs(): array
    {
        return DB::connection('tenant')->table('planejamentos_objetivos as po')
            ->leftJoin('planejamentos_objetivos as pai', 'pai.id', '=', 'po.objetivo_pai_id')
            ->leftJoin('eixos_tematicos as et', 'et.id', '=', 'po.eixo_tematico_id')
            ->whereNull('po.deleted_at')
            ->orderByDesc('po.integra_okr')
            ->orderBy('et.nome')
            ->orderBy('po.sequencia')
            ->get([
                'po.id',
                'po.nome',
                'po.integra_okr',
                'po.planejamento_id',
                'po.eixo_tematico_id',
                'et.nome as eixo_nome',
                'et.cor as eixo_cor',
                'pai.nome as objetivo_pai_nome',
            ])
            ->map(fn($o) => [
                'id' => $o->id,
                'nome' => $o->nome,
                'integra_okr' => (bool) $o->integra_okr,
                'planejamento_id' => $o->planejamento_id,
                'eixo_tematico_id' => $o->eixo_tematico_id,
                'eixo_nome' => $o->eixo_nome,
                'eixo_cor' => $o->eixo_cor ?: '#1351b4',
                'objetivo_pai_nome' => $o->objetivo_pai_nome,
            ])
            ->all();
    }

    private function listarProjetos(): array
    {
        return DB::connection('tenant')->table('projetos')
            ->whereNull('deleted_at')
            ->where('status', '!=', 'CANCELADO')
            ->orderBy('nome')
            ->get(['id', 'nome', 'status', 'progresso'])
            ->map(fn($p) => [
                'id' => $p->id,
                'nome' => $p->nome,
                'status' => $p->status,
                'progresso' => round((float) ($p->progresso ?? 0), 1),
            ])
            ->all();
    }

    private function listarProcessos(): array
    {
        return DB::connection('tenant')->table('cadeias_valores_processos as cvp')
            ->leftJoin('cadeias_valores as cv', 'cv.id', '=', 'cvp.cadeia_valor_id')
            ->whereNull('cvp.deleted_at')
            ->orderBy('cvp.nome')
            ->get(['cvp.id', 'cvp.nome', 'cv.nome as cadeia_valor_nome'])
            ->map(fn($p) => [
                'id' => $p->id,
                'nome' => $p->nome,
                'cadeia_valor_nome' => $p->cadeia_valor_nome,
            ])
            ->all();
    }

    private function carregarGestoresReaisPorUnidade(): array
    {
        $rows = DB::connection('tenant')->table('unidades_integrantes as ui')
            ->join('unidades_integrantes_atribuicoes as uia', 'uia.unidade_integrante_id', '=', 'ui.id')
            ->join('usuarios as u', 'u.id', '=', 'ui.usuario_id')
            ->whereNull('ui.deleted_at')
            ->whereNull('uia.deleted_at')
            ->whereNull('u.deleted_at')
            ->whereRaw("FIND_IN_SET('GESTOR', uia.atribuicao) > 0")
            ->orderBy('u.nome')
            ->get(['ui.unidade_id', 'u.nome']);

        $mapa = [];
        foreach ($rows as $row) {
            if (!isset($mapa[$row->unidade_id])) {
                $mapa[$row->unidade_id] = $row->nome;
            }
        }
        return $mapa;
    }

    private function montarEscopoDocumento(array $filtros, array $gestoresPorUnidade): array
    {
        $db = DB::connection('tenant');
        $entidade = $db->table('entidades as e')
            ->leftJoin('cidades as cid', 'cid.id', '=', 'e.cidade_id')
            ->whereNull('e.deleted_at')
            ->orderBy('e.created_at')
            ->first(['e.nome', 'e.sigla', 'e.uf as entidade_uf', 'cid.nome as cidade_nome', 'cid.uf as cidade_uf']);

        $entidadeNome = trim((string) ($entidade->nome ?? 'Instituição'));
        $entidadeSigla = trim((string) ($entidade->sigla ?? ''));
        $cidade = trim((string) ($entidade->cidade_nome ?? ''));
        $uf = trim((string) ($entidade->cidade_uf ?? $entidade->entidade_uf ?? ''));
        $localEmissao = $cidade !== ''
            ? ($uf !== '' ? "{$cidade} – {$uf}" : $cidade)
            : ($uf !== '' ? $uf : 'Brasil');
        $anoEmissao = now()->format('Y');

        $unidade = null;
        if (!empty($filtros['unidade_id'])) {
            $u = $db->table('unidades')->where('id', $filtros['unidade_id'])->whereNull('deleted_at')->first(['id', 'sigla', 'nome']);
            if ($u !== null) {
                $unidade = [
                    'id' => $u->id,
                    'sigla' => $u->sigla,
                    'nome' => $u->nome,
                    'gestor' => $gestoresPorUnidade[$u->id] ?? null,
                ];
            }
        }

        $planejamento = null;
        if (!empty($filtros['planejamento_id'])) {
            $pl = $db->table('planejamentos')->where('id', $filtros['planejamento_id'])->whereNull('deleted_at')
                ->first(['id', 'nome', 'data_inicio', 'data_fim', 'missao', 'visao']);
            if ($pl !== null) {
                $planejamento = [
                    'id' => $pl->id,
                    'nome' => $pl->nome,
                    'periodo' => Carbon::parse($pl->data_inicio)->format('d/m/Y') . ' a ' . Carbon::parse($pl->data_fim)->format('d/m/Y'),
                    'missao' => trim((string) ($pl->missao ?? '')),
                    'visao' => trim((string) ($pl->visao ?? '')),
                ];
            }
        } else {
            $plAtivo = $db->table('planejamentos')->whereNull('deleted_at')->whereNull('data_arquivamento')
                ->orderByDesc('data_inicio')
                ->first(['id', 'nome', 'data_inicio', 'data_fim', 'missao', 'visao']);
            if ($plAtivo !== null) {
                $planejamento = [
                    'id' => $plAtivo->id,
                    'nome' => $plAtivo->nome . ' (Ciclo Referencial Vigente)',
                    'periodo' => Carbon::parse($plAtivo->data_inicio)->format('d/m/Y') . ' a ' . Carbon::parse($plAtivo->data_fim)->format('d/m/Y'),
                    'missao' => trim((string) ($plAtivo->missao ?? '')),
                    'visao' => trim((string) ($plAtivo->visao ?? '')),
                ];
            }
        }

        $eixoNome = null;
        if (!empty($filtros['eixo_tematico_id'])) {
            $eixoNome = $db->table('eixos_tematicos')->where('id', $filtros['eixo_tematico_id'])->whereNull('deleted_at')->value('nome');
        }
        $objetivoNome = null;
        if (!empty($filtros['planejamento_objetivo_id'])) {
            $objetivoNome = $db->table('planejamentos_objetivos')->where('id', $filtros['planejamento_objetivo_id'])->whereNull('deleted_at')->value('nome');
        }

        $filtrosAplicados = [];
        if ($unidade !== null) {
            $filtrosAplicados[] = "Unidade: {$unidade['sigla']} — {$unidade['nome']}";
        }
        if ($planejamento !== null) {
            $filtrosAplicados[] = "Planejamento: {$planejamento['nome']}";
        }
        if ($eixoNome) {
            $filtrosAplicados[] = "Eixo Temático: {$eixoNome}";
        }
        if ($objetivoNome) {
            $filtrosAplicados[] = "Objetivo/KR: {$objetivoNome}";
        }
        if (!empty($filtros['categoria'])) {
            $filtrosAplicados[] = 'Categoria: ' . GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::CATEGORIAS, (string) $filtros['categoria']);
        }
        if (!empty($filtros['status'])) {
            $filtrosAplicados[] = 'Status: ' . GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::STATUS_RISCO, (string) $filtros['status']);
        }
        if (!empty($filtros['relevancia'])) {
            $filtrosAplicados[] = 'Relevância: ' . GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::RELEVANCIAS, (string) $filtros['relevancia']);
        }
        if (!empty($filtros['necessidade_atuacao'])) {
            $filtrosAplicados[] = 'Necessidade de Atuação: ' . GestaoRiscosCatalogos::labelDe(GestaoRiscosCatalogos::ATUACOES, (string) $filtros['necessidade_atuacao']);
        }
        if (!empty($filtros['probabilidade'])) {
            $filtrosAplicados[] = 'Probabilidade: ' . (int) $filtros['probabilidade'];
        }
        if (!empty($filtros['impacto'])) {
            $filtrosAplicados[] = 'Impacto: ' . (int) $filtros['impacto'];
        }
        if (!empty($filtros['busca'])) {
            $filtrosAplicados[] = "Termo: \"{$filtros['busca']}\"";
        }

        $abrangencia = $unidade !== null ? 'UNIDADE' : 'INSTITUCIONAL';
        $slug = $unidade !== null ? Str::slug($unidade['sigla']) : 'institucional';

        return [
            'entidade_nome' => $entidadeNome,
            'entidade_sigla' => $entidadeSigla,
            'cabecalho_orgao' => $entidadeSigla !== '' ? "{$entidadeNome} — {$entidadeSigla}" : $entidadeNome,
            'local_emissao' => $localEmissao,
            'ano_emissao' => $anoEmissao,
            'abrangencia' => $abrangencia,
            'abrangencia_label' => $unidade !== null
                ? "Unidade Setorial ({$unidade['sigla']} — {$unidade['nome']})"
                : 'Institucional (Todas as Unidades no Escopo)',
            'unidade' => $unidade,
            'planejamento' => $planejamento,
            'filtros_aplicados' => $filtrosAplicados,
            'slug' => $slug ?: 'institucional',
        ];
    }

    private function montarGovernancaUnidades(array $itens, array $gestoresPorUnidade): array
    {
        $db = DB::connection('tenant');
        $mapa = [];

        $garantirUnidade = function (string $id, ?string $sigla, ?string $nome) use (&$mapa, $gestoresPorUnidade): void {
            if ($id === '' || isset($mapa[$id])) {
                return;
            }
            $mapa[$id] = [
                'unidade_id' => $id,
                'sigla' => $sigla ?: '-',
                'nome' => $nome ?: '-',
                'gestor' => $gestoresPorUnidade[$id] ?? null,
                'papeis' => [],
                'riscos_gestora' => [],
                'riscos_corresponsavel' => [],
                'contingencias_qtd' => 0,
                'entregas_qtd' => 0,
                'planos_ativos' => 0,
            ];
        };

        foreach ($itens as $r) {
            if (!empty($r['unidade_gestora_id'])) {
                $uid = (string) $r['unidade_gestora_id'];
                $garantirUnidade($uid, $r['unidade_gestora_sigla'] ?? null, $r['unidade_gestora_nome'] ?? null);
                $mapa[$uid]['papeis']['Unidade Gestora'] = true;
                $mapa[$uid]['riscos_gestora'][$r['id']] = true;
            }
            foreach ($r['unidades'] ?? [] as $u) {
                $uid = (string) ($u['unidade_id'] ?? '');
                if ($uid === '') {
                    continue;
                }
                $garantirUnidade($uid, $u['sigla'] ?? null, $u['nome'] ?? null);
                if (($u['papel'] ?? '') === 'DONO') {
                    $mapa[$uid]['papeis']['Unidade Gestora'] = true;
                    $mapa[$uid]['riscos_gestora'][$r['id']] = true;
                } else {
                    $mapa[$uid]['papeis']['Corresponsável'] = true;
                    $mapa[$uid]['riscos_corresponsavel'][$r['id']] = true;
                }
            }
            foreach ($r['contingencias'] ?? [] as $cg) {
                $uid = (string) ($cg['unidade_responsavel_id'] ?? '');
                if ($uid === '') {
                    continue;
                }
                $garantirUnidade($uid, $cg['unidade_sigla'] ?? null, $cg['unidade_nome'] ?? null);
                $mapa[$uid]['papeis']['Executora de Contingência'] = true;
                $mapa[$uid]['contingencias_qtd']++;
            }
            foreach ($r['entregas'] ?? [] as $en) {
                $uid = (string) ($en['unidade_id'] ?? '');
                if ($uid === '') {
                    continue;
                }
                $garantirUnidade($uid, $en['unidade_sigla'] ?? null, $en['unidade_nome'] ?? null);
                $mapa[$uid]['papeis']['Executora de Ação Setorial'] = true;
                $mapa[$uid]['entregas_qtd']++;
            }
        }

        $unitIds = array_keys($mapa);
        if (!empty($unitIds)) {
            $planosCount = $db->table('planos_entregas')
                ->whereNull('deleted_at')
                ->whereIn('unidade_id', $unitIds)
                ->whereIn('status', ['ATIVO', 'HOMOLOGANDO', 'CONCLUIDO'])
                ->selectRaw('unidade_id, count(*) as total')
                ->groupBy('unidade_id')
                ->get();
            foreach ($planosCount as $pc) {
                if (isset($mapa[$pc->unidade_id])) {
                    $mapa[$pc->unidade_id]['planos_ativos'] = (int) $pc->total;
                }
            }
        }

        $lista = array_values(array_map(function (array $row) {
            return [
                'unidade_id' => $row['unidade_id'],
                'sigla' => $row['sigla'],
                'nome' => $row['nome'],
                'gestor' => $row['gestor'] ?: 'Não designado',
                'papeis' => implode(', ', array_keys($row['papeis'])),
                'riscos_gestora' => count($row['riscos_gestora']),
                'riscos_corresponsavel' => count($row['riscos_corresponsavel']),
                'contingencias_qtd' => $row['contingencias_qtd'],
                'entregas_qtd' => $row['entregas_qtd'],
                'planos_ativos' => $row['planos_ativos'],
            ];
        }, $mapa));

        usort($lista, fn($a, $b) => strcmp($a['sigla'], $b['sigla']));
        return $lista;
    }

    private function montarCronogramaTratamento(array $itens): array
    {
        $acoes = [];
        $revisoes = [];

        foreach ($itens as $r) {
            foreach ($r['entregas'] ?? [] as $en) {
                $prog = (float) ($en['progresso_realizado'] ?? 0);
                $sit = !empty($en['atrasada'])
                    ? 'Em atraso'
                    : ($prog >= 100.0 ? 'Concluída' : 'Em andamento');
                $acoes[] = [
                    'ordem_data' => $en['data_fim_iso'] ?? '9999-12-31',
                    'risco_codigo' => $r['codigo'],
                    'tipo' => 'Entrega Setorial',
                    'responsavel' => $en['unidade_sigla'] ?: ($r['unidade_gestora_sigla'] ?: '-'),
                    'titulo' => $en['descricao'],
                    'prazo' => $en['data_fim'] ?: 'Sem prazo definido',
                    'progresso' => number_format($prog, 1, ',', '.') . '%',
                    'situacao' => $sit,
                ];
            }

            foreach ($r['projetos'] ?? [] as $pr) {
                $prog = (float) ($pr['progresso'] ?? 0);
                $acoes[] = [
                    'ordem_data' => $pr['data_fim_iso'] ?? '9999-12-31',
                    'risco_codigo' => $r['codigo'],
                    'tipo' => 'Projeto Estruturante',
                    'responsavel' => $r['unidade_gestora_sigla'] ?: 'Transversal',
                    'titulo' => $pr['nome'],
                    'prazo' => $pr['data_fim'] ?: 'Sem prazo definido',
                    'progresso' => number_format($prog, 1, ',', '.') . '%',
                    'situacao' => $pr['status'] ?: '-',
                ];
            }

            foreach ($r['providencias_sugeridas'] ?? [] as $p) {
                if (!empty($p['convertida_entrega_id'])) {
                    continue;
                }
                $acoes[] = [
                    'ordem_data' => '9999-12-30',
                    'risco_codigo' => $r['codigo'],
                    'tipo' => 'Providência Sugerida',
                    'responsavel' => $r['responsaveis_siglas'] ?: '-',
                    'titulo' => $p['titulo'],
                    'prazo' => 'A pactuar',
                    'progresso' => '-',
                    'situacao' => "Prioridade {$p['prioridade']} ({$p['status_label']})",
                ];
            }

            if (!empty($r['proxima_revisao_formatada']) || $r['status'] !== 'ENCERRADO') {
                $revisoes[] = [
                    'ordem_data' => $r['proxima_revisao_em'] ?: '9999-12-31',
                    'risco_codigo' => $r['codigo'],
                    'risco_titulo' => $r['titulo'],
                    'unidade' => $r['unidade_gestora_sigla'] ?: 'Transversal',
                    'nivel_inerente' => $r['nivel_inerente_label'],
                    'proxima_revisao' => $r['proxima_revisao_formatada'] ?: 'Não agendada',
                    'situacao' => $r['revisao_atrasada'] ? 'Revisão vencida' : ($r['proxima_revisao_formatada'] ? 'Agendada' : 'Pendente de agenda'),
                ];
            }
        }

        usort($acoes, fn($a, $b) => [$a['ordem_data'], $a['risco_codigo']] <=> [$b['ordem_data'], $b['risco_codigo']]);
        usort($revisoes, fn($a, $b) => [$a['ordem_data'], $a['risco_codigo']] <=> [$b['ordem_data'], $b['risco_codigo']]);

        return [
            'acoes_tratamento' => $acoes,
            'agenda_revisoes' => $revisoes,
        ];
    }

    private function montarPlanoContingencias(array $itens, array $gestoresPorUnidade): array
    {
        $matrizAcionamento = [];
        $riscosSemContingencia = [];
        $historicoIncidentes = [];

        $riscosCobertos = [];
        $prontas = 0;
        $emAlerta = 0;
        $acionadas = 0;
        $executadas = 0;
        $desviosAtivos = 0;

        $ordemNivel = ['CRITICO' => 1, 'ALTO' => 2, 'MEDIO' => 3, 'BAIXO' => 4];
        $ordemStatusCg = ['ACIONADO' => 1, 'EM_ALERTA' => 2, 'PRONTO' => 3, 'EXECUTADO' => 4];

        foreach ($itens as $r) {
            $cgs = $r['contingencias'] ?? [];
            $desviosRisco = [];
            foreach ($r['alertas_dinamicos']['entregas_em_atraso'] ?? [] as $ea) {
                $desviosRisco[] = "Atraso [{$ea['unidade_sigla']}]: {$ea['descricao']} ({$ea['progresso_realizado']}%, prazo {$ea['data_fim']})";
            }
            foreach ($r['alertas_dinamicos']['repactuacoes_pendentes'] ?? [] as $rp) {
                $desviosRisco[] = "Repactuação [{$rp['unidade_sigla']}]: {$rp['entrega_descricao']} ({$rp['motivo']})";
            }
            if (!empty($desviosRisco)) {
                $desviosAtivos++;
            }

            if (empty($cgs)) {
                if ($r['status'] !== 'ENCERRADO') {
                    $riscosSemContingencia[] = [
                        'codigo' => $r['codigo'],
                        'titulo' => $r['titulo'],
                        'nivel_inerente' => $r['nivel_inerente_label'],
                        'relevancia' => $r['relevancia_label'],
                        'atuacao' => $r['atuacao_label'],
                        'responsaveis' => $r['responsaveis_siglas'] ?: '-',
                        'desvios_ativos' => count($desviosRisco),
                    ];
                }
            } else {
                $riscosCobertos[$r['id']] = true;
                foreach ($cgs as $cg) {
                    $st = $cg['status'] ?? 'PRONTO';
                    if ($st === 'PRONTO') {
                        $prontas++;
                    } elseif ($st === 'EM_ALERTA') {
                        $emAlerta++;
                    } elseif ($st === 'ACIONADO') {
                        $acionadas++;
                    } elseif ($st === 'EXECUTADO') {
                        $executadas++;
                    }

                    $uId = $cg['unidade_responsavel_id'] ?? $r['unidade_gestora_id'] ?? null;
                    $gestorExec = $uId ? ($gestoresPorUnidade[$uId] ?? 'Não designado') : 'Não definido';

                    $matrizAcionamento[] = [
                        'ordem_urgencia' => $ordemStatusCg[$st] ?? 5,
                        'ordem_nivel' => $ordemNivel[$r['nivel_inerente']] ?? 5,
                        'risco_codigo' => $r['codigo'],
                        'risco_titulo' => $r['titulo'],
                        'risco_nivel' => $r['nivel_inerente_label'],
                        'risco_status' => $r['status_label'],
                        'contingencia_titulo' => $cg['titulo'],
                        'gatilho' => $cg['gatilho'],
                        'acao_contingencial' => $cg['acao_contingencial'],
                        'unidade_sigla' => $cg['unidade_sigla'] ?: ($r['unidade_gestora_sigla'] ?: 'Transversal'),
                        'unidade_nome' => $cg['unidade_nome'] ?: ($r['unidade_gestora_nome'] ?: ''),
                        'gestor_executor' => $gestorExec,
                        'status' => $st,
                        'status_label' => $cg['status_label'],
                        'acionado_em' => $cg['acionado_em'] ?? null,
                        'observacao_acionamento' => $cg['observacao_acionamento'] ?? null,
                        'desvios_entrega' => $desviosRisco,
                    ];
                }
            }

            foreach ($r['incidentes'] ?? [] as $inc) {
                $historicoIncidentes[] = [
                    'risco_codigo' => $r['codigo'],
                    'risco_titulo' => $r['titulo'],
                    'data_ocorrencia' => $inc['data_ocorrencia'],
                    'origem' => $inc['origem'],
                    'contingencia_titulo' => $inc['contingencia_titulo'] ?: '-',
                    'descricao' => $inc['descricao'],
                    'impacto_real' => $inc['impacto_real'] ?: '-',
                    'registrado_por' => $inc['registrado_por_nome'] ?: '-',
                ];
            }
        }

        usort($matrizAcionamento, fn($a, $b) => [$a['ordem_urgencia'], $a['ordem_nivel'], $a['risco_codigo']] <=> [$b['ordem_urgencia'], $b['ordem_nivel'], $b['risco_codigo']]);

        return [
            'resumo' => [
                'total_contingencias' => count($matrizAcionamento),
                'riscos_cobertos' => count($riscosCobertos),
                'riscos_sem_contingencia' => count($riscosSemContingencia),
                'prontas' => $prontas,
                'em_alerta' => $emAlerta,
                'acionadas' => $acionadas,
                'executadas' => $executadas,
                'incidentes_registrados' => count($historicoIncidentes),
                'desvios_entrega_ativos' => $desviosAtivos,
            ],
            'matriz_acionamento' => $matrizAcionamento,
            'riscos_sem_contingencia' => $riscosSemContingencia,
            'historico_incidentes' => $historicoIncidentes,
        ];
    }
}
