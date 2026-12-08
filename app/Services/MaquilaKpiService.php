<?php

namespace App\Services;

use App\Models\Maquilador;
use App\Models\MaquilaProductionOrder;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 * SERVICIO CENTRALIZADO DE KPIs Y CATÁLOGO DE MAQUILAS - MaquilaKpiService
 * ============================================================================
 * Fuente única de verdad (DRY/SOLID) compartida por:
 * - DashboardController (Centro de Monitoreo Ejecutivo)
 * - ProduccionController (Dashboard de Producción y Gantt)
 * - MaquilaProductionOrderController (Control Órdenes de Producción)
 * - QualityController (Portal QA)
 *
 * Usa versionado de caché (`MaquilaProductionOrder::cacheVersion()`) compatible
 * con Supabase PostgreSQL + Vercel Serverless (sin `Cache::tags`).
 * ============================================================================
 */
class MaquilaKpiService
{
    /**
     * Obtiene los flags de columnas/tablas del dashboard (cacheados 24h).
     */
    public function getDashboardSchemaFlags(): array
    {
        return Cache::remember('aurotrace_dashboard_schema_flags_v1', 86400, function () {
            $hasMpo = Schema::hasTable('maquila_production_orders');

            return [
                'has_mpo'              => $hasMpo,
                'has_fecha_planeacion' => $hasMpo && Schema::hasColumn('maquila_production_orders', 'fecha_planeacion'),
                'has_fecha_est_prod'   => $hasMpo && Schema::hasColumn('maquila_production_orders', 'fecha_estimada_produccion'),
                'has_prioridad'        => $hasMpo && Schema::hasColumn('maquila_production_orders', 'prioridad'),
                'has_audit_logs'       => Schema::hasTable('audit_logs'),
            ];
        });
    }

    /**
     * Listado unificado y cacheado (5 min) de maquiladores activos (PostgreSQL / MySQL / SQLite).
     */
    public function getActiveMaquiladores(): Collection
    {
        return Cache::remember('maquiladores_activos_v1', 300, function () {
            try {
                $query = Maquilador::query()->orderBy('nombre');
                if (DB::getDriverName() === 'pgsql') {
                    $query->whereRaw('"activo" IS NOT FALSE')
                        ->whereRaw('"nombre" !~ \'^[0-9]\'');
                } else {
                    $query->where('activo', '!=', false);
                }

                return $query->whereNotIn('nombre', ['4 MILLONES', '24 G', '5 ML', '5 KG', '200 L'])->get();
            } catch (\Throwable $e) {
                Log::warning('Error cargando maquiladores activos: ' . $e->getMessage());
                return collect();
            }
        });
    }

    /**
     * Invalida todas las claves de caché relacionadas al catálogo de maquiladores.
     */
    public function flushMaquiladoresCache(): void
    {
        try {
            Cache::forget('maquiladores_activos_v1');
            Cache::forget('maquila_active_maquiladores_list');
            Cache::forget('aurotrace_product_maquiladores_names_v1');
        } catch (\Throwable $e) {
            // Ignorar errores de caché
        }
    }

    /**
     * Aplica filtro portátil de año sobre `maquila_production_orders` (PostgreSQL / MySQL / SQLite).
     */
    public function applyYearFilter(Builder $query, string $selectedYear, bool $hasFechaPlaneacion = true, string $tablePrefix = ''): Builder
    {
        if ($selectedYear === 'all') {
            return $query;
        }

        $p = $tablePrefix !== '' ? rtrim($tablePrefix, '.') . '.' : '';
        $yStart = "{$selectedYear}-01-01";
        $yEnd = "{$selectedYear}-12-31";

        return $query->where(function ($q) use ($selectedYear, $yStart, $yEnd, $hasFechaPlaneacion, $p) {
            if ($hasFechaPlaneacion) {
                $q->whereBetween("{$p}fecha_planeacion", [$yStart, $yEnd])
                    ->orWhereBetween("{$p}fecha_creacion", [$yStart, $yEnd]);
            } else {
                $q->whereBetween("{$p}fecha_creacion", [$yStart, $yEnd]);
            }

            $q->orWhereBetween("{$p}fecha_envio_maquila", [$yStart, $yEnd])
                ->orWhere("{$p}fecha_fabricacion", 'like', "{$selectedYear}%")
                ->orWhere(function ($q2) use ($yStart, $yEnd, $hasFechaPlaneacion, $p) {
                    if ($hasFechaPlaneacion) {
                        $q2->whereNull("{$p}fecha_planeacion");
                    }
                    $q2->whereNull("{$p}fecha_creacion")
                        ->whereNull("{$p}fecha_envio_maquila")
                        ->where(function ($q3) use ($p) {
                            $q3->whereNull("{$p}fecha_fabricacion")->orWhere("{$p}fecha_fabricacion", '');
                        })
                        ->whereBetween("{$p}created_at", ["{$yStart} 00:00:00", "{$yEnd} 23:59:59"]);
                });
        });
    }

