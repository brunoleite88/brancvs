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
        if (!Schema::hasTable('riscos')) {
            Schema::create('riscos', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('codigo', 20)->index();
                $table->string('titulo', 255);
                $table->text('descricao_evento');
                $table->string('categoria', 40)->default('OPERACIONAL')->index();
                $table->string('origem_diagnostico', 20)->default('LIVRE');
                $table->text('origem_referencia_texto')->nullable();
                $table->uuid('planejamento_id')->nullable()->index();
                $table->uuid('unidade_gestora_id')->nullable()->index();
                $table->string('relevancia', 20)->default('MODERADA')->index();
                $table->string('necessidade_atuacao', 20)->default('MEDIA')->index();
                $table->unsignedTinyInteger('probabilidade')->default(3);
                $table->unsignedTinyInteger('impacto')->default(3);
                $table->string('nivel_inerente', 20)->default('MEDIO')->index();
                $table->string('nivel_residual', 20)->default('MEDIO');
                $table->string('status', 30)->default('IDENTIFICADO')->index();
                $table->date('proxima_revisao_em')->nullable();
                $table->string('numero_processo_sei', 60)->nullable();
                $table->uuid('responsavel_usuario_id')->nullable();
                $table->uuid('criado_por_id')->nullable();
                $table->uuid('atualizado_por_id')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('riscos_fatores')) {
            Schema::create('riscos_fatores', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('risco_id')->index();
                $table->string('tipo', 30)->default('OPERACIONAL');
                $table->string('titulo', 255);
                $table->text('descricao')->nullable();
                $table->string('peso_causal', 20)->default('MEDIO');
                $table->boolean('controlavel')->default(true);
                $table->unsignedInteger('ordem')->default(1);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('riscos_consequencias')) {
            Schema::create('riscos_consequencias', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('risco_id')->index();
                $table->string('titulo', 255);
                $table->text('descricao')->nullable();
                $table->string('dimensao', 30)->default('MISSAO');
                $table->string('severidade', 20)->default('MEDIA');
                $table->unsignedInteger('ordem')->default(1);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('riscos_medidas_avulsas')) {
            Schema::create('riscos_medidas_avulsas', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('risco_id')->index();
                $table->string('tipo_medida', 20)->default('ADOTADA')->index();
                $table->string('categoria', 120)->nullable();
                $table->string('titulo', 255);
                $table->text('descricao')->nullable();
                $table->string('prioridade', 20)->default('MEDIA');
                $table->string('status', 25)->default('EM_ANDAMENTO');
                $table->uuid('convertida_entrega_id')->nullable()->index();
                $table->unsignedInteger('ordem')->default(1);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('riscos_contingencias')) {
            Schema::create('riscos_contingencias', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('risco_id')->index();
                $table->string('titulo', 255);
                $table->text('gatilho');
                $table->text('acao_contingencial');
                $table->uuid('unidade_responsavel_id')->nullable()->index();
                $table->string('status', 25)->default('PRONTO')->index();
                $table->dateTime('acionado_em')->nullable();
                $table->text('observacao_acionamento')->nullable();
                $table->unsignedInteger('ordem')->default(1);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('riscos_revisoes')) {
            Schema::create('riscos_revisoes', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('risco_id')->index();
                $table->dateTime('data_revisao');
                $table->string('relevancia', 20);
                $table->string('necessidade_atuacao', 20);
                $table->unsignedTinyInteger('probabilidade')->default(3);
                $table->unsignedTinyInteger('impacto')->default(3);
                $table->string('nivel_inerente', 20);
                $table->string('nivel_residual', 20);
                $table->string('status_risco', 30);
                $table->text('parecer_ciclo')->nullable();
                $table->uuid('revisado_por_id')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('riscos_incidentes')) {
            Schema::create('riscos_incidentes', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('risco_id')->index();
                $table->uuid('contingencia_id')->nullable()->index();
                $table->uuid('plano_entrega_repactuacao_id')->nullable()->index();
                $table->string('origem', 30)->default('MANUAL');
                $table->date('data_ocorrencia');
                $table->text('descricao');
                $table->text('impacto_real')->nullable();
                $table->uuid('registrado_por_id')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('riscos_unidades')) {
            Schema::create('riscos_unidades', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('risco_id')->index();
                $table->uuid('unidade_id')->index();
                $table->string('papel', 25)->default('CORRESPONSAVEL');
                $table->timestamps();
                $table->softDeletes();
            });
        }

        // Pivôs de integração estratégica e tática (prontos para Fase 2)
        if (!Schema::hasTable('riscos_objetivos')) {
            Schema::create('riscos_objetivos', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('risco_id')->index();
                $table->uuid('planejamento_objetivo_id')->index();
                $table->string('tipo_vinculo', 25)->default('EXPOSICAO_KR');
                $table->text('observacao')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('riscos_entregas')) {
            Schema::create('riscos_entregas', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('risco_id')->index();
                $table->uuid('plano_entrega_entrega_id')->index();
                $table->string('papel', 25)->default('MEDIDA_ADOTADA');
                $table->string('categoria_medida', 120)->nullable();
                $table->text('observacao')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('riscos_projetos')) {
            Schema::create('riscos_projetos', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('risco_id')->index();
                $table->uuid('projeto_id')->index();
                $table->string('papel', 25)->default('ESTRUTURANTE');
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('riscos_processos')) {
            Schema::create('riscos_processos', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('risco_id')->index();
                $table->uuid('cadeia_valor_processo_id')->index();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        $this->registrarCapacidades();
    }

    public function down(): void
    {
        $codigos = [
            'MOD_RISCOS_CONTINGENCIA',
            'MOD_RISCOS_REVISAO',
            'MOD_RISCOS_EXCL',
            'MOD_RISCOS_EDT',
            'MOD_RISCOS_INCL',
            'MOD_RISCOS_CONS',
            'MOD_RISCOS',
        ];

        $ids = DB::table('tipos_capacidades')->whereIn('codigo', $codigos)->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('capacidades')->whereIn('tipo_capacidade_id', $ids)->delete();
            DB::table('tipos_capacidades')->whereIn('id', $ids)->delete();
        }

        foreach ([
            'riscos_processos',
            'riscos_projetos',
            'riscos_entregas',
            'riscos_objetivos',
            'riscos_unidades',
            'riscos_incidentes',
            'riscos_revisoes',
            'riscos_contingencias',
            'riscos_medidas_avulsas',
            'riscos_consequencias',
            'riscos_fatores',
            'riscos',
        ] as $tabela) {
            Schema::dropIfExists($tabela);
        }
    }

    private function registrarCapacidades(): void
    {
        $now = now();
        $rootExistente = DB::table('tipos_capacidades')->where('codigo', 'MOD_RISCOS')->first();
        $rootId = $rootExistente?->id ?? (string) Str::uuid();

        if (!$rootExistente) {
            DB::table('tipos_capacidades')->insert([
                'id' => $rootId,
                'codigo' => 'MOD_RISCOS',
                'descricao' => 'Módulo de Gestão de Riscos Institucionais',
                'grupo_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $definicoes = [
            'MOD_RISCOS' => [
                'descricao' => 'Módulo de Gestão de Riscos Institucionais',
                'niveis' => [0, 1, 2, 3, 5, 6, 7],
                'grupo_id' => null,
            ],
            'MOD_RISCOS_CONS' => [
                'descricao' => 'Permite consultar matriz, fichas Bow-Tie e relatórios de riscos institucionais',
                'niveis' => [0, 1, 2, 3, 5, 6, 7],
                'grupo_id' => $rootId,
            ],
            'MOD_RISCOS_INCL' => [
                'descricao' => 'Permite cadastrar novos riscos institucionais, fatores e contingências',
                'niveis' => [0, 1, 2, 3],
                'grupo_id' => $rootId,
            ],
            'MOD_RISCOS_EDT' => [
                'descricao' => 'Permite editar riscos institucionais, medidas adotadas e providências',
                'niveis' => [0, 1, 2, 3],
                'grupo_id' => $rootId,
            ],
            'MOD_RISCOS_REVISAO' => [
                'descricao' => 'Permite registrar reavaliações periódicas e reclassificações de riscos',
                'niveis' => [0, 1, 2, 3],
                'grupo_id' => $rootId,
            ],
            'MOD_RISCOS_CONTINGENCIA' => [
                'descricao' => 'Permite acionar contingências e registrar incidentes de riscos',
                'niveis' => [0, 1, 2, 3],
                'grupo_id' => $rootId,
            ],
            'MOD_RISCOS_EXCL' => [
                'descricao' => 'Permite excluir riscos institucionais',
                'niveis' => [0, 1, 2],
                'grupo_id' => $rootId,
            ],
        ];

        $perfisPorNivel = DB::table('perfis')
            ->whereNull('deleted_at')
            ->get(['id', 'nivel'])
            ->groupBy('nivel');

        foreach ($definicoes as $codigo => $cfg) {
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
