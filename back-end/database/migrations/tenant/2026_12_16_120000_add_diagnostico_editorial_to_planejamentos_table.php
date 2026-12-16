<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planejamentos', function (Blueprint $table) {
            if (!Schema::hasColumn('planejamentos', 'diagnostico_workshop')) {
                $table->longText('diagnostico_workshop')->nullable()->after('infraestrutura');
            }
            if (!Schema::hasColumn('planejamentos', 'diagnostico_alinhamento')) {
                $table->longText('diagnostico_alinhamento')->nullable()->after('diagnostico_workshop');
            }
        });
    }

    public function down(): void
    {
        Schema::table('planejamentos', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('planejamentos', 'diagnostico_alinhamento')) {
                $cols[] = 'diagnostico_alinhamento';
            }
            if (Schema::hasColumn('planejamentos', 'diagnostico_workshop')) {
                $cols[] = 'diagnostico_workshop';
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
