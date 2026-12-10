<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            Schema::hasTable('planos_entregas_entregas')
            && !Schema::hasColumn('planos_entregas_entregas', 'responsavel_id')
        ) {
            Schema::table('planos_entregas_entregas', function (Blueprint $table) {
                $table->char('responsavel_id', 36)->nullable()->after('unidade_id')->index('idx_pee_responsavel_id');
                if (Schema::hasTable('usuarios')) {
                    $table->foreign('responsavel_id', 'fk_pee_responsavel_id')
                        ->references('id')
                        ->on('usuarios')
                        ->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (
            Schema::hasTable('planos_entregas_entregas')
            && Schema::hasColumn('planos_entregas_entregas', 'responsavel_id')
        ) {
            Schema::table('planos_entregas_entregas', function (Blueprint $table) {
                try {
                    $table->dropForeign('fk_pee_responsavel_id');
                } catch (\Throwable) {
                }
                try {
                    $table->dropIndex('idx_pee_responsavel_id');
                } catch (\Throwable) {
                }
                $table->dropColumn('responsavel_id');
            });
        }
    }
};
