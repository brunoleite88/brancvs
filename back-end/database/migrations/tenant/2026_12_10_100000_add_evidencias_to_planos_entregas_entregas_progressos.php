<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('planos_entregas_entregas_progressos')) {
            Schema::table('planos_entregas_entregas_progressos', function (Blueprint $table) {
                if (!Schema::hasColumn('planos_entregas_entregas_progressos', 'processo_sei')) {
                    $table->string('processo_sei', 60)->nullable()->after('registro_execucao');
                }
                if (!Schema::hasColumn('planos_entregas_entregas_progressos', 'link_evidencia')) {
                    $table->string('link_evidencia', 500)->nullable()->after('processo_sei');
                }
                if (!Schema::hasColumn('planos_entregas_entregas_progressos', 'status_execucao')) {
                    $table->string('status_execucao', 40)->nullable()->after('link_evidencia');
                }
            });
        }

        if (Schema::hasTable('planos_entregas_entregas')) {
            Schema::table('planos_entregas_entregas', function (Blueprint $table) {
                if (!Schema::hasColumn('planos_entregas_entregas', 'ultimo_progresso_at')) {
                    $table->timestamp('ultimo_progresso_at')->nullable()->after('progresso_realizado');
                }
                if (!Schema::hasColumn('planos_entregas_entregas', 'ultimo_registro_execucao')) {
                    $table->text('ultimo_registro_execucao')->nullable()->after('ultimo_progresso_at');
                }
                if (!Schema::hasColumn('planos_entregas_entregas', 'ultima_evidencia_sei')) {
                    $table->string('ultima_evidencia_sei', 60)->nullable()->after('ultimo_registro_execucao');
                }
                if (!Schema::hasColumn('planos_entregas_entregas', 'ultimo_link_evidencia')) {
                    $table->string('ultimo_link_evidencia', 500)->nullable()->after('ultima_evidencia_sei');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('planos_entregas_entregas_progressos')) {
            Schema::table('planos_entregas_entregas_progressos', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['processo_sei', 'link_evidencia', 'status_execucao'],
                    fn ($col) => Schema::hasColumn('planos_entregas_entregas_progressos', $col)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('planos_entregas_entregas')) {
            Schema::table('planos_entregas_entregas', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['ultimo_progresso_at', 'ultimo_registro_execucao', 'ultima_evidencia_sei', 'ultimo_link_evidencia'],
                    fn ($col) => Schema::hasColumn('planos_entregas_entregas', $col)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