    /**
     * Calcula en una sola lectura cacheada los años disponibles y la serie mensual (12 meses).
     *
     * @return array{years: array<int, int>, total: array<int, int>, cerrados: array<int, int>}
     */
    public function getAvailableYearsAndMonthlySeries(int $chartYear, bool $hasFechaPlaneacion = true): array
    {
        $cacheVer = MaquilaProductionOrder::cacheVersion();
        $nowYear = Carbon::now()->year;

        return Cache::remember("aurotrace_dash_dates_{$cacheVer}_{$chartYear}", 120, function () use ($hasFechaPlaneacion, $chartYear, $nowYear) {
            $selectCols = ['estado', 'fecha_creacion', 'fecha_envio_maquila', 'fecha_fabricacion', 'created_at'];
            if ($hasFechaPlaneacion) {
                $selectCols[] = 'fecha_planeacion';
            }

            $rows = DB::table('maquila_production_orders')
                ->whereNull('deleted_at')
                ->select($selectCols)
                ->get();

            $yearsSet = [$nowYear => true];
            $totalByMonth = array_fill(0, 12, 0);
            $closedByMonth = array_fill(0, 12, 0);
            $yearCols = $hasFechaPlaneacion
                ? ['fecha_planeacion', 'fecha_creacion', 'fecha_envio_maquila', 'fecha_fabricacion', 'created_at']
                : ['fecha_creacion', 'fecha_envio_maquila', 'fecha_fabricacion', 'created_at'];
            $monthCols = ['fecha_envio_maquila', 'fecha_creacion', 'fecha_planeacion', 'fecha_fabricacion', 'created_at'];

            foreach ($rows as $row) {
                foreach ($yearCols as $col) {
                    $val = $row->{$col} ?? null;
                    if (!empty($val) && preg_match('/^(\d{4})/', (string) $val, $m)) {
                        $y = (int) $m[1];
                        if ($y >= 2000 && $y <= 2100) {
                            $yearsSet[$y] = true;
                            break;
                        }
                    }
                }

                $refDate = null;
                foreach ($monthCols as $col) {
                    if (!property_exists($row, $col) || empty($row->{$col})) {
                        continue;
                    }
                    if (preg_match('/^(\d{4})-(\d{2})/', (string) $row->{$col}, $m)) {
                        $refDate = [(int) $m[1], (int) $m[2]];
                        break;
                    }
                }

                if ($refDate && $refDate[0] === $chartYear && $refDate[1] >= 1 && $refDate[1] <= 12) {
                    $idx = $refDate[1] - 1;
                    $totalByMonth[$idx]++;
                    if (in_array($row->estado, ['BR CERRADO', 'liquidada', 'cerrada_tecnicamente'], true)) {
                        $closedByMonth[$idx]++;
                    }
                }
            }

            $years = array_keys($yearsSet);
            rsort($years);

            return [
                'years'    => $years,
                'total'    => $totalByMonth,
                'cerrados' => $closedByMonth,
            ];
        });
    }

