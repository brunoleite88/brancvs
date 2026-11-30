<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('planejamentos_janelas_elaboracao')) {
            Schema::create('planejamentos_janelas_elaboracao', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('planejamento_id')->index();
                $table->string('titulo', 150);
                $table->dateTime('data_inicio_elaboracao');
                $table->dateTime('data_fim_elaboracao');
                $table->dateTime('data_fim_validacao')->nullable();
                $table->dateTime('prazo_correcao_ressalvas')->nullable();
                $table->enum('status', ['RASCUNHO', 'ABERTA', 'EM_ANALISE', 'ENCERRADA'])->default('RASCUNHO')->index();
                $table->boolean('exige_validacao_comissao')->default(true);
                $table->boolean('permite_excecao')->default(false);
                $table->text('observacoes')->nullable();
                $table->uuid('criado_por_id')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasColumn('planos_entregas', 'janela_elaboracao_id')) {
            Schema::table('planos_entregas', function (Blueprint $table) {
                $table->uuid('janela_elaboracao_id')->nullable()->after('planejamento_id')->index();
            });
        }

        if (!Schema::hasColumn('planos_entregas_entregas', 'status_validacao')) {
            Schema::table('planos_entregas_entregas', function (Blueprint $table) {
                $table->enum('status_validacao', ['RASCUNHO', 'AGUARDANDO_VALIDACAO', 'APROVADA', 'DEVOLVIDA_RESSALVA', 'CORRIGIDA'])
                    ->default('RASCUNHO')
                    ->after('homologado')
                    ->index();
                $table->text('parecer_comissao')->nullable()->after('status_validacao');
                $table->decimal('impacto_score', 5, 2)->nullable()->after('parecer_comissao');
                $table->enum('impacto_classificacao', ['ALTO', 'MEDIO', 'BAIXO'])->nullable()->after('impacto_score');
                $table->uuid('validado_por_id')->nullable()->after('impacto_classificacao');
                $table->dateTime('validado_at')->nullable()->after('validado_por_id');
            });

            // Preserva integralmente os planos legado (sem janela) como já aprovados/homologados
            DB::statement("
                UPDATE planos_entregas_entregas pee
                INNER JOIN planos_entregas pe ON pe.id = pee.plano_entrega_id
                SET pee.status_validacao = 'APROVADA'
                WHERE pe.janela_elaboracao_id IS NULL
                  AND pe.status IN ('ATIVO', 'CONCLUIDO', 'AVALIADO')
            ");
        }

        if (!Schema::hasTable('planos_entregas_entregas_validacoes')) {
            Schema::create('planos_entregas_entregas_validacoes', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('plano_entrega_id');
                $table->uuid('plano_entrega_entrega_id');
                $table->uuid('janela_elaboracao_id')->nullable();
                $table->uuid('avaliador_id')->nullable();
                $table->enum('acao', ['SUBMETIDA', 'APROVADA', 'DEVOLVIDA_RESSALVA', 'REENVIADA']);
                $table->unsignedTinyInteger('criterio_alinhamento_estrategico')->nullable();
                $table->unsignedTinyInteger('criterio_relevancia_meta')->nullable();
                $table->unsignedTinyInteger('criterio_exequibilidade')->nullable();
                $table->unsignedTinyInteger('criterio_clareza_indicador')->nullable();
                $table->unsignedTinyInteger('criterio_abrangencia_transversal')->nullable();
                $table->decimal('score_impacto', 5, 2)->nullable();
                $table->enum('classificacao_impacto', ['ALTO', 'MEDIO', 'BAIXO'])->nullable();
                $table->text('parecer')->nullable();
                $table->text('ressalvas')->nullable();
                $table->text('resposta_unidade')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index('plano_entrega_id', 'idx_pee_val_plano');
                $table->index('plano_entrega_entrega_id', 'idx_pee_val_entrega');
                $table->index('janela_elaboracao_id', 'idx_pee_val_janela');
                $table->index('avaliador_id', 'idx_pee_val_avaliador');
                $table->index('acao', 'idx_pee_val_acao');
            });
        }

        $this->registrarPerfilECapacidades();
    }

    public function down(): void
    {
        $codigos = ['MOD_PLAN_JANELA_EDT', 'MOD_PENT_COMISSAO_CONS', 'MOD_PENT_COMISSAO_VALIDAR'];
        $capIds = DB::table('tipos_capacidades')->whereIn('codigo', $codigos)->pluck('id');
        if ($capIds->isNotEmpty()) {
            DB::table('capacidades')->whereIn('tipo_capacidade_id', $capIds)->delete();
            DB::table('tipos_capacidades')->whereIn('id', $capIds)->delete();
        }

        $perfilComissao = DB::table('perfis')->where('nivel', 4)->where('nome', 'Perfil Comissão de Planejamento')->first();
        if ($perfilComissao) {
            DB::table('capacidades')->where('perfil_id', $perfilComissao->id)->delete();
            DB::table('perfis')->where('id', $perfilComissao->id)->delete();
        }

        Schema::dropIfExists('planos_entregas_entregas_validacoes');

        if (Schema::hasColumn('planos_entregas_entregas', 'status_validacao')) {
            Schema::table('planos_entregas_entregas', function (Blueprint $table) {
                $table->dropColumn([
                    'status_validacao',
                    'parecer_comissao',
                    'impacto_score',
                    'impacto_classificacao',
                    'validado_por_id',
                    'validado_at',
                ]);
            });
        }

        if (Schema::hasColumn('planos_entregas', 'janela_elaboracao_id')) {
            Schema::table('planos_entregas', function (Blueprint $table) {
                $table->dropColumn('janela_elaboracao_id');
            });
        }

        Schema::dropIfExists('planejamentos_janelas_elaboracao');
    }

    private function registrarPerfilECapacidades(): void
    {
        $now = now();
        $modPlanInstId = DB::table('tipos_capacidades')->where('codigo', 'MOD_PLAN_INST')->value('id');
        $modPentId = DB::table('tipos_capacidades')->where('codigo', 'MOD_PENT')->value('id');

        // 1. Garante perfil dedicado nivel 4 (substituível para qualquer usuário)
        $perfilComissao = DB::table('perfis')->where('nivel', 4)->whereNull('deleted_at')->first();
        if (!$perfilComissao) {
            $perfilComissaoId = (string) Str::uuid();
            DB::table('perfis')->insert([
                'id' => $perfilComissaoId,
                'nivel' => 4,
                'nome' => 'Perfil Comissão de Planejamento',
                'descricao' => 'Membros da Comissão de Planejamento com atribuição transversal para análise de impacto, aprovação e devolução com ressalvas de ações setoriais',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $perfilComissaoId = $perfilComissao->id;
        }

        // Copia capacidades básicas de navegação/PGD do Participante + visão de gestão estratégica
        $perfilParticipanteId = DB::table('perfis')->where('nivel', 5)->whereNull('deleted_at')->value('id');
        $codigosBase = [];
        if ($perfilParticipanteId) {
            $codigosBase = DB::table('capacidades as c')
                ->join('tipos_capacidades as tc', 'tc.id', '=', 'c.tipo_capacidade_id')
                ->where('c.perfil_id', $perfilParticipanteId)
                ->whereNull('c.deleted_at')
                ->pluck('tc.codigo')
                ->toArray();
        }
        $codigosComissaoExtras = [
            'ACESSO',
            'CTXT_GEST',
            'MENU_GESTAO_ACESSO',
            'MOD_PLAN_INST',
            'MOD_PENT',
            'MOD_PROJ',
            'MOD_PROJ_CONS',
            'MOD_RELATORIOS',
            'MOD_RELATORIO_PE',
            'MOD_IND_GESTAO',
            'MOD_IND_ENTREGAS',
            'MOD_RISCOS',
            'MOD_RISCOS_CONS',
        ];
        $codigosBaseComissao = array_values(array_unique(array_merge($codigosBase, $codigosComissaoExtras)));
        $tiposBase = DB::table('tipos_capacidades')->whereIn('codigo', $codigosBaseComissao)->pluck('id');
        foreach ($tiposBase as $tipoCapId) {
            $exists = DB::table('capacidades')
                ->where('perfil_id', $perfilComissaoId)
                ->where('tipo_capacidade_id', $tipoCapId)
                ->whereNull('deleted_at')
                ->exists();
            if (!$exists) {
                DB::table('capacidades')->insert([
                    'id' => (string) Str::uuid(),
                    'perfil_id' => $perfilComissaoId,
                    'tipo_capacidade_id' => $tipoCapId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // 2. Novas capacidades específicas do fluxo de Elaboração e Comissão
        $novasCaps = [
            'MOD_PLAN_JANELA_EDT' => [
                'descricao' => 'Permite gerenciar janelas determinadas de elaboração e prazos do Planejamento Estratégico',
                'grupo_id' => $modPlanInstId,
                'niveis' => [0, 1, 2, 4],
            ],
            'MOD_PENT_COMISSAO_CONS' => [
                'descricao' => 'Permite à Comissão de Planejamento consultar ações setoriais submetidas de qualquer unidade',
                'grupo_id' => $modPentId,
                'niveis' => [0, 1, 2, 4],
            ],
            'MOD_PENT_COMISSAO_VALIDAR' => [
                'descricao' => 'Permite à Comissão de Planejamento analisar impacto objetivo, aprovar ou devolver com ressalvas entregas setoriais',
                'grupo_id' => $modPentId,
                'niveis' => [0, 1, 2, 4],
            ],
        ];

        $perfisPorNivel = DB::table('perfis')->whereNull('deleted_at')->get(['id', 'nivel'])->groupBy('nivel');

        foreach ($novasCaps as $codigo => $cfg) {
            $cap = DB::table('tipos_capacidades')->where('codigo', $codigo)->first();
            if (!$cap) {
                $capId = (string) Str::uuid();
                DB::table('tipos_capacidades')->insert([
                    'id' => $capId,
                    'codigo' => $codigo,
                    'descricao' => $cfg['descricao'],
                    'grupo_id' => $cfg['grupo_id'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $capId = $cap->id;
            }

            foreach ($cfg['niveis'] as $nivel) {
                foreach ($perfisPorNivel[$nivel] ?? [] as $perfil) {
                    $jaTem = DB::table('capacidades')
                        ->where('perfil_id', $perfil->id)
                        ->where('tipo_capacidade_id', $capId)
                        ->whereNull('deleted_at')
                        ->exists();

                    if (!$jaTem) {
                        DB::table('capacidades')->insert([
                            'id' => (string) Str::uuid(),
                            'perfil_id' => $perfil->id,
                            'tipo_capacidade_id' => $capId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }
        }
    }
};
