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
        if (!Schema::hasTable('pilares_bsc')) {
            Schema::create('pilares_bsc', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('codigo', 30)->nullable();
                $table->string('nome', 150);
                $table->unsignedSmallInteger('ordem')->default(1);
                $table->string('cor', 30)->default('#2D3744');
                $table->text('descricao')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        Schema::table('eixos_tematicos', function (Blueprint $table) {
            if (!Schema::hasColumn('eixos_tematicos', 'pilar_bsc_id')) {
                $table->uuid('pilar_bsc_id')->nullable()->after('descricao');
                $table->foreign('pilar_bsc_id', 'fk_eixos_tematicos_pilar_bsc')
                    ->references('id')
                    ->on('pilares_bsc')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('eixos_tematicos', 'ordem_bsc')) {
                $table->unsignedSmallInteger('ordem_bsc')->default(0)->after('pilar_bsc_id');
            }
        });

        // Popular os 4 pilares oficiais do BSC da PGE-MA se a tabela estiver vazia
        if (DB::table('pilares_bsc')->whereNull('deleted_at')->count() === 0) {
            $now = now();
            $pilares = [
                'BSC-1' => [
                    'id' => (string) Str::uuid(),
                    'codigo' => 'BSC-1',
                    'nome' => 'Sociedade e Resultados',
                    'ordem' => 1,
                    'cor' => '#2D3744',
                    'descricao' => 'Perspectiva de valor público entregue ao cidadão e ao Estado do Maranhão.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                'BSC-2' => [
                    'id' => (string) Str::uuid(),
                    'codigo' => 'BSC-2',
                    'nome' => 'Processos Internos',
                    'ordem' => 2,
                    'cor' => '#2D3744',
                    'descricao' => 'Eficiência processual, defesa estratégica e gestão administrativa.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                'BSC-3' => [
                    'id' => (string) Str::uuid(),
                    'codigo' => 'BSC-3',
                    'nome' => 'Governança e Orçamento',
                    'ordem' => 3,
                    'cor' => '#2D3744',
                    'descricao' => 'Ética, integridade, sustentabilidade e sustentabilidade orçamentária.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                'BSC-4' => [
                    'id' => (string) Str::uuid(),
                    'codigo' => 'BSC-4',
                    'nome' => 'Pessoas, Tecnologia e Inovação',
                    'ordem' => 4,
                    'cor' => '#2D3744',
                    'descricao' => 'Transformação digital, valorização profissional e desenvolvimento de pessoas.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ];

            DB::table('pilares_bsc')->insert(array_values($pilares));

            // Mapear os 9 eixos existentes aos 4 pilares + cores diversificadas aprovadas
            $mapaEixos = [
                1 => ['pilar' => 'BSC-1', 'ordem' => 1, 'cor' => '#7C1D25'],
                6 => ['pilar' => 'BSC-1', 'ordem' => 2, 'cor' => '#B44314'],
                4 => ['pilar' => 'BSC-1', 'ordem' => 3, 'cor' => '#6B21A8'],
                5 => ['pilar' => 'BSC-2', 'ordem' => 1, 'cor' => '#1D429B'],
                2 => ['pilar' => 'BSC-2', 'ordem' => 2, 'cor' => '#137A3A'],
                8 => ['pilar' => 'BSC-3', 'ordem' => 1, 'cor' => '#4D7C0F'],
                3 => ['pilar' => 'BSC-3', 'ordem' => 2, 'cor' => '#B45309'],
                7 => ['pilar' => 'BSC-4', 'ordem' => 1, 'cor' => '#0F6D85'],
                9 => ['pilar' => 'BSC-4', 'ordem' => 2, 'cor' => '#9D174D'],
            ];

            foreach ($mapaEixos as $num => $cfg) {
                DB::table('eixos_tematicos')
                    ->whereNull('deleted_at')
                    ->where(function ($q) use ($num) {
                        $q->where('nome', 'like', "Eixo Estratégico {$num} %")
                          ->orWhere('nome', 'like', "Eixo Estratégico {$num} –%")
                          ->orWhere('descricao', 'like', "%[E{$num}]%");
                    })
                    ->update([
                        'pilar_bsc_id' => $pilares[$cfg['pilar']]['id'],
                        'ordem_bsc' => $cfg['ordem'],
                        'cor' => $cfg['cor'],
                    ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('eixos_tematicos', function (Blueprint $table) {
            if (Schema::hasColumn('eixos_tematicos', 'pilar_bsc_id')) {
                $table->dropForeign('fk_eixos_tematicos_pilar_bsc');
                $table->dropColumn('pilar_bsc_id');
            }
            if (Schema::hasColumn('eixos_tematicos', 'ordem_bsc')) {
                $table->dropColumn('ordem_bsc');
            }
        });

        Schema::dropIfExists('pilares_bsc');
    }
};
