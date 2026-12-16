<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const CAPACIDADES_ADMIN_CONFIG = [
        'MOD_CFG',
        'MOD_CFG_ENTD',
        'MOD_CFG_PERFS',
        'MOD_CFG_UND',
        'MOD_CFG_USER',
        'MOD_CFG_USER_CPF',
        'MOD_CFG_USER_MAIL',
        'MOD_CFG_USER_MAT',
        'MOD_CFG_USER_PERFIL',
        'MOD_ENTD_EDT',
        'MOD_ENTD_EXCL',
        'MOD_ENTD_INCL',
        'MOD_UND_EDT',
        'MOD_UND_EXCL',
        'MOD_UND_INATV',
        'MOD_UND_INCL',
        'MOD_UND_INST',
        'MOD_UND_INTG',
        'MOD_UND_INTG_EDT',
        'MOD_UND_INTG_EXCL',
        'MOD_UND_INTG_GST',
        'MOD_UND_INTG_INCL',
        'MOD_USER_ATRIB',
        'MOD_USER_DISPENSA_PT',
        'MOD_USER_EDT',
        'MOD_USER_EXCL',
        'MOD_USER_INCL',
        'MOD_USER_LIST_ALL',
        'MOD_USER_REATIVAR',
        'MOD_USER_TUDO',
        'MOD_USER_VIS',
        'MOD_PERF_EDT',
        'MOD_PERF_EXCL',
        'MOD_PERF_INCL',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('perfis') || !Schema::hasTable('tipos_capacidades') || !Schema::hasTable('capacidades')) {
            return;
        }

        $now = now();

        // Perfis não administrativos: Unidade (3), Comissão de Planejamento (4),
        // Participante (5), Colaborador (6) e Consulta (7).
        $perfisNaoAdmin = DB::table('perfis')
            ->where('nivel', '>', 2)
            ->whereNull('deleted_at')
            ->pluck('id');

        if ($perfisNaoAdmin->isEmpty()) {
            return;
        }

        $tiposIds = DB::table('tipos_capacidades')
            ->whereIn('codigo', self::CAPACIDADES_ADMIN_CONFIG)
            ->whereNull('deleted_at')
            ->pluck('id');

        if ($tiposIds->isEmpty()) {
            return;
        }

        DB::table('capacidades')
            ->whereIn('perfil_id', $perfisNaoAdmin)
            ->whereIn('tipo_capacidade_id', $tiposIds)
            ->whereNull('deleted_at')
            ->update([
                'deleted_at' => $now,
                'updated_at' => $now,
            ]);
    }

    public function down(): void
    {
        // Reversão intencionalmente omitida para não restaurar privilégios administrativos indevidos.
    }
};