    /**
     * KPIs ejecutivos y Top 7 maquiladores para `DashboardController::index`.
     */
    public function getExecutiveKpisAndMaquiladorStats(
        string $selectedYear,
        bool $hasFechaPlaneacion,
        bool $hasPrioridad,
        array $defaultKpis
    ): array {
        $cacheVer = MaquilaProductionOrder::cacheVersion();

        return Cache::remember("aurotrace_dash_kpis_maq_{$cacheVer}_{$selectedYear}", 120, function () use ($selectedYear, $hasFechaPlaneacion, $hasPrioridad, $defaultKpis) {
            $cutoffDestruccion = Carbon::now()->format('Y-m') . '-31';
            $urgentesExpr = $hasPrioridad
                ? "COUNT(CASE WHEN estado IN ('PLANEADA', 'POR GENERAR') AND UPPER(COALESCE(prioridad, '')) IN ('CRITICA', 'ALTA') THEN 1 END) as urgentes,"
                : "0 as urgentes,";

            $kpiRaw = $this->applyYearFilter(
                DB::table('maquila_production_orders')->whereNull('deleted_at'),
                $selectedYear,
                $hasFechaPlaneacion
            )
                ->selectRaw("
                    COUNT(*) as total_ordenes,
                    COUNT(CASE WHEN estado = 'PLANEADA' THEN 1 END) as planeadas,
                    COUNT(CASE WHEN estado = 'POR GENERAR' THEN 1 END) as por_generar,
                    {$urgentesExpr}
                    COUNT(CASE WHEN estado IN ('OP CREADA', 'borrador') THEN 1 END) as op_creada,
                    COUNT(CASE WHEN estado IN ('OP EN PRODUCCION', 'enviada_a_maquila', 'en_proceso', 'entrega_parcial') THEN 1 END) as en_produccion,
                    COUNT(CASE WHEN estado IN ('OP TERMINADA - BR PENDIENTE', 'completada_pendiente_liquidacion') THEN 1 END) as br_pendiente,
                    COUNT(CASE WHEN estado = 'BR REVISION DT' THEN 1 END) as br_dt,
                    COUNT(CASE WHEN estado = 'BR REVISION CALIDAD' THEN 1 END) as br_qa,
                    COUNT(CASE WHEN estado IN ('BR CERRADO', 'liquidada', 'cerrada_tecnicamente') THEN 1 END) as br_cerrado,
                    COUNT(CASE WHEN estado = 'BR ABIERTO' THEN 1 END) as br_abierto,
                    COUNT(CASE WHEN estado = 'BR DESTRUIDO' THEN 1 END) as br_destruido,
                    COUNT(CASE WHEN estado != 'BR DESTRUIDO' AND estado NOT IN ('PLANEADA', 'POR GENERAR') AND fecha_destruccion_br IS NOT NULL AND fecha_destruccion_br != '' AND fecha_destruccion_br <= ? THEN 1 END) as para_destruccion,
                    AVG(CASE WHEN rendimiento_real IS NOT NULL AND rendimiento_real > 0 THEN rendimiento_real END) as avg_yield,
                    COUNT(CASE WHEN rendimiento_real IS NOT NULL AND rendimiento_real > 0 THEN 1 END) as eval_yield,
                    COUNT(CASE WHEN rendimiento_real >= 90 AND rendimiento_real <= 110 THEN 1 END) as yield_ok,
                    SUM(CASE WHEN estado IN ('PLANEADA', 'POR GENERAR') AND UPPER(COALESCE(unidad_medida, '')) = 'KG' THEN COALESCE(tamano_lote, 0) ELSE 0 END) as kg_plan,
                    SUM(CASE WHEN estado IN ('PLANEADA', 'POR GENERAR') AND UPPER(COALESCE(unidad_medida, '')) = 'L' THEN COALESCE(tamano_lote, 0) ELSE 0 END) as l_plan,
                    COUNT(DISTINCT CASE WHEN estado NOT IN ('BR CERRADO', 'liquidada', 'cerrada_tecnicamente', 'BR DESTRUIDO', 'anulada') THEN maquilador_id END) as maquilas_activas
                ", [$cutoffDestruccion])
                ->first();

            $resolvedKpis = $defaultKpis;
            if ($kpiRaw) {
                $evalYield = (int) ($kpiRaw->eval_yield ?? 0);
                $yieldOk = (int) ($kpiRaw->yield_ok ?? 0);
                $resolvedKpis = [
                    'total_ordenes'         => (int) ($kpiRaw->total_ordenes ?? 0),
                    'planeadas'             => (int) ($kpiRaw->planeadas ?? 0),
                    'por_generar'           => (int) ($kpiRaw->por_generar ?? 0),
                    'urgentes'              => (int) ($kpiRaw->urgentes ?? 0),
                    'op_creada'             => (int) ($kpiRaw->op_creada ?? 0),
                    'en_produccion'         => (int) ($kpiRaw->en_produccion ?? 0),
                    'br_pendiente'          => (int) ($kpiRaw->br_pendiente ?? 0),
                    'br_dt'                 => (int) ($kpiRaw->br_dt ?? 0),
                    'br_qa'                 => (int) ($kpiRaw->br_qa ?? 0),
                    'br_cerrado'            => (int) ($kpiRaw->br_cerrado ?? 0),
                    'br_abierto'            => (int) ($kpiRaw->br_abierto ?? 0),
                    'br_destruido'          => (int) ($kpiRaw->br_destruido ?? 0),
                    'para_destruccion'      => (int) ($kpiRaw->para_destruccion ?? 0),
                    'avg_yield'             => round((float) ($kpiRaw->avg_yield ?? 0), 1),
                    'yield_in_range_pct'    => $evalYield > 0 ? round(($yieldOk / $evalYield) * 100, 1) : 100.0,
                    'evaluated_yield_count' => $evalYield,
                    'total_kg_planeado'     => round((float) ($kpiRaw->kg_plan ?? 0), 1),
                    'total_l_planeado'      => round((float) ($kpiRaw->l_plan ?? 0), 1),
                    'maquilas_activas'      => (int) ($kpiRaw->maquilas_activas ?? 0),
                ];
            }

            $maqRows = $this->applyYearFilter(
                DB::table('maquila_production_orders as mpo')
                    ->leftJoin('maquiladores as m', 'm.id', '=', 'mpo.maquilador_id')
                    ->whereNull('mpo.deleted_at'),
                $selectedYear,
                $hasFechaPlaneacion,
                'mpo'
            )
                ->selectRaw("
                    COALESCE(m.nombre, 'Sin Maquilador') as nombre,
                    mpo.maquilador_id,
                    COUNT(*) as total,
                    COUNT(CASE WHEN mpo.estado NOT IN ('BR CERRADO', 'liquidada', 'cerrada_tecnicamente', 'BR DESTRUIDO', 'anulada') THEN 1 END) as activas,
                    COUNT(CASE WHEN mpo.estado IN ('BR CERRADO', 'liquidada', 'cerrada_tecnicamente') THEN 1 END) as cerradas,
                    AVG(CASE WHEN mpo.rendimiento_real IS NOT NULL AND mpo.rendimiento_real > 0 THEN mpo.rendimiento_real END) as avg_yield
                ")
                ->groupBy('mpo.maquilador_id', 'm.nombre')
                ->orderByDesc('activas')
                ->orderByDesc('total')
                ->limit(7)
                ->get();

            $resolvedMaqStats = [];
            $maxMaqTotal = max(1, (int) ($maqRows->max('total') ?? 1));
            foreach ($maqRows as $mr) {
                $resolvedMaqStats[] = [
                    'id'        => $mr->maquilador_id,
                    'nombre'    => $mr->nombre,
                    'total'     => (int) $mr->total,
                    'activas'   => (int) $mr->activas,
                    'cerradas'  => (int) $mr->cerradas,
                    'avg_yield' => $mr->avg_yield ? round((float) $mr->avg_yield, 1) : null,
                    'pct_bar'   => round(((int) $mr->total / $maxMaqTotal) * 100),
                ];
            }

            return [
                'kpis'            => $resolvedKpis,
                'maquiladorStats' => $resolvedMaqStats,
            ];
        });
    }

    /**
     * KPIs y volúmenes planeados consolidados para `ProduccionController::dashboard`.
     */
    public function getProductionDashboardKpis(string $kpiYear): array
    {
        $cacheVer = MaquilaProductionOrder::cacheVersion();

        return Cache::remember("aurotrace_prod_kpis_{$cacheVer}_{$kpiYear}", 120, function () use ($kpiYear) {
            $cutoffDestruccion = Carbon::now()->format('Y-m') . '-31';
            $kpiQuery = $this->applyYearFilter(
                DB::table('maquila_production_orders')->whereNull('deleted_at'),
                $kpiYear,
                true
            );

            $kpisRaw = $kpiQuery
                ->selectRaw("
                    COUNT(*) as total_general,
                    COUNT(CASE WHEN estado = 'PLANEADA' THEN 1 END) as planeadas,
                    COUNT(CASE WHEN estado = 'POR GENERAR' THEN 1 END) as por_generar,
                    COUNT(CASE WHEN estado IN ('OP CREADA', 'borrador') THEN 1 END) as op_creada,
                    COUNT(CASE WHEN estado IN ('OP EN PRODUCCION', 'enviada_a_maquila', 'en_proceso', 'entrega_parcial') THEN 1 END) as en_produccion,
                    COUNT(CASE WHEN estado IN ('OP TERMINADA - BR PENDIENTE', 'completada_pendiente_liquidacion') THEN 1 END) as br_pendiente,
                    COUNT(CASE WHEN estado = 'BR REVISION DT' THEN 1 END) as br_dt,
                    COUNT(CASE WHEN estado = 'BR REVISION CALIDAD' THEN 1 END) as br_qa,
                    COUNT(CASE WHEN estado IN ('BR CERRADO', 'liquidada', 'cerrada_tecnicamente') THEN 1 END) as br_cerrado,
                    COUNT(CASE WHEN estado = 'BR ABIERTO' THEN 1 END) as br_abierto,
                    COUNT(CASE WHEN estado = 'BR DESTRUIDO' THEN 1 END) as br_destruido,
                    COUNT(CASE WHEN estado NOT IN ('PLANEADA', 'POR GENERAR') THEN 1 END) as total_control_op,
                    COUNT(CASE WHEN estado != 'BR DESTRUIDO' AND estado NOT IN ('PLANEADA', 'POR GENERAR') AND fecha_destruccion_br IS NOT NULL AND fecha_destruccion_br != '' AND fecha_destruccion_br <= ? THEN 1 END) as para_destruccion,
                    AVG(CASE WHEN rendimiento_real IS NOT NULL AND rendimiento_real > 0 THEN rendimiento_real END) as avg_yield
                ", [$cutoffDestruccion])
                ->first();

            $volRaw = DB::table('maquila_production_orders')
                ->whereNull('deleted_at')
                ->where('estado', 'PLANEADA')
                ->selectRaw("
                    SUM(CASE WHEN unidad_medida = 'KG' THEN COALESCE(tamano_lote, 0) ELSE 0 END) as vol_kg,
                    SUM(CASE WHEN unidad_medida = 'L' THEN COALESCE(tamano_lote, 0) ELSE 0 END) as vol_l
                ")
                ->first();

            return [
                'kpis' => [
                    'total_general'    => (int) ($kpisRaw->total_general ?? 0),
                    'planeadas'        => (int) ($kpisRaw->planeadas ?? 0),
                    'por_generar'      => (int) ($kpisRaw->por_generar ?? 0),
                    'op_creada'        => (int) ($kpisRaw->op_creada ?? 0),
                    'en_produccion'    => (int) ($kpisRaw->en_produccion ?? 0),
                    'br_pendiente'     => (int) ($kpisRaw->br_pendiente ?? 0),
                    'br_dt'            => (int) ($kpisRaw->br_dt ?? 0),
                    'br_qa'            => (int) ($kpisRaw->br_qa ?? 0),
                    'br_cerrado'       => (int) ($kpisRaw->br_cerrado ?? 0),
                    'br_abierto'       => (int) ($kpisRaw->br_abierto ?? 0),
                    'br_destruido'     => (int) ($kpisRaw->br_destruido ?? 0),
                    'total_control_op' => (int) ($kpisRaw->total_control_op ?? 0),
                    'para_destruccion' => (int) ($kpisRaw->para_destruccion ?? 0),
                    'avg_yield'        => round((float) ($kpisRaw->avg_yield ?? 0), 1),
                ],
                'volumen_kg' => (float) ($volRaw->vol_kg ?? 0),
                'volumen_l'  => (float) ($volRaw->vol_l ?? 0),
            ];
        });
    }

    /**
     * KPIs de tablero de Control de Órdenes de Producción (`/maquilas`).
     */
    public function getMaquilaBoardKpis(): array
    {
        $cacheVer = MaquilaProductionOrder::cacheVersion();

        return Cache::remember("maquila_dashboard_kpis_{$cacheVer}", 120, function () {
            try {
                $hasLeadTime = Cache::rememberForever('maquila_has_lead_time_col', function () {
                    return Schema::hasColumn('maquila_production_orders', 'lead_time_dias');
                });
                $leadTimeExpr = $hasLeadTime ? 'AVG(lead_time_dias)' : '0';

                $cutoffDestruccion = Carbon::now()->format('Y-m') . '-31';
                $raw = DB::table('maquila_production_orders')
                    ->whereNull('deleted_at')
                    ->whereNotIn('estado', ['PLANEADA', 'POR GENERAR'])
                    ->selectRaw("
                        COUNT(*) as total,
                        COUNT(CASE WHEN estado IN ('OP EN PRODUCCION', 'enviada_a_maquila', 'en_proceso', 'entrega_parcial') THEN 1 END) as produccion,
                        COUNT(CASE WHEN estado IN ('OP TERMINADA - BR PENDIENTE', 'completada_pendiente_liquidacion') THEN 1 END) as br_pendiente,
                        COUNT(CASE WHEN estado IN ('BR REVISION DT', 'BR REVISION CALIDAD') THEN 1 END) as revision,
                        COUNT(CASE WHEN estado IN ('BR CERRADO', 'liquidada', 'cerrada_tecnicamente') THEN 1 END) as cerrado,
                        COUNT(CASE WHEN estado != 'BR DESTRUIDO' AND fecha_destruccion_br IS NOT NULL AND fecha_destruccion_br != '' AND fecha_destruccion_br <= ? THEN 1 END) as para_destruccion,
                        AVG(rendimiento_real) as avg_yield,
                        {$leadTimeExpr} as avg_lead_time
                    ", [$cutoffDestruccion])
                    ->first();

                return [
                    'totalOps'                  => (int) ($raw->total ?? 0),
                    'opsEnProduccion'           => (int) ($raw->produccion ?? 0),
                    'opsBrPendiente'            => (int) ($raw->br_pendiente ?? 0),
                    'opsEnRevision'             => (int) ($raw->revision ?? 0),
                    'opsBrCerrado'              => (int) ($raw->cerrado ?? 0),
                    'opsParaDestruccion'        => (int) ($raw->para_destruccion ?? 0),
                    'rendimientoPromedioGlobal' => $raw->avg_yield ? round((float) $raw->avg_yield, 2) : 100.0,
                    'leadTimePromedio'          => $raw->avg_lead_time ? round((float) $raw->avg_lead_time, 1) : 0.0,
                ];
            } catch (\Throwable $e) {
                return [
                    'totalOps'                  => 0,
                    'opsEnProduccion'           => 0,
                    'opsBrPendiente'            => 0,
                    'opsEnRevision'             => 0,
                    'opsBrCerrado'              => 0,
                    'opsParaDestruccion'        => 0,
                    'rendimientoPromedioGlobal' => 100.0,
                    'leadTimePromedio'          => 0.0,
                ];
            }
        });
    }

    /**
     * Conteos globales cacheados para el Portal de Aseguramiento de Calidad (`/calidad`).
     *
     * @return array{liberados_total: int, total_archivados_rack: int}
     */
    public function getQualityCounts(): array
    {
        $cacheVer = MaquilaProductionOrder::cacheVersion();

        return Cache::remember("aurotrace_qa_counts_{$cacheVer}", 120, function () {
            $raw = DB::table('maquila_production_orders')
                ->whereNull('deleted_at')
                ->selectRaw("
                    COUNT(CASE WHEN estado = 'BR CERRADO' THEN 1 END) as liberados_total,
                    COUNT(CASE WHEN posicion_archivo_fisico IS NOT NULL AND posicion_archivo_fisico != '' THEN 1 END) as total_archivados_rack
                ")
                ->first();

            return [
                'liberados_total'       => (int) ($raw->liberados_total ?? 0),
                'total_archivados_rack' => (int) ($raw->total_archivados_rack ?? 0),
            ];
        });
    }
}
