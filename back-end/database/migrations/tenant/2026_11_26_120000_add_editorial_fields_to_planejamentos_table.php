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
            if (!Schema::hasColumn('planejamentos', 'introducao')) {
                $table->longText('introducao')->nullable()->after('visao');
            }
            if (!Schema::hasColumn('planejamentos', 'historico')) {
                $table->longText('historico')->nullable()->after('introducao');
            }
        });
    }

    public function down(): void
    {
        Schema::table('planejamentos', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('planejamentos', 'introducao')) {
                $cols[] = 'introducao';
            }
            if (Schema::hasColumn('planejamentos', 'historico')) {
                $cols[] = 'historico';
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
