<?php

declare(strict_types=1);

namespace App\V2\GestaoRiscos;

use App\Enums\SequenceType;
use App\Exceptions\ServerException;
use App\Models\Usuario;
use App\Services\TenantSequenceService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GestaoRiscosService
{
    public function __construct(
        private readonly GestaoRiscosDataProvider $dataProvider,
    ) {}

    public function salvarRisco(?string $id, array $payload, Usuario $usuario): array
    {
        $db = DB::connection('tenant');
        $now = now();

        $riscoId = $db->transaction(function () use ($db, $id, $payload, $usuario, $now): string {
            $isUpdate = $id !== null;
            if ($isUpdate) {
                $existente = $db->table('riscos')->where('id', $id)->whereNull('deleted_at')->first();
                if ($existente === null) {
                    throw new ServerException('GestaoRiscos', 'Risco institucional não encontrado.');
                }
            }

            $codigo = strtoupper(trim((string) ($payload['codigo'] ?? '')));
            if ($codigo === '') {
                $codigo = $isUpdate ? (string) $existente->codigo : $this->gerarProximoCodigo($db);
            } else {
                $duplicado = $db->table('riscos')
                    ->where('codigo', $codigo)
                    ->whereNull('deleted_at')
                    ->when($isUpdate, fn($q) => $q->where('id', '!=', $id))
                    ->exists();
                if ($duplicado) {
                    throw new ServerException('GestaoRiscos', "Já existe um risco ativo cadastrado com o código {$codigo}.");
                }
            }

            $relevancia = (string) ($payload['relevancia'] ?? 'MODERADA');
            $atuacao = (string) ($payload['necessidade_atuacao'] ?? 'MEDIA');
            $probabilidade = max(1, min(5, (int) ($payload['probabilidade'] ?? 3)));
            $impacto = max(1, min(5, (int) ($payload['impacto'] ?? 3)));
            $nivelInerente = GestaoRiscosCatalogos::calcularNivelInerente($relevancia, $atuacao, $probabilidade, $impacto);
            $nivelResidual = trim((string) ($payload['nivel_residual'] ?? '')) ?: $nivelInerente;

            $dadosBase = [
                'codigo' => $codigo,
                'titulo' => trim((string) $payload['titulo']),
                'descricao_evento' => trim((string) $payload['descricao_evento']),
                'categoria' => (string) ($payload['categoria'] ?? 'OPERACIONAL'),
                'origem_diagnostico' => (string) ($payload['origem_diagnostico'] ?? 'LIVRE'),
                'origem_referencia_texto' => $this->nullableTrim($payload['origem_referencia_texto'] ?? null),
                'planejamento_id' => $this->nullableTrim($payload['planejamento_id'] ?? null),
                'unidade_gestora_id' => $this->nullableTrim($payload['unidade_gestora_id'] ?? null),
                'relevancia' => $relevancia,
                'necessidade_atuacao' => $atuacao,
                'probabilidade' => $probabilidade,
                'impacto' => $impacto,
                'nivel_inerente' => $nivelInerente,
                'nivel_residual' => $nivelResidual,
                'status' => (string) ($payload['status'] ?? 'IDENTIFICADO'),
                'proxima_revisao_em' => !empty($payload['proxima_revisao_em']) ? Carbon::parse((string) $payload['proxima_revisao_em'])->toDateString() : null,
                'numero_processo_sei' => $this->nullableTrim($payload['numero_processo_sei'] ?? null),
                'responsavel_usuario_id' => $this->nullableTrim($payload['responsavel_usuario_id'] ?? null),
                'atualizado_por_id' => $usuario->id,
                'updated_at' => $now,
            ];

            if ($isUpdate) {
                $db->table('riscos')->where('id', $id)->update($dadosBase);
                $targetId = $id;
            } else {
                $targetId = (string) Str::uuid();
                $db->table('riscos')->insert(array_merge($dadosBase, [
                    'id' => $targetId,
                    'criado_por_id' => $usuario->id,
                    'created_at' => $now,
                ]));

                $db->table('riscos_revisoes')->insert([
                    'id' => (string) Str::uuid(),
                    'risco_id' => $targetId,
                    'data_revisao' => $now,
                    'relevancia' => $relevancia,
                    'necessidade_atuacao' => $atuacao,
                    'probabilidade' => $probabilidade,
                    'impacto' => $impacto,
                    'nivel_inerente' => $nivelInerente,
                    'nivel_residual' => $nivelResidual,
                    'status_risco' => $dadosBase['status'],
                    'parecer_ciclo' => 'Classificação inicial no registro do risco.',
                    'revisado_por_id' => $usuario->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if (array_key_exists('fatores', $payload)) {
                $this->sincronizarFatores($db, $targetId, (array) $payload['fatores'], $now);
            }
            if (array_key_exists('consequencias', $payload)) {
                $this->sincronizarConsequencias($db, $targetId, (array) $payload['consequencias'], $now);
            }
            if (array_key_exists('medidas_adotadas', $payload) || array_key_exists('providencias_sugeridas', $payload)) {
                $this->sincronizarMedidas(
                    $db,
                    $targetId,
                    (array) ($payload['medidas_adotadas'] ?? []),
                    (array) ($payload['providencias_sugeridas'] ?? []),
                    array_key_exists('medidas_adotadas', $payload),
                    array_key_exists('providencias_sugeridas', $payload),
                    $now
                );
            }
            if (array_key_exists('contingencias', $payload)) {
                $this->sincronizarContingencias($db, $targetId, (array) $payload['contingencias'], $now);
            }
            if (array_key_exists('unidades', $payload)) {
                $this->sincronizarUnidades($db, $targetId, (array) $payload['unidades'], $dadosBase['unidade_gestora_id'], $now);
            }
            if (array_key_exists('objetivos', $payload)) {
                $this->sincronizarObjetivos($db, $targetId, (array) $payload['objetivos'], $now);
            }
            if (array_key_exists('entregas', $payload)) {
                $this->sincronizarEntregas($db, $targetId, (array) $payload['entregas'], $now);
            }
            if (array_key_exists('projetos', $payload)) {
                $this->sincronizarProjetos($db, $targetId, (array) $payload['projetos'], $now);
            }
            if (array_key_exists('processos', $payload)) {
                $this->sincronizarProcessos($db, $targetId, (array) $payload['processos'], $now);
            }

            return $targetId;
        });

        return $this->dataProvider->getRisco($riscoId) ?? [];
    }

    public function converterMedidaEmEntrega(string $medidaId, array $payload, Usuario $usuario): array
    {
        $db = DB::connection('tenant');
        $now = now();

        $riscoId = $db->transaction(function () use ($db, $medidaId, $payload, $usuario, $now): string {
            $medida = $db->table('riscos_medidas_avulsas')
                ->where('id', $medidaId)
                ->whereNull('deleted_at')
                ->first();

            if ($medida === null) {
                throw new ServerException('GestaoRiscos', 'Providência não encontrada.');
            }
            if (!empty($medida->convertida_entrega_id)) {
                throw new ServerException('GestaoRiscos', 'Esta providência já foi convertida em entrega setorial.');
            }

            $risco = $db->table('riscos')
                ->where('id', $medida->risco_id)
                ->whereNull('deleted_at')
                ->first();

            if ($risco === null) {
                throw new ServerException('GestaoRiscos', 'Risco vinculado não encontrado.');
            }

            $unidadeId = $this->nullableTrim($payload['unidade_id'] ?? $risco->unidade_gestora_id);
            if (!$unidadeId) {
                throw new ServerException('GestaoRiscos', 'Selecione a unidade responsável para receber a ação setorial.');
            }

            $unidade = $db->table('unidades')->where('id', $unidadeId)->whereNull('deleted_at')->first();
            if ($unidade === null) {
                throw new ServerException('GestaoRiscos', 'Unidade executora não encontrada.');
            }

            // Localiza Plano de Entrega ativo da unidade (preferencialmente do planejamento vinculado ao risco)
            $planoQuery = $db->table('planos_entregas')
                ->where('unidade_id', $unidadeId)
                ->whereNull('deleted_at')
                ->whereIn('status', ['ATIVO', 'HOMOLOGANDO', 'PLANEJANDO'])
                ->orderByRaw("CASE status WHEN 'ATIVO' THEN 1 WHEN 'HOMOLOGANDO' THEN 2 ELSE 3 END")
                ->orderByDesc('data_inicio');

            if (!empty($risco->planejamento_id)) {
                $planoDoCiclo = (clone $planoQuery)->where('planejamento_id', $risco->planejamento_id)->first();
                $planoEntrega = $planoDoCiclo ?? $planoQuery->first();
            } else {
                $planoEntrega = $planoQuery->first();
            }

            $dataInicio = !empty($payload['data_inicio'])
                ? Carbon::parse((string) $payload['data_inicio'])->startOfDay()
                : $now->copy()->startOfDay();
            $dataFim = !empty($payload['data_fim'])
                ? Carbon::parse((string) $payload['data_fim'])->endOfDay()
                : ($planoEntrega?->data_fim ? Carbon::parse($planoEntrega->data_fim) : $now->copy()->endOfYear());

            if ($planoEntrega === null) {
                $programa = $db->table('programas')->whereNull('deleted_at')->orderByDesc('data_inicio')->first();
                if ($programa === null) {
                    throw new ServerException('GestaoRiscos', 'Nenhum Programa de Gestão cadastrado para criar o Plano de Ação Setorial da unidade.');
                }

                $numero = app(TenantSequenceService::class)->nextNumber(SequenceType::PLANO_ENTREGA);
                $planoEntregaId = (string) Str::uuid();
                $db->table('planos_entregas')->insert([
                    'id' => $planoEntregaId,
                    'unidade_id' => $unidade->id,
                    'planejamento_id' => $risco->planejamento_id,
                    'numero' => $numero,
                    'nome' => "Plano de Ação Setorial - {$unidade->sigla}",
                    'data_inicio' => $dataInicio->format('Y-m-d H:i:s'),
                    'data_fim' => $dataFim->format('Y-m-d H:i:s'),
                    'status' => 'ATIVO',
                    'programa_id' => $programa->id,
                    'criacao_usuario_id' => $usuario->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $planoEntregaId = $planoEntrega->id;
            }

            $entregaCat = $db->table('entregas')
                ->whereNull('deleted_at')
                ->orderByRaw("CASE WHEN id = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa' THEN 0 ELSE 1 END")
                ->first();

            $tituloEntrega = mb_substr(trim((string) $medida->titulo), 0, 250);
            $descricaoEntrega = $this->nullableTrim($payload['descricao_entrega'] ?? $medida->descricao) ?? $tituloEntrega;
            $novaEntregaId = (string) Str::uuid();

            $etiquetas = [
                ['key' => 'risco', 'value' => $risco->codigo, 'color' => '#1351b4', 'icon' => 'bi bi-shield-exclamation'],
            ];
            if (!empty($medida->categoria)) {
                $etiquetas[] = ['key' => 'frente', 'value' => $medida->categoria, 'color' => '#475569', 'icon' => 'bi bi-tag'];
            }

            $db->table('planos_entregas_entregas')->insert([
                'id' => $novaEntregaId,
                'plano_entrega_id' => $planoEntregaId,
                'descricao' => $tituloEntrega,
                'unidade_id' => $unidade->id,
                'entrega_id' => $entregaCat?->id,
                'descricao_entrega' => $descricaoEntrega,
                'descricao_meta' => "Medida preventiva/mitigadora derivada do risco {$risco->codigo}",
                'destinatario' => 'PGE-MA e Unidades Envolvidas',
                'meta' => json_encode(['quantitativo' => 100], JSON_UNESCAPED_UNICODE),
                'realizado' => json_encode(['quantitativo' => 0], JSON_UNESCAPED_UNICODE),
                'progresso_esperado' => 100.00,
                'progresso_realizado' => 0.00,
                'homologado' => 1,
                'data_inicio' => $dataInicio->format('Y-m-d H:i:s'),
                'data_fim' => $dataFim->format('Y-m-d H:i:s'),
                'etiquetas' => json_encode($etiquetas, JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // Propaga os KRs/Objetivos já vinculados ao risco para a nova entrega setorial
            $objetivosDoRisco = $db->table('riscos_objetivos')
                ->where('risco_id', $risco->id)
                ->whereNull('deleted_at')
                ->pluck('planejamento_objetivo_id')
                ->unique()
                ->all();

            foreach ($objetivosDoRisco as $objId) {
                $db->table('planos_entregas_entregas_objetivos')->insert([
                    'id' => (string) Str::uuid(),
                    'entrega_id' => $novaEntregaId,
                    'planejamento_objetivo_id' => $objId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $db->table('riscos_medidas_avulsas')->where('id', $medidaId)->update([
                'status' => 'CONVERTIDA',
                'convertida_entrega_id' => $novaEntregaId,
                'updated_at' => $now,
            ]);

            $db->table('riscos_entregas')->insert([
                'id' => (string) Str::uuid(),
                'risco_id' => $risco->id,
                'plano_entrega_entrega_id' => $novaEntregaId,
                'papel' => 'ACAO_PLANEJADA',
                'categoria_medida' => $medida->categoria,
                'observacao' => 'Convertida de providência sugerida na Gestão de Riscos.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($risco->status === 'IDENTIFICADO') {
                $db->table('riscos')->where('id', $risco->id)->update([
                    'status' => 'EM_TRATAMENTO',
                    'atualizado_por_id' => $usuario->id,
                    'updated_at' => $now,
                ]);
            }

            return $risco->id;
        });

        return $this->dataProvider->getRisco($riscoId) ?? [];
    }

    public function excluirRisco(string $id): void
    {
        $db = DB::connection('tenant');
        $now = now();

        $db->transaction(function () use ($db, $id, $now): void {
            $existe = $db->table('riscos')->where('id', $id)->whereNull('deleted_at')->exists();
            if (!$existe) {
                throw new ServerException('GestaoRiscos', 'Risco institucional não encontrado.');
            }

            foreach ([
                'riscos_fatores',
                'riscos_consequencias',
                'riscos_medidas_avulsas',
                'riscos_contingencias',
                'riscos_revisoes',
                'riscos_incidentes',
                'riscos_unidades',
                'riscos_objetivos',
                'riscos_entregas',
                'riscos_projetos',
                'riscos_processos',
            ] as $tabela) {
                $db->table($tabela)->where('risco_id', $id)->whereNull('deleted_at')->update(['deleted_at' => $now]);
            }

            $db->table('riscos')->where('id', $id)->update(['deleted_at' => $now]);
        });
    }

    public function registrarRevisao(string $riscoId, array $payload, Usuario $usuario): array
    {
        $db = DB::connection('tenant');
        $now = now();

        $db->transaction(function () use ($db, $riscoId, $payload, $usuario, $now): void {
            $risco = $db->table('riscos')->where('id', $riscoId)->whereNull('deleted_at')->first();
            if ($risco === null) {
                throw new ServerException('GestaoRiscos', 'Risco institucional não encontrado.');
            }

            $relevancia = (string) ($payload['relevancia'] ?? $risco->relevancia);
            $atuacao = (string) ($payload['necessidade_atuacao'] ?? $risco->necessidade_atuacao);
            $probabilidade = max(1, min(5, (int) ($payload['probabilidade'] ?? $risco->probabilidade)));
            $impacto = max(1, min(5, (int) ($payload['impacto'] ?? $risco->impacto)));
            $nivelInerente = GestaoRiscosCatalogos::calcularNivelInerente($relevancia, $atuacao, $probabilidade, $impacto);
            $nivelResidual = trim((string) ($payload['nivel_residual'] ?? '')) ?: $nivelInerente;
            $status = (string) ($payload['status_risco'] ?? $risco->status);

            $db->table('riscos')->where('id', $riscoId)->update([
                'relevancia' => $relevancia,
                'necessidade_atuacao' => $atuacao,
                'probabilidade' => $probabilidade,
                'impacto' => $impacto,
                'nivel_inerente' => $nivelInerente,
                'nivel_residual' => $nivelResidual,
                'status' => $status,
                'proxima_revisao_em' => !empty($payload['proxima_revisao_em'])
                    ? Carbon::parse((string) $payload['proxima_revisao_em'])->toDateString()
                    : $risco->proxima_revisao_em,
                'atualizado_por_id' => $usuario->id,
                'updated_at' => $now,
            ]);

            $db->table('riscos_revisoes')->insert([
                'id' => (string) Str::uuid(),
                'risco_id' => $riscoId,
                'data_revisao' => $now,
                'relevancia' => $relevancia,
                'necessidade_atuacao' => $atuacao,
                'probabilidade' => $probabilidade,
                'impacto' => $impacto,
                'nivel_inerente' => $nivelInerente,
                'nivel_residual' => $nivelResidual,
                'status_risco' => $status,
                'parecer_ciclo' => $this->nullableTrim($payload['parecer_ciclo'] ?? null),
                'revisado_por_id' => $usuario->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        return $this->dataProvider->getRisco($riscoId) ?? [];
    }

    public function atualizarContingenciaStatus(string $riscoId, string $contingenciaId, array $payload, Usuario $usuario): array
    {
        $db = DB::connection('tenant');
        $now = now();

        $db->transaction(function () use ($db, $riscoId, $contingenciaId, $payload, $usuario, $now): void {
            $cg = $db->table('riscos_contingencias')
                ->where('id', $contingenciaId)
                ->where('risco_id', $riscoId)
                ->whereNull('deleted_at')
                ->first();

            if ($cg === null) {
                throw new ServerException('GestaoRiscos', 'Plano de contingência não encontrado.');
            }

            $novoStatus = (string) $payload['status'];
            $obs = $this->nullableTrim($payload['observacao_acionamento'] ?? null);

            $update = [
                'status' => $novoStatus,
                'observacao_acionamento' => $obs ?? $cg->observacao_acionamento,
                'updated_at' => $now,
            ];
            if ($novoStatus === 'ACIONADO' && empty($cg->acionado_em)) {
                $update['acionado_em'] = $now;
            }
            $db->table('riscos_contingencias')->where('id', $contingenciaId)->update($update);

            if ($novoStatus === 'ACIONADO') {
                $db->table('riscos')->where('id', $riscoId)->update([
                    'status' => 'CONTINGENCIA_ACIONADA',
                    'atualizado_por_id' => $usuario->id,
                    'updated_at' => $now,
                ]);

                $db->table('riscos_incidentes')->insert([
                    'id' => (string) Str::uuid(),
                    'risco_id' => $riscoId,
                    'contingencia_id' => $contingenciaId,
                    'origem' => 'MANUAL',
                    'data_ocorrencia' => $now->toDateString(),
                    'descricao' => "Acionamento da contingência: {$cg->titulo}",
                    'impacto_real' => $obs,
                    'registrado_por_id' => $usuario->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        return $this->dataProvider->getRisco($riscoId) ?? [];
    }

    public function registrarIncidente(string $riscoId, array $payload, Usuario $usuario): array
    {
        $db = DB::connection('tenant');
        $now = now();

        $existe = $db->table('riscos')->where('id', $riscoId)->whereNull('deleted_at')->exists();
        if (!$existe) {
            throw new ServerException('GestaoRiscos', 'Risco institucional não encontrado.');
        }

        $db->table('riscos_incidentes')->insert([
            'id' => (string) Str::uuid(),
            'risco_id' => $riscoId,
            'contingencia_id' => $this->nullableTrim($payload['contingencia_id'] ?? null),
            'origem' => (string) ($payload['origem'] ?? 'MANUAL'),
            'data_ocorrencia' => Carbon::parse((string) $payload['data_ocorrencia'])->toDateString(),
            'descricao' => trim((string) $payload['descricao']),
            'impacto_real' => $this->nullableTrim($payload['impacto_real'] ?? null),
            'registrado_por_id' => $usuario->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->dataProvider->getRisco($riscoId) ?? [];
    }

    public function sincronizarAlertasDinamicos(Usuario $usuario): array
    {
        $db = DB::connection('tenant');
        $now = now();
        $hoje = Carbon::today();

        return $db->transaction(function () use ($db, $usuario, $now, $hoje): array {
            $vinculos = $db->table('riscos_entregas as re')
                ->join('riscos as r', 'r.id', '=', 're.risco_id')
                ->join('planos_entregas_entregas as pee', 'pee.id', '=', 're.plano_entrega_entrega_id')
                ->join('planos_entregas as pe', 'pe.id', '=', 'pee.plano_entrega_id')
                ->join('unidades as u', 'u.id', '=', 'pe.unidade_id')
                ->whereNull('re.deleted_at')
                ->whereNull('r.deleted_at')
                ->whereNull('pee.deleted_at')
                ->whereNull('pe.deleted_at')
                ->where('r.status', '!=', 'ENCERRADO')
                ->get([
                    'r.id as risco_id',
                    'r.codigo as risco_codigo',
                    'pee.id as entrega_id',
                    'pee.descricao as entrega_descricao',
                    'pee.progresso_realizado',
                    'pee.data_fim',
                    'u.sigla as unidade_sigla',
                ]);

            if ($vinculos->isEmpty()) {
                return [
                    'incidentes_gerados' => 0,
                    'contingencias_alertadas' => 0,
                    'riscos_afetados' => 0,
                ];
            }

            $entregaIds = $vinculos->pluck('entrega_id')->unique()->values()->all();
            $repactsPendentes = $db->table('planos_entregas_repactuacoes')
                ->whereNull('deleted_at')
                ->whereIn('plano_entrega_entrega_id', $entregaIds)
                ->where('status', 'PENDENTE')
                ->get(['id', 'plano_entrega_entrega_id', 'tipo', 'motivo', 'data_nova']);

            $repactsPorEntrega = [];
            foreach ($repactsPendentes as $rp) {
                $repactsPorEntrega[$rp->plano_entrega_entrega_id][] = $rp;
            }

            $gerados = 0;
            $contingenciasAlertadas = 0;
            $riscosAfetados = [];

            foreach ($vinculos as $v) {
                $riscoDisparou = false;

                // 1. Alertas por repactuação pendente (idempotente por risco_id + plano_entrega_repactuacao_id)
                foreach ($repactsPorEntrega[$v->entrega_id] ?? [] as $rp) {
                    $jaRegistrado = $db->table('riscos_incidentes')
                        ->where('risco_id', $v->risco_id)
                        ->where('plano_entrega_repactuacao_id', $rp->id)
                        ->whereNull('deleted_at')
                        ->exists();

                    if (!$jaRegistrado) {
                        $dataNovaTexto = $rp->data_nova ? (' | Nova data solicitada: ' . Carbon::parse($rp->data_nova)->format('d/m/Y')) : '';
                        $db->table('riscos_incidentes')->insert([
                            'id' => (string) Str::uuid(),
                            'risco_id' => $v->risco_id,
                            'plano_entrega_repactuacao_id' => $rp->id,
                            'origem' => 'REPACTUACAO',
                            'data_ocorrencia' => $hoje->toDateString(),
                            'descricao' => "Pedido de repactuação ({$rp->tipo}) em entrega setorial ({$v->unidade_sigla}): {$v->entrega_descricao}",
                            'impacto_real' => trim((string) ($rp->motivo ?? '')) . $dataNovaTexto,
                            'registrado_por_id' => $usuario->id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        $gerados++;
                        $riscoDisparou = true;
                    }
                }

                // 2. Alertas por atraso vencido na entrega setorial (idempotente na janela de 7 dias por referência)
                $realizado = round((float) ($v->progresso_realizado ?? 0), 1);
                $atrasada = $realizado < 100.0 && !empty($v->data_fim) && Carbon::parse($v->data_fim)->lt($hoje);
                if ($atrasada) {
                    $refTag = "[ref:{$v->entrega_id}]";
                    $atrasoRecente = $db->table('riscos_incidentes')
                        ->where('risco_id', $v->risco_id)
                        ->where('origem', 'ATRASO_ENTREGA')
                        ->whereNull('deleted_at')
                        ->where('data_ocorrencia', '>=', $hoje->copy()->subDays(7)->toDateString())
                        ->where('impacto_real', 'like', "%{$refTag}%")
                        ->exists();

                    if (!$atrasoRecente) {
                        $dtFimBr = Carbon::parse($v->data_fim)->format('d/m/Y');
                        $db->table('riscos_incidentes')->insert([
                            'id' => (string) Str::uuid(),
                            'risco_id' => $v->risco_id,
                            'origem' => 'ATRASO_ENTREGA',
                            'data_ocorrencia' => $hoje->toDateString(),
                            'descricao' => "Entrega setorial vencida em {$dtFimBr} ({$v->unidade_sigla}): {$v->entrega_descricao}",
                            'impacto_real' => "Execução atual em {$realizado}% após prazo final. {$refTag}",
                            'registrado_por_id' => $usuario->id,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        $gerados++;
                        $riscoDisparou = true;
                    }
                }

                if ($riscoDisparou) {
                    $riscosAfetados[$v->risco_id] = true;
                    $atualizadas = $db->table('riscos_contingencias')
                        ->where('risco_id', $v->risco_id)
                        ->where('status', 'PRONTO')
                        ->whereNull('deleted_at')
                        ->update([
                            'status' => 'EM_ALERTA',
                            'observacao_acionamento' => "Sinalização automática por desvio/repactuação na entrega vinculada ({$v->unidade_sigla}).",
                            'updated_at' => $now,
                        ]);
                    $contingenciasAlertadas += $atualizadas;
                }
            }

            return [
                'incidentes_gerados' => $gerados,
                'contingencias_alertadas' => $contingenciasAlertadas,
                'riscos_afetados' => count($riscosAfetados),
            ];
        });
    }

    private function sincronizarFatores($db, string $riscoId, array $items, $now): void
    {
        $mantidos = [];
        foreach (array_values($items) as $idx => $item) {
            $titulo = trim((string) ($item['titulo'] ?? ''));
            if ($titulo === '') {
                continue;
            }
            $row = [
                'tipo' => (string) ($item['tipo'] ?? 'OPERACIONAL'),
                'titulo' => $titulo,
                'descricao' => $this->nullableTrim($item['descricao'] ?? null),
                'peso_causal' => (string) ($item['peso_causal'] ?? 'MEDIO'),
                'controlavel' => array_key_exists('controlavel', $item) ? (bool) $item['controlavel'] : true,
                'ordem' => $idx + 1,
                'updated_at' => $now,
                'deleted_at' => null,
            ];
            $itemId = $this->nullableTrim($item['id'] ?? null);
            if ($itemId && $db->table('riscos_fatores')->where('id', $itemId)->where('risco_id', $riscoId)->exists()) {
                $db->table('riscos_fatores')->where('id', $itemId)->update($row);
                $mantidos[] = $itemId;
            } else {
                $newId = (string) Str::uuid();
                $db->table('riscos_fatores')->insert(array_merge($row, [
                    'id' => $newId,
                    'risco_id' => $riscoId,
                    'created_at' => $now,
                ]));
                $mantidos[] = $newId;
            }
        }

        $q = $db->table('riscos_fatores')->where('risco_id', $riscoId)->whereNull('deleted_at');
        if (!empty($mantidos)) {
            $q->whereNotIn('id', $mantidos);
        }
        $q->update(['deleted_at' => $now]);
    }

    private function sincronizarConsequencias($db, string $riscoId, array $items, $now): void
    {
        $mantidos = [];
        foreach (array_values($items) as $idx => $item) {
            $titulo = trim((string) ($item['titulo'] ?? ''));
            if ($titulo === '') {
                continue;
            }
            $row = [
                'titulo' => $titulo,
                'descricao' => $this->nullableTrim($item['descricao'] ?? null),
                'dimensao' => (string) ($item['dimensao'] ?? 'MISSAO'),
                'severidade' => (string) ($item['severidade'] ?? 'MEDIA'),
                'ordem' => $idx + 1,
                'updated_at' => $now,
                'deleted_at' => null,
            ];
            $itemId = $this->nullableTrim($item['id'] ?? null);
            if ($itemId && $db->table('riscos_consequencias')->where('id', $itemId)->where('risco_id', $riscoId)->exists()) {
                $db->table('riscos_consequencias')->where('id', $itemId)->update($row);
                $mantidos[] = $itemId;
            } else {
                $newId = (string) Str::uuid();
                $db->table('riscos_consequencias')->insert(array_merge($row, [
                    'id' => $newId,
                    'risco_id' => $riscoId,
                    'created_at' => $now,
                ]));
                $mantidos[] = $newId;
            }
        }

        $q = $db->table('riscos_consequencias')->where('risco_id', $riscoId)->whereNull('deleted_at');
        if (!empty($mantidos)) {
            $q->whereNotIn('id', $mantidos);
        }
        $q->update(['deleted_at' => $now]);
    }

    private function sincronizarMedidas(
        $db,
        string $riscoId,
        array $adotadas,
        array $sugeridas,
        bool $syncAdotadas,
        bool $syncSugeridas,
        $now
    ): void {
        $grupos = [];
        if ($syncAdotadas) {
            $grupos['ADOTADA'] = $adotadas;
        }
        if ($syncSugeridas) {
            $grupos['SUGERIDA'] = $sugeridas;
        }

        foreach ($grupos as $tipoMedida => $items) {
            $mantidos = [];
            foreach (array_values($items) as $idx => $item) {
                $titulo = trim((string) ($item['titulo'] ?? ''));
                if ($titulo === '') {
                    continue;
                }
                $row = [
                    'tipo_medida' => $tipoMedida,
                    'categoria' => $this->nullableTrim($item['categoria'] ?? null),
                    'titulo' => $titulo,
                    'descricao' => $this->nullableTrim($item['descricao'] ?? null),
                    'prioridade' => (string) ($item['prioridade'] ?? 'MEDIA'),
                    'status' => (string) ($item['status'] ?? ($tipoMedida === 'ADOTADA' ? 'EM_ANDAMENTO' : 'PLANEJADA')),
                    'ordem' => $idx + 1,
                    'updated_at' => $now,
                    'deleted_at' => null,
                ];
                $itemId = $this->nullableTrim($item['id'] ?? null);
                if ($itemId && $db->table('riscos_medidas_avulsas')->where('id', $itemId)->where('risco_id', $riscoId)->exists()) {
                    $db->table('riscos_medidas_avulsas')->where('id', $itemId)->update($row);
                    $mantidos[] = $itemId;
                } else {
                    $newId = (string) Str::uuid();
                    $db->table('riscos_medidas_avulsas')->insert(array_merge($row, [
                        'id' => $newId,
                        'risco_id' => $riscoId,
                        'created_at' => $now,
                    ]));
                    $mantidos[] = $newId;
                }
            }

            $q = $db->table('riscos_medidas_avulsas')
                ->where('risco_id', $riscoId)
                ->where('tipo_medida', $tipoMedida)
                ->whereNull('deleted_at');
            if (!empty($mantidos)) {
                $q->whereNotIn('id', $mantidos);
            }
            $q->update(['deleted_at' => $now]);
        }
    }

    private function sincronizarContingencias($db, string $riscoId, array $items, $now): void
    {
        $mantidos = [];
        foreach (array_values($items) as $idx => $item) {
            $titulo = trim((string) ($item['titulo'] ?? ''));
            $gatilho = trim((string) ($item['gatilho'] ?? ''));
            $acao = trim((string) ($item['acao_contingencial'] ?? ''));
            if ($titulo === '' || $gatilho === '' || $acao === '') {
                continue;
            }
            $status = (string) ($item['status'] ?? 'PRONTO');
            $row = [
                'titulo' => $titulo,
                'gatilho' => $gatilho,
                'acao_contingencial' => $acao,
                'unidade_responsavel_id' => $this->nullableTrim($item['unidade_responsavel_id'] ?? null),
                'status' => $status,
                'observacao_acionamento' => $this->nullableTrim($item['observacao_acionamento'] ?? null),
                'ordem' => $idx + 1,
                'updated_at' => $now,
                'deleted_at' => null,
            ];
            $itemId = $this->nullableTrim($item['id'] ?? null);
            if ($itemId && $db->table('riscos_contingencias')->where('id', $itemId)->where('risco_id', $riscoId)->exists()) {
                if ($status === 'ACIONADO') {
                    $atual = $db->table('riscos_contingencias')->where('id', $itemId)->value('acionado_em');
                    if (empty($atual)) {
                        $row['acionado_em'] = $now;
                    }
                }
                $db->table('riscos_contingencias')->where('id', $itemId)->update($row);
                $mantidos[] = $itemId;
            } else {
                $newId = (string) Str::uuid();
                if ($status === 'ACIONADO') {
                    $row['acionado_em'] = $now;
                }
                $db->table('riscos_contingencias')->insert(array_merge($row, [
                    'id' => $newId,
                    'risco_id' => $riscoId,
                    'created_at' => $now,
                ]));
                $mantidos[] = $newId;
            }
        }

        $q = $db->table('riscos_contingencias')->where('risco_id', $riscoId)->whereNull('deleted_at');
        if (!empty($mantidos)) {
            $q->whereNotIn('id', $mantidos);
        }
        $q->update(['deleted_at' => $now]);
    }

    private function sincronizarUnidades($db, string $riscoId, array $items, ?string $unidadeGestoraId, $now): void
    {
        $db->table('riscos_unidades')->where('risco_id', $riscoId)->whereNull('deleted_at')->update(['deleted_at' => $now]);

        $vistos = [];
        if ($unidadeGestoraId) {
            $vistos[$unidadeGestoraId . '|DONO'] = [
                'unidade_id' => $unidadeGestoraId,
                'papel' => 'DONO',
            ];
        }

        foreach ($items as $item) {
            $uId = $this->nullableTrim($item['unidade_id'] ?? null);
            $papel = (string) ($item['papel'] ?? 'CORRESPONSAVEL');
            if (!$uId) {
                continue;
            }
            $vistos["{$uId}|{$papel}"] = [
                'unidade_id' => $uId,
                'papel' => $papel,
            ];
        }

        foreach ($vistos as $v) {
            $db->table('riscos_unidades')->insert([
                'id' => (string) Str::uuid(),
                'risco_id' => $riscoId,
                'unidade_id' => $v['unidade_id'],
                'papel' => $v['papel'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function sincronizarObjetivos($db, string $riscoId, array $items, $now): void
    {
        $db->table('riscos_objetivos')->where('risco_id', $riscoId)->whereNull('deleted_at')->update(['deleted_at' => $now]);

        $vistos = [];
        foreach ($items as $item) {
            $objId = $this->nullableTrim($item['planejamento_objetivo_id'] ?? null);
            if (!$objId || isset($vistos[$objId])) {
                continue;
            }
            $vistos[$objId] = true;
            $db->table('riscos_objetivos')->insert([
                'id' => (string) Str::uuid(),
                'risco_id' => $riscoId,
                'planejamento_objetivo_id' => $objId,
                'tipo_vinculo' => (string) ($item['tipo_vinculo'] ?? 'EXPOSICAO_KR'),
                'observacao' => $this->nullableTrim($item['observacao'] ?? null),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function sincronizarEntregas($db, string $riscoId, array $items, $now): void
    {
        $db->table('riscos_entregas')->where('risco_id', $riscoId)->whereNull('deleted_at')->update(['deleted_at' => $now]);

        $vistos = [];
        foreach ($items as $item) {
            $entregaId = $this->nullableTrim($item['plano_entrega_entrega_id'] ?? null);
            if (!$entregaId || isset($vistos[$entregaId])) {
                continue;
            }
            $vistos[$entregaId] = true;
            $db->table('riscos_entregas')->insert([
                'id' => (string) Str::uuid(),
                'risco_id' => $riscoId,
                'plano_entrega_entrega_id' => $entregaId,
                'papel' => (string) ($item['papel'] ?? 'MEDIDA_ADOTADA'),
                'categoria_medida' => $this->nullableTrim($item['categoria_medida'] ?? null),
                'observacao' => $this->nullableTrim($item['observacao'] ?? null),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function sincronizarProjetos($db, string $riscoId, array $items, $now): void
    {
        $db->table('riscos_projetos')->where('risco_id', $riscoId)->whereNull('deleted_at')->update(['deleted_at' => $now]);

        $vistos = [];
        foreach ($items as $item) {
            $projId = $this->nullableTrim($item['projeto_id'] ?? null);
            if (!$projId || isset($vistos[$projId])) {
                continue;
            }
            $vistos[$projId] = true;
            $db->table('riscos_projetos')->insert([
                'id' => (string) Str::uuid(),
                'risco_id' => $riscoId,
                'projeto_id' => $projId,
                'papel' => (string) ($item['papel'] ?? 'ESTRUTURANTE'),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function sincronizarProcessos($db, string $riscoId, array $items, $now): void
    {
        $db->table('riscos_processos')->where('risco_id', $riscoId)->whereNull('deleted_at')->update(['deleted_at' => $now]);

        $vistos = [];
        foreach ($items as $item) {
            $procId = $this->nullableTrim($item['cadeia_valor_processo_id'] ?? null);
            if (!$procId || isset($vistos[$procId])) {
                continue;
            }
            $vistos[$procId] = true;
            $db->table('riscos_processos')->insert([
                'id' => (string) Str::uuid(),
                'risco_id' => $riscoId,
                'cadeia_valor_processo_id' => $procId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function gerarProximoCodigo($db): string
    {
        $codigos = $db->table('riscos')->pluck('codigo');
        $max = 0;
        foreach ($codigos as $c) {
            if (preg_match('/^R-(\d+)$/i', (string) $c, $m)) {
                $num = (int) $m[1];
                if ($num > $max) {
                    $max = $num;
                }
            }
        }
        return sprintf('R-%02d', $max + 1);
    }

    private function nullableTrim(mixed $v): ?string
    {
        $s = trim((string) ($v ?? ''));
        return $s === '' ? null : $s;
    }
}
