<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('maquila_production_orders') && !Schema::hasColumn('maquila_production_orders', 'fecha_estimada_produccion')) {
            Schema::table('maquila_production_orders', function (Blueprint $table) {
                $table->date('fecha_estimada_produccion')->nullable()->after('fecha_planeacion');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('maquila_production_orders') && Schema::hasColumn('maquila_production_orders', 'fecha_estimada_produccion')) {
            Schema::table('maquila_production_orders', function (Blueprint $table) {
                $table->dropColumn('fecha_estimada_produccion');
            });
        }
    }
};
