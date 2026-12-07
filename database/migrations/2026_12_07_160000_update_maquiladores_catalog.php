<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('maquiladores')) {
            return;
        }

        // 1. Ocultar / desactivar ÚNICAMENTE "QOPPA" exacto (conservar "QOPPA PHARMA" activo)
        DB::statement("UPDATE maquiladores SET activo = false, deleted_at = NOW(), updated_at = NOW() WHERE UPPER(TRIM(nombre)) = 'QOPPA'");
        DB::statement("UPDATE maquiladores SET activo = true, deleted_at = NULL, updated_at = NOW() WHERE UPPER(TRIM(nombre)) = 'QOPPA PHARMA'");

        // 2. Renombrar "AUROFARMA MAQUILADOR GENERAL" -> "LABORATORIOS AUROFARMA"
        $existingLabAuro = DB::table('maquiladores')
            ->where('nombre', 'LABORATORIOS AUROFARMA')
            ->first();

        $oldGeneral = DB::table('maquiladores')
            ->where('nombre', 'ILIKE', '%MAQUILADOR GENERAL%')
            ->first();

        if ($oldGeneral) {
            if ($existingLabAuro && $existingLabAuro->id !== $oldGeneral->id) {
                DB::table('maquila_production_orders')
                    ->where('maquilador_id', $oldGeneral->id)
                    ->update(['maquilador_id' => $existingLabAuro->id]);
                DB::table('maquiladores')
                    ->where('id', $oldGeneral->id)
                    ->update(['activo' => false, 'deleted_at' => Carbon::now()]);
            } else {
                DB::table('maquiladores')
                    ->where('id', $oldGeneral->id)
                    ->update([
                        'nombre' => 'LABORATORIOS AUROFARMA',
                        'activo' => true,
                        'deleted_at' => null,
                        'updated_at' => Carbon::now(),
                    ]);
            }
        } elseif (!$existingLabAuro) {
            DB::table('maquiladores')->insert([
                'nombre' => 'LABORATORIOS AUROFARMA',
                'activo' => true,
                'certificado_bpm_ica_vigente_hasta' => Carbon::now()->addMonths(24)->toDateString(),
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
        }

        // 3. Agregar "HERBARIO LAB SAS"
        $herbario = DB::table('maquiladores')
            ->where('nombre', 'HERBARIO LAB SAS')
            ->first();

        if ($herbario) {
            DB::table('maquiladores')
                ->where('id', $herbario->id)
                ->update([
                    'activo' => true,
                    'deleted_at' => null,
                    'updated_at' => Carbon::now(),
                ]);
        } else {
            DB::table('maquiladores')->insert([
                'nombre' => 'HERBARIO LAB SAS',
                'activo' => true,
                'certificado_bpm_ica_vigente_hasta' => Carbon::now()->addMonths(12)->toDateString(),
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
        }

        Cache::forget('maquila_active_maquiladores_list');
    }

    public function down(): void
    {
        // No-op reversible
    }
};
