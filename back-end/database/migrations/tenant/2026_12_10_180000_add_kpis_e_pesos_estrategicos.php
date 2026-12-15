<?php

declare(strict_types=1);

use App\V2\Planejamento\Kpi\KpiCalculoHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('planejamentos_objetivos')) {
            Schema::table('planejamentos_objetivos', function (Blueprint $table) {
                if (!Schema::hasColumn('planejamentos_objetivos', 'unidade_medida')) {
                    $table->string('unidade_medida', 40)->nullable()->comment('Unidade de medida do indicador (%, R$ milhões, qtd, dias, nota)');
                }
                if (!Schema::hasColumn('planejamentos_objetivos', 'polaridade')) {
                    $table->string('polaridade', 20)->default('MAIOR_MELHOR')->comment('Polaridade do KPI: MAIOR_MELHOR ou MENOR_MELHOR');
                }
                if (!Schema::hasColumn('planejamentos_objetivos', 'baseline')) {
                    $table->decimal('baseline', 15, 2)->nullable()->comment('Linha de base inicial do KPI');
                }
                if (!Schema::hasColumn('planejamentos_objetivos', 'meta_final')) {
                    $table->decimal('meta_final', 15, 2)->nullable()->comment('Meta final do ciclo para o KPI');
                }
                if (!Schema::hasColumn('planejamentos_objetivos', 'ano_meta_final')) {
                    $table->unsignedSmallInteger('ano_meta_final')->nullable()->comment('Ano alvo da meta final do KPI');
                }
                if (!Schema::hasColumn('planejamentos_objetivos', 'metas_anuais')) {
                    $table->json('metas_anuais')->nullable()->comment('Metas parciais por ano (ex: {"2026": 20, "2027": 40})');
                }
                if (!Schema::hasColumn('planejamentos_objetivos', 'valor_apurado')) {
                    $table->decimal('valor_apurado', 15, 2)->nullable()->comment('Último valor oficial apurado do KPI');
                }
                if (!Schema::hasColumn('planejamentos_objetivos', 'data_ultima_apuracao')) {
                    $table->date('data_ultima_apuracao')->nullable()->comment('Data de referência da última medição do KPI');
                }
                if (!Schema::hasColumn('planejamentos_objetivos', 'periodicidade')) {
                    $table->string('periodicidade', 20)->default('TRIMESTRAL')->comment('Periodicidade de medição: MENSAL, TRIMESTRAL, SEMESTRAL, ANUAL');
                }
                if (!Schema::hasColumn('planejamentos_objetivos', 'formula_calculo')) {
                    $table->text('formula_calculo')->nullable()->comment('Fórmula de cálculo e critério de apuração do KPI');
                }
                if (!Schema::hasColumn('planejamentos_objetivos', 'fonte_verificacao')) {
                    $table->string('fonte_verificacao', 255)->nullable()->comment('Sistema ou fonte oficial de verificação (SPA, SEI, SIGMA, SEFAZ)');
                }
            });
        }

        if (!Schema::hasTable('planejamentos_objetivos_medicoes')) {
            Schema::create('planejamentos_objetivos_medicoes', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('planejamento_objetivo_id');
                $table->uuid('usuario_id')->nullable();
                $table->date('data_referencia')->comment('Data de competência da medição');
                $table->decimal('valor_apurado', 15, 2)->comment('Valor apurado do KPI na competência');
                $table->text('observacao')->nullable()->comment('Justificativa ou nota metodológica da medição');
                $table->string('processo_sei', 60)->nullable()->comment('Número do processo/documento SEI comprobatório');
                $table->string('link_evidencia', 500)->nullable()->comment('Link HTTP(S) de evidência ou painel de origem');
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('planejamento_objetivo_id', 'fk_po_medicoes_objetivo')
                    ->references('id')->on('planejamentos_objetivos')
                    ->onDelete('cascade')->onUpdate('cascade');
                $table->foreign('usuario_id', 'fk_po_medicoes_usuario')
                    ->references('id')->on('usuarios')
                    ->onDelete('set null')->onUpdate('cascade');
                $table->index(['planejamento_objetivo_id', 'data_referencia'], 'idx_po_medicoes_obj_data');
            });
        }

        if (Schema::hasTable('planos_entregas_entregas_objetivos') && !Schema::hasColumn('planos_entregas_entregas_objetivos', 'peso')) {
            Schema::table('planos_entregas_entregas_objetivos', function (Blueprint $table) {
                $table->decimal('peso', 6, 2)->default(1.00)->comment('Peso da ação setorial no cálculo ponderado do KR/Objetivo');
            });
        }

        // Backfill inicial das fichas técnicas para KRs existentes sem definição de KPI
        if (Schema::hasTable('planejamentos_objetivos')) {
            $krs = DB::table('planejamentos_objetivos')
                ->whereNull('deleted_at')
                ->whereNotNull('objetivo_pai_id')
                ->whereNull('meta_final')
                ->get(['id', 'nome']);

            foreach ($krs as $kr) {
                $ficha = KpiCalculoHelper::inferirFichaInicialDoNome((string) $kr->nome);
                DB::table('planejamentos_objetivos')
                    ->where('id', $kr->id)
                    ->update([
                        'unidade_medida' => $ficha['unidade_medida'],
                        'polaridade' => $ficha['polaridade'],
                        'baseline' => $ficha['baseline'],
                        'meta_final' => $ficha['meta_final'],
                        'ano_meta_final' => $ficha['ano_meta_final'],
                        'metas_anuais' => json_encode($ficha['metas_anuais']),
                        'periodicidade' => $ficha['periodicidade'],
                    ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('planos_entregas_entregas_objetivos') && Schema::hasColumn('planos_entregas_entregas_objetivos', 'peso')) {
            Schema::table('planos_entregas_entregas_objetivos', function (Blueprint $table) {
                $table->dropColumn('peso');
            });
        }

        Schema::dropIfExists('planejamentos_objetivos_medicoes');

        if (Schema::hasTable('planejamentos_objetivos')) {
            Schema::table('planejamentos_objetivos', function (Blueprint $table) {
                $cols = [
                    'unidade_medida',
                    'polaridade',
                    'baseline',
                    'meta_final',
                    'ano_meta_final',
                    'metas_anuais',
                    'valor_apurado',
                    'data_ultima_apuracao',
                    'periodicidade',
                    'formula_calculo',
                    'fonte_verificacao',
                ];
                $existentes = array_values(array_filter($cols, fn ($c) => Schema::hasColumn('planejamentos_objetivos', $c)));
                if (!empty($existentes)) {
                    $table->dropColumn($existentes);
                }
            });
        }
    }
};
