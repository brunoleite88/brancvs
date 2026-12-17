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
        $codigos = ['MOD_PROJ', 'MOD_PROJ_CONS', 'MOD_PROJ_EDT'];

        $tipos = DB::table('tipos_capacidades')
            ->whereIn('codigo', $codigos)
            ->whereNull('deleted_at')
            ->pluck('id', 'codigo');

        if ($tipos->isEmpty()) {
            return;
        }

        // Perfis operacionais/táticos: Unidade (3), Comissão de Planejamento (4), Participante (5)
        $perfis = DB::table('perfis')
            ->whereIn('nivel', [3, 4, 5])
            ->whereNull('deleted_at')
            ->pluck('id');

        foreach ($perfis as $perfilId) {
            foreach ($tipos as $codigo => $tipoId) {
                $existe = DB::table('capacidades')
                    ->where('perfil_id', $perfilId)
                    ->where('tipo_capacidade_id', $tipoId)
                    ->whereNull('deleted_at')
                    ->exists();

                if (!$existe) {
                    DB::table('capacidades')->insert([
                        'id' => (string) Str::uuid(),
                        'perfil_id' => $perfilId,
                        'tipo_capacidade_id' => $tipoId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Sem reversão destrutiva
    }
};
