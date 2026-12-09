<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('perfis') || !Schema::hasTable('tipos_capacidades') || !Schema::hasTable('capacidades')) {
            return;
        }

        $now = now();
        $modPainelGerId = DB::table('tipos_capacidades')
            ->where('codigo', 'MOD_PAINEL_GER')
            ->whereNull('deleted_at')
            ->value('id');

        if ($modPainelGerId) {
            // Remove MOD_PAINEL_GER dos perfis operacionais (Participante=5 e Colaborador=6).
            $perfisRemover = DB::table('perfis')
                ->whereIn('nivel', [5, 6])
                ->whereNull('deleted_at')
                ->pluck('id');

            if ($perfisRemover->isNotEmpty()) {
                DB::table('capacidades')
                    ->whereIn('perfil_id', $perfisRemover)
                    ->where('tipo_capacidade_id', $modPainelGerId)
                    ->whereNull('deleted_at')
                    ->update(['deleted_at' => $now, 'updated_at' => $now]);
            }

            // Garante MOD_PAINEL_GER no Perfil Comissão de Planejamento (nível 4).
            $perfilCpId = DB::table('perfis')
                ->where('nivel', 4)
                ->whereNull('deleted_at')
                ->value('id');

            if ($perfilCpId) {
                $jaTem = DB::table('capacidades')
                    ->where('perfil_id', $perfilCpId)
                    ->where('tipo_capacidade_id', $modPainelGerId)
                    ->whereNull('deleted_at')
                    ->exists();

                if (!$jaTem) {
                    DB::table('capacidades')->insert([
                        'id' => (string) Str::uuid(),
                        'perfil_id' => $perfilCpId,
                        'tipo_capacidade_id' => $modPainelGerId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // Habilita is_admin = 1 para admin@pge.ma.gov.br (integrante da PGAAE) para Personificar.
        if (Schema::hasTable('usuarios')) {
            DB::table('usuarios')
                ->where('email', 'admin@pge.ma.gov.br')
                ->whereNull('deleted_at')
                ->update(['is_admin' => 1, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        $now = now();

        if (Schema::hasTable('usuarios')) {
            DB::table('usuarios')
                ->where('email', 'admin@pge.ma.gov.br')
                ->whereNull('deleted_at')
                ->update(['is_admin' => 0, 'updated_at' => $now]);
        }
    }
};
