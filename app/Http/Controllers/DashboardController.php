<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\MaquilaOrderStageLog;
use App\Models\MaquilaProductionOrder;
use App\Services\MaquilaKpiService;
use Carbon\Carbon;
use Illuminate\Http\Request;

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
    public function __construct(protected MaquilaKpiService $kpiService)
    {
    }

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
            'total_ordenes'         => 0,
            'planeadas'             => 0,
            'por_generar'           => 0,
            'urgentes'              => 0,
            'op_creada'             => 0,
            'en_produccion'         => 0,
            'br_pendiente'          => 0,
            'br_dt'                 => 0,
            'br_qa'                 => 0,
            'br_cerrado'            => 0,
            'br_abierto'            => 0,
            'br_destruido'          => 0,
            'para_destruccion'      => 0,
            'avg_yield'             => 0.0,
            'yield_in_range_pct'    => 100.0,
            'evaluated_yield_count' => 0,
            'total_kg_planeado'     => 0.0,
            'total_l_planeado'      => 0.0,
            'maquilas_activas'      => 0,
        ];

        $chartYear = $selectedYear !== 'all' ? (int) $selectedYear : $now->year;
        $monthlySeries = [
            'labels'   => ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'],
            'total'    => array_fill(0, 12, 0),
            'cerrados' => array_fill(0, 12, 0),
            'year'     => $chartYear,
        ];

        $maquiladorStats = [];
        $upcomingEstimated = collect();
        $activeOrders = collect();

        $schemaFlags = $this->kpiService->getDashboardSchemaFlags();

        if ($schemaFlags['has_mpo']) {
            try {
                $dateAgg = $this->kpiService->getAvailableYearsAndMonthlySeries(
                    $chartYear,
                    $schemaFlags['has_fecha_planeacion']
                );
                $availableYears = $dateAgg['years'];
                $monthlySeries['total'] = $dateAgg['total'];
                $monthlySeries['cerrados'] = $dateAgg['cerrados'];

                $kpiAndMaq = $this->kpiService->getExecutiveKpisAndMaquiladorStats(
                    $selectedYear,
                    $schemaFlags['has_fecha_planeacion'],
                    $schemaFlags['has_prioridad'],
                    $kpis
                );
                $kpis = $kpiAndMaq['kpis'];
                $maquiladorStats = $kpiAndMaq['maquiladorStats'];

                if ($schemaFlags['has_fecha_est_prod']) {
                    $upcomingEstimated = MaquilaProductionOrder::with('maquilador:id,nombre')
                        ->whereNotNull('fecha_estimada_produccion')
                        ->whereIn('estado', ['PLANEADA', 'POR GENERAR', 'OP CREADA', 'OP EN PRODUCCION'])
                        ->orderBy('fecha_estimada_produccion')
                        ->limit(6)
                        ->get();
                }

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
        } catch (\Throwable $e) {
            // Continuar si la tabla aún no está inicializada
        }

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
