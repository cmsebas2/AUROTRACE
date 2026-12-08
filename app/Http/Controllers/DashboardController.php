<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\MaquilaOrderStageLog;
use App\Models\MaquilaProductionOrder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 * CENTRO DE MONITOREO EJECUTIVO - DashboardController
 * ============================================================================
 * Consolida en tiempo real la operación de Producción & Órdenes de Producción:
 *  1. KPIs Ejecutivos (filtrables por año o histórico completo)
 *  2. Evolución Mensual y Distribución del Pipeline Multi-Etapa (Chart.js)
 *  3. Carga Operativa por Maquilador y Cumplimiento de Rendimiento BPM (90-110%)
 *  4. Próximas Fechas Estimadas de Producción & Centro de Alertas Preventivas
 *  5. Radar de Órdenes Activas + Bitácora Forense 21 CFR Part 11
 * ============================================================================
 */
class DashboardController extends Controller
{
    public function index(Request $request)
    {
        // Si el usuario tiene perfil exclusivo de Calidad, redirigir directamente a su portal QA
        if (auth()->check() && auth()->user()->isQualityUser()) {
            return redirect()->route('calidad.index');
        }

        $now = Carbon::now();
        $rawYear = trim((string) $request->query('year', 'all'));
        $selectedYear = (ctype_digit($rawYear) && (int) $rawYear >= 2000 && (int) $rawYear <= 2100)
            ? (string) ((int) $rawYear)
            : 'all';

        $stageDefs = MaquilaOrderStageLog::stageDefinitions();
        $availableYears = [$now->year];

        $kpis = [
            'total_ordenes' => 0,
            'planeadas' => 0,
            'por_generar' => 0,
            'urgentes' => 0,
            'op_creada' => 0,
            'en_produccion' => 0,
            'br_pendiente' => 0,
            'br_dt' => 0,
            'br_qa' => 0,
            'br_cerrado' => 0,
            'br_abierto' => 0,
            'br_destruido' => 0,
            'para_destruccion' => 0,
            'avg_yield' => 0.0,
            'yield_in_range_pct' => 100.0,
            'evaluated_yield_count' => 0,
            'total_kg_planeado' => 0.0,
            'total_l_planeado' => 0.0,
            'maquilas_activas' => 0,
        ];

        $chartYear = $selectedYear !== 'all' ? (int) $selectedYear : $now->year;
        $monthlySeries = [
            'labels' => ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'],
            'total' => array_fill(0, 12, 0),
            'cerrados' => array_fill(0, 12, 0),
            'year' => $chartYear,
        ];

        $maquiladorStats = [];
        $upcomingEstimated = collect();
        $activeOrders = collect();

        // Flags de esquema cacheados 24h (evita 5 queries a information_schema en cada carga del dashboard)
        $schemaFlags = Cache::remember('aurotrace_dashboard_schema_flags_v1', 86400, function () {
            $hasMpo = Schema::hasTable('maquila_production_orders');
            return [
                'has_mpo'              => $hasMpo,
                'has_fecha_planeacion' => $hasMpo && Schema::hasColumn('maquila_production_orders', 'fecha_planeacion'),
                'has_fecha_est_prod'   => $hasMpo && Schema::hasColumn('maquila_production_orders', 'fecha_estimada_produccion'),
                'has_prioridad'        => $hasMpo && Schema::hasColumn('maquila_production_orders', 'prioridad'),
                'has_audit_logs'       => Schema::hasTable('audit_logs'),
            ];
        });

        if ($schemaFlags['has_mpo']) {
            try {
                $hasFechaPlaneacion = $schemaFlags['has_fecha_planeacion'];
                $hasFechaEstProd = $schemaFlags['has_fecha_est_prod'];
                $hasPrioridad = $schemaFlags['has_prioridad'];
                $cacheVer = MaquilaProductionOrder::cacheVersion();

                // 1 y 3 unificados + cacheados: 1 sola lectura ligera para Años Disponibles + Serie Mensual
                // (Elimina el doble escaneo completo de `maquila_production_orders` en PHP)
                $dateAgg = Cache::remember("aurotrace_dash_dates_{$cacheVer}_{$chartYear}", 120, function () use ($hasFechaPlaneacion, $chartYear, $now) {
                    $selectCols = ['estado', 'fecha_creacion', 'fecha_envio_maquila', 'fecha_fabricacion', 'created_at'];
                    if ($hasFechaPlaneacion) {
                        $selectCols[] = 'fecha_planeacion';
                    }

                    $rows = DB::table('maquila_production_orders')
                        ->whereNull('deleted_at')
                        ->select($selectCols)
                        ->get();

                    $yearsSet = [$now->year => true];
                    $totalByMonth = array_fill(0, 12, 0);
                    $closedByMonth = array_fill(0, 12, 0);
                    $yearCols = $hasFechaPlaneacion
                        ? ['fecha_creacion', 'fecha_envio_maquila', 'fecha_fabricacion', 'created_at', 'fecha_planeacion']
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

                $availableYears = $dateAgg['years'];
                $monthlySeries['total'] = $dateAgg['total'];
                $monthlySeries['cerrados'] = $dateAgg['cerrados'];

                // 2 y 4: KPIs Consolidados + Carga por Maquilador (cacheado por año + versión)
                $kpiAndMaq = Cache::remember("aurotrace_dash_kpis_maq_{$cacheVer}_{$selectedYear}", 120, function () use ($selectedYear, $hasFechaPlaneacion, $hasPrioridad, $now, $kpis) {
                    $applyYearFilter = function ($query) use ($selectedYear, $hasFechaPlaneacion) {
                        if ($selectedYear === 'all') {
                            return $query;
                        }
                        $yStart = "{$selectedYear}-01-01";
                        $yEnd = "{$selectedYear}-12-31";
                        return $query->where(function ($q) use ($selectedYear, $yStart, $yEnd, $hasFechaPlaneacion) {
                            if ($hasFechaPlaneacion) {
                                $q->whereBetween('fecha_planeacion', [$yStart, $yEnd])
                                    ->orWhereBetween('fecha_creacion', [$yStart, $yEnd]);
                            } else {
                                $q->whereBetween('fecha_creacion', [$yStart, $yEnd]);
                            }
                            $q->orWhereBetween('fecha_envio_maquila', [$yStart, $yEnd])
                                ->orWhere('fecha_fabricacion', 'like', "{$selectedYear}%")
                                ->orWhere(function ($q2) use ($yStart, $yEnd, $hasFechaPlaneacion) {
                                    if ($hasFechaPlaneacion) {
                                        $q2->whereNull('fecha_planeacion');
                                    }
                                    $q2->whereNull('fecha_creacion')
                                        ->whereNull('fecha_envio_maquila')
                                        ->where(function ($q3) {
                                            $q3->whereNull('fecha_fabricacion')->orWhere('fecha_fabricacion', '');
                                        })
                                        ->whereBetween('created_at', ["{$yStart} 00:00:00", "{$yEnd} 23:59:59"]);
                                });
                        });
                    };

                    $cutoffDestruccion = $now->format('Y-m') . '-31';
                    $urgentesExpr = $hasPrioridad
                        ? "COUNT(CASE WHEN estado IN ('PLANEADA', 'POR GENERAR') AND UPPER(COALESCE(prioridad, '')) IN ('CRITICA', 'ALTA') THEN 1 END) as urgentes,"
                        : "0 as urgentes,";

                    $kpiRaw = $applyYearFilter(DB::table('maquila_production_orders')->whereNull('deleted_at'))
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

                    $resolvedKpis = $kpis;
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

                    $maqRows = $applyYearFilter(
                        DB::table('maquila_production_orders as mpo')
                            ->leftJoin('maquiladores as m', 'm.id', '=', 'mpo.maquilador_id')
                            ->whereNull('mpo.deleted_at')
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

                $kpis = $kpiAndMaq['kpis'];
                $maquiladorStats = $kpiAndMaq['maquiladorStats'];

                // 5. Próximas Fechas Estimadas de Producción (desde Planeación)
                if ($hasFechaEstProd) {
                    $upcomingEstimated = MaquilaProductionOrder::with('maquilador:id,nombre')
                        ->whereNotNull('fecha_estimada_produccion')
                        ->whereIn('estado', ['PLANEADA', 'POR GENERAR', 'OP CREADA', 'OP EN PRODUCCION'])
                        ->orderBy('fecha_estimada_produccion')
                        ->limit(6)
                        ->get();
                }

                // 6. Radar de Órdenes Activas (con items.deliveries precargado para evitar N+1)
                $activeOrders = MaquilaProductionOrder::with(['maquilador:id,nombre', 'items.deliveries'])
                    ->whereNotIn('estado', ['BR CERRADO', 'liquidada', 'cerrada_tecnicamente', 'BR DESTRUIDO', 'anulada'])
                    ->orderByDesc('updated_at')
                    ->limit(12)
                    ->get();
            } catch (\Throwable $e) {
                // Fallback silencioso para no romper el dashboard en despliegues parciales
            }
        }

        // Distribución del Pipeline por Etapa (mismos colores oficiales del Gantt y Calendario)
        $stageDistribution = [
            ['key' => 'PLANEADA', 'label' => 'Planeadas', 'count' => $kpis['planeadas'], 'color' => $stageDefs['PLANEADA']['color'] ?? '#6366F1'],
            ['key' => 'POR GENERAR', 'label' => 'En Generación', 'count' => $kpis['por_generar'], 'color' => $stageDefs['POR GENERAR']['color'] ?? '#0EA5E9'],
            ['key' => 'OP CREADA', 'label' => 'OP Creadas', 'count' => $kpis['op_creada'], 'color' => $stageDefs['OP CREADA']['color'] ?? '#64748B'],
            ['key' => 'OP EN PRODUCCION', 'label' => 'En Producción', 'count' => $kpis['en_produccion'], 'color' => $stageDefs['OP EN PRODUCCION']['color'] ?? '#F59E0B'],
            ['key' => 'OP TERMINADA - BR PENDIENTE', 'label' => 'BR Pendiente', 'count' => $kpis['br_pendiente'], 'color' => $stageDefs['OP TERMINADA - BR PENDIENTE']['color'] ?? '#A855F7'],
            ['key' => 'BR REVISION DT', 'label' => 'Revisión DT', 'count' => $kpis['br_dt'], 'color' => $stageDefs['BR REVISION DT']['color'] ?? '#3B82F6'],
            ['key' => 'BR REVISION CALIDAD', 'label' => 'Revisión QA', 'count' => $kpis['br_qa'], 'color' => $stageDefs['BR REVISION CALIDAD']['color'] ?? '#06B6D4'],
            ['key' => 'BR CERRADO', 'label' => 'BR Cerrados', 'count' => $kpis['br_cerrado'], 'color' => $stageDefs['BR CERRADO']['color'] ?? '#10B981'],
        ];

        $auditLogs = collect();
        try {
            if ($schemaFlags['has_audit_logs']) {
                $auditLogs = AuditLog::with(['user', 'signerUser', 'onBehalfOfUser'])->latest()->take(8)->get();
                AuditLog::preloadHumanContext($auditLogs);
            }
        } catch (\Throwable $e) {}

        return view('dashboard', compact(
            'kpis',
            'selectedYear',
            'availableYears',
            'monthlySeries',
            'stageDistribution',
            'maquiladorStats',
            'upcomingEstimated',
            'activeOrders',
            'stageDefs',
            'auditLogs'
        ));
    }
}
