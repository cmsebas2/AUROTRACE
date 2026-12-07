<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('maquila_production_orders')) {
            Schema::table('maquila_production_orders', function (Blueprint $table) {
                if (!Schema::hasColumn('maquila_production_orders', 'fecha_planeacion')) {
                    $table->date('fecha_planeacion')->nullable()->after('maquilador_id');
                }
                if (!Schema::hasColumn('maquila_production_orders', 'prioridad')) {
                    $table->string('prioridad', 20)->nullable()->default('MEDIA')->after('fecha_planeacion');
                }
                if (!Schema::hasColumn('maquila_production_orders', 'fecha_paso_generacion')) {
                    $table->timestamp('fecha_paso_generacion')->nullable()->after('prioridad');
                }
            });

            // Permitir numero_odm y fecha_creacion nulos en etapas de PLANEADA / POR GENERAR
            try {
                if (DB::getDriverName() === 'pgsql') {
                    DB::statement('ALTER TABLE "maquila_production_orders" ALTER COLUMN "numero_odm" DROP NOT NULL');
                    DB::statement('ALTER TABLE "maquila_production_orders" ALTER COLUMN "fecha_creacion" DROP NOT NULL');
                    DB::statement('ALTER TABLE "maquila_items" ALTER COLUMN "lote_fisico" DROP NOT NULL');
                } else {
                    Schema::table('maquila_production_orders', function (Blueprint $table) {
                        $table->string('numero_odm')->nullable()->change();
                        $table->date('fecha_creacion')->nullable()->change();
                    });
                }
            } catch (\Throwable $e) {
                // Ignorar si ya son nullable
            }
        }

        if (!Schema::hasTable('maquila_order_stage_logs')) {
            Schema::create('maquila_order_stage_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('maquila_production_order_id')
                    ->constrained('maquila_production_orders')
                    ->onDelete('cascade');
                $table->string('estado', 60);
                $table->timestamp('started_at');
                $table->timestamp('ended_at')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->text('notas')->nullable();
                $table->timestamps();

                $table->index(['maquila_production_order_id', 'started_at'], 'idx_stage_logs_order_start');
                $table->index('estado', 'idx_stage_logs_estado');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('maquila_order_stage_logs');

        if (Schema::hasTable('maquila_production_orders')) {
            Schema::table('maquila_production_orders', function (Blueprint $table) {
                $cols = [];
                foreach (['fecha_planeacion', 'prioridad', 'fecha_paso_generacion'] as $col) {
                    if (Schema::hasColumn('maquila_production_orders', $col)) {
                        $cols[] = $col;
                    }
                }
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
