<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 * MIGRACIÓN DE ÍNDICES DE RENDIMIENTO (SUPABASE POSTGRESQL / MYSQL / SQLITE)
 * ============================================================================
 * En PostgreSQL (Supabase), las restricciones FOREIGN KEY no crean índices
 * automáticamente en la tabla hija, provocando Sequential Scans en cada
 * eager loading (`with(...)`), JOIN, WHERE y ORDER BY.
 *
 * Esta migración crea índices B-tree simples y compuestos de forma 100%
 * idempotente (segura para re-ejecuciones y PgBouncer Transaction Pooler).
 * ============================================================================
 */
return new class extends Migration
{
    /**
     * Mapa maestro de índices a garantizar: [tabla => [nombre_indice => [columnas...]]]
     */
    private function indexDefinitions(): array
    {
        return [
            'audit_logs' => [
                'idx_audit_logs_model_created' => ['model_type', 'model_id', 'created_at'],
                'idx_audit_logs_created_at'    => ['created_at'],
                'idx_audit_logs_user_id'       => ['user_id'],
                'idx_audit_logs_action'        => ['action'],
            ],
            'maquila_production_orders' => [
                'idx_mpo_deleted_estado'       => ['deleted_at', 'estado'],
                'idx_mpo_maquilador_id'        => ['maquilador_id'],
                'idx_mpo_lote'                 => ['lote'],
                'idx_mpo_op'                   => ['op'],
                'idx_mpo_fecha_destruccion_br' => ['fecha_destruccion_br'],
                'idx_mpo_fecha_estimada_prod'  => ['fecha_estimada_produccion'],
                'idx_mpo_updated_at'           => ['updated_at'],
                'idx_mpo_posicion_archivo'     => ['posicion_archivo_fisico'],
                'idx_mpo_usuario_creador_id'   => ['usuario_creador_id'],
                'idx_mpo_producto_id'          => ['producto_id'],
            ],
            'maquila_items' => [
                'idx_maquila_items_order_id' => ['maquila_production_order_id'],
                'idx_maquila_items_codigo'   => ['codigo_item'],
            ],
            'maquila_deliveries' => [
                'idx_maquila_deliv_item_fecha' => ['maquila_item_id', 'fecha_recepcion'],
            ],
            'maquila_order_stage_logs' => [
                'idx_mosl_order_ended' => ['maquila_production_order_id', 'ended_at'],
            ],
            'production_orders' => [
                'idx_po_status_created' => ['status', 'created_at'],
                'idx_po_product_id'     => ['product_id'],
                'idx_po_cod_coas'       => ['codificado_elaborado_id', 'codificado_aprobado_id', 'coas_aprobado_id'],
            ],
            'op_material_reconciliations' => [
                'idx_omr_po_code'   => ['production_order_id', 'material_code'],
                'idx_omr_po_signed' => ['production_order_id', 'signed_at'],
            ],
            'op_presentations' => [
                'idx_op_pres_po_id'           => ['production_order_id'],
                'idx_op_pres_presentation_id' => ['presentation_id'],
            ],
            'line_clearances' => [
                'idx_lc_po_area'      => ['production_order_id', 'area'],
                'idx_lc_area_created' => ['area', 'created_at'],
            ],
            'manufacturing_executions' => [
                'idx_me_po_step_ing' => ['production_order_id', 'plan_step_id', 'plan_step_ingredient_id'],
            ],
            'dispensings' => [
                'idx_disp_po_id' => ['production_order_id'],
            ],
            'dispensing_details' => [
                'idx_disp_det_disp_id' => ['dispensing_id'],
            ],
            'batch_packaging_results' => [
                'idx_bpr_po_id' => ['production_order_id'],
            ],
            'batch_packaging_weight_controls' => [
                'idx_bpwc_po_id' => ['production_order_id'],
            ],
            'formula_ingredients' => [
                'idx_fi_product_pres' => ['product_id', 'presentation_id'],
            ],
            'product_presentations' => [
                'idx_pp_product_id' => ['product_id'],
            ],
            'product_steps' => [
                'idx_ps_product_id' => ['product_id'],
            ],
            'product_manufacturing_plans' => [
                'idx_pmp_product_id' => ['product_id'],
            ],
            'plan_steps' => [
                'idx_plan_steps_plan_id' => ['plan_id'],
            ],
            'plan_step_ingredients' => [
                'idx_psi_step_id' => ['plan_step_id'],
            ],
            'batch_record_archive_locations' => [
                'idx_bral_archivador'  => ['archivador_numero'],
                'idx_bral_mpo_id'      => ['maquila_production_order_id'],
                'idx_bral_tipo_origen' => ['tipo_origen'],
            ],
            'users' => [
                'idx_users_role_deleted' => ['role', 'deleted_at'],
            ],
            'permission_role' => [
                'idx_perm_role_role_perm' => ['role_id', 'permission_id'],
            ],
        ];
    }

    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        foreach ($this->indexDefinitions() as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $existingIndexNames = [];
            if ($driver !== 'pgsql' && $driver !== 'sqlite') {
                try {
                    foreach (Schema::getIndexes($table) as $idx) {
                        if (!empty($idx['name'])) {
                            $existingIndexNames[$idx['name']] = true;
                        }
                    }
                } catch (\Throwable $e) {
                    // Continuar con validación por índice individual
                }
            }

            foreach ($indexes as $indexName => $columns) {
                $allColumnsExist = true;
                foreach ($columns as $col) {
                    if (!Schema::hasColumn($table, $col)) {
                        $allColumnsExist = false;
                        break;
                    }
                }

                if (!$allColumnsExist) {
                    continue;
                }

                try {
                    if ($driver === 'pgsql' || $driver === 'sqlite') {
                        $quotedCols = implode(', ', array_map(fn (string $c) => '"' . $c . '"', $columns));
                        DB::statement('CREATE INDEX IF NOT EXISTS "' . $indexName . '" ON "' . $table . '" (' . $quotedCols . ')');
                    } else {
                        if (isset($existingIndexNames[$indexName])) {
                            continue;
                        }
                        Schema::table($table, function (Blueprint $blueprint) use ($columns, $indexName) {
                            $blueprint->index($columns, $indexName);
                        });
                    }
                } catch (\Throwable $e) {
                    Log::warning("Omitiendo índice {$indexName} en {$table}: " . $e->getMessage());
                }
            }
        }
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        foreach ($this->indexDefinitions() as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach (array_keys($indexes) as $indexName) {
                try {
                    if ($driver === 'pgsql' || $driver === 'sqlite') {
                        DB::statement('DROP INDEX IF EXISTS "' . $indexName . '"');
                    } else {
                        Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
                            $blueprint->dropIndex($indexName);
                        });
                    }
                } catch (\Throwable $e) {
                    // Ignorar si el índice no existía
                }
            }
        }
    }
};
