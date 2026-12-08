<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\MaquilaItem;
use App\Models\MaquilaOrderStageLog;
use App\Models\MaquilaProductionOrder;
use App\Models\Maquilador;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ProduccionController extends Controller
{
    /**
     * Garantiza que existan las columnas de Planeación y la tabla maquila_order_stage_logs.
     */
    protected function ensurePlanningSchema(): void
    {
        Cache::remember('aurotrace_produccion_planning_schema_v6', 86400, function () {
            try {
                if (Schema::hasTable('maquila_production_orders')) {
                    Schema::table('maquila_production_orders', function ($table) {
                        if (!Schema::hasColumn('maquila_production_orders', 'fecha_planeacion')) {
                            $table->date('fecha_planeacion')->nullable();
                        }
                        if (!Schema::hasColumn('maquila_production_orders', 'fecha_estimada_produccion')) {
                            $table->date('fecha_estimada_produccion')->nullable();
                        }
                        if (!Schema::hasColumn('maquila_production_orders', 'prioridad')) {
                            $table->string('prioridad', 20)->nullable()->default('MEDIA');
                        }
                        if (!Schema::hasColumn('maquila_production_orders', 'fecha_paso_generacion')) {
                            $table->timestamp('fecha_paso_generacion')->nullable();
                        }
                    });

                    try {
                        if (DB::getDriverName() === 'pgsql') {
                            DB::statement('ALTER TABLE "maquila_production_orders" DROP CONSTRAINT IF EXISTS "maquila_production_orders_estado_check"');
                            DB::statement('ALTER TABLE "maquila_production_orders" DROP CONSTRAINT IF EXISTS "maquila_production_orders_numero_odm_unique"');
                            DB::statement('DROP INDEX IF EXISTS "maquila_production_orders_numero_odm_unique"');
                            DB::statement('ALTER TABLE "maquila_production_orders" ALTER COLUMN "numero_odm" DROP NOT NULL');
                            DB::statement('ALTER TABLE "maquila_production_orders" ALTER COLUMN "fecha_creacion" DROP NOT NULL');
                            DB::statement('ALTER TABLE "maquila_production_orders" ALTER COLUMN "estado" TYPE VARCHAR(60)');
                        }
                    } catch (\Throwable $e) {
                        Log::warning('ensurePlanningSchema alter notice: ' . $e->getMessage());
                    }
                }

                if (Schema::hasTable('maquila_items')) {
                    try {
                        if (DB::getDriverName() === 'pgsql') {
                            DB::statement('ALTER TABLE "maquila_items" ALTER COLUMN "lote_fisico" DROP NOT NULL');
                        }
                    } catch (\Throwable $e) {
                        Log::warning('ensurePlanningSchema maquila_items alter notice: ' . $e->getMessage());
                    }
                }

                if (Schema::hasTable('maquiladores')) {
                    try {
                        // 1. Retirar ÚNICAMENTE "QOPPA" exacto (mantener "QOPPA PHARMA" activo)
                        DB::statement("UPDATE maquiladores SET activo = false, deleted_at = NOW(), updated_at = NOW() WHERE UPPER(TRIM(nombre)) = 'QOPPA'");
                        DB::statement("UPDATE maquiladores SET activo = true, deleted_at = NULL, updated_at = NOW() WHERE UPPER(TRIM(nombre)) = 'QOPPA PHARMA'");

                        // 2. Renombrar AUROFARMA MAQUILADOR GENERAL -> LABORATORIOS AUROFARMA
                        $existingLabAuro = DB::table('maquiladores')->whereRaw("UPPER(TRIM(nombre)) = 'LABORATORIOS AUROFARMA'")->first();
                        $oldGeneral = DB::table('maquiladores')->whereRaw("UPPER(TRIM(nombre)) LIKE '%MAQUILADOR GENERAL%'")->first();
                        if ($oldGeneral) {
                            if ($existingLabAuro && $existingLabAuro->id !== $oldGeneral->id) {
                                DB::table('maquila_production_orders')
                                    ->where('maquilador_id', $oldGeneral->id)
                                    ->update(['maquilador_id' => $existingLabAuro->id]);
                                DB::statement("UPDATE maquiladores SET activo = false, deleted_at = NOW(), updated_at = NOW() WHERE id = ?", [$oldGeneral->id]);
                            } else {
                                DB::statement("UPDATE maquiladores SET nombre = 'LABORATORIOS AUROFARMA', activo = true, deleted_at = NULL, updated_at = NOW() WHERE id = ?", [$oldGeneral->id]);
                            }
                        } elseif (!$existingLabAuro) {
                            DB::statement(
                                "INSERT INTO maquiladores (nombre, activo, certificado_bpm_ica_vigente_hasta, created_at, updated_at) VALUES (?, true, ?, NOW(), NOW())",
                                ['LABORATORIOS AUROFARMA', Carbon::now()->addMonths(24)->toDateString()]
                            );
                        } else {
                            DB::statement("UPDATE maquiladores SET activo = true, deleted_at = NULL, updated_at = NOW() WHERE id = ?", [$existingLabAuro->id]);
                        }

                        // 3. Agregar HERBARIO LAB SAS
                        $herbario = DB::table('maquiladores')->whereRaw("UPPER(TRIM(nombre)) = 'HERBARIO LAB SAS'")->first();
                        if ($herbario) {
                            DB::statement("UPDATE maquiladores SET activo = true, deleted_at = NULL, updated_at = NOW() WHERE id = ?", [$herbario->id]);
                        } else {
                            DB::statement(
                                "INSERT INTO maquiladores (nombre, activo, certificado_bpm_ica_vigente_hasta, created_at, updated_at) VALUES (?, true, ?, NOW(), NOW())",
                                ['HERBARIO LAB SAS', Carbon::now()->addMonths(12)->toDateString()]
                            );
                        }

                        Cache::forget('maquila_active_maquiladores_list');
                        Cache::forget('maquiladores_activos_v1');
                        Cache::forget('aurotrace_product_maquiladores_names_v1');
                    } catch (\Throwable $e) {
                        Log::warning('ensurePlanningSchema maquiladores sync notice: ' . $e->getMessage());
                    }
                }

                if (!Schema::hasTable('maquila_order_stage_logs')) {
                    Schema::create('maquila_order_stage_logs', function ($table) {
                        $table->id();
                        $table->unsignedBigInteger('maquila_production_order_id');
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
            } catch (\Throwable $e) {
                Log::warning('ensurePlanningSchema error: ' . $e->getMessage());
            }

            return true;
        });
    }

    /**
     * Guardia de acceso al bloque PRODUCCIÓN (mismo permiso que Maquilas Externas / Admin).
     */
    protected function authorizeProductionAccess(bool $write = false): void
    {
        $user = Auth::user();
        if (!$user) {
            abort(403, 'Debe iniciar sesión.');
        }

        if ($write && $user->isQualityUser() && !$user->hasRole(['admin', 'ADMIN', 'Administrador'])) {
            abort(403, 'Acceso Denegado: Su usuario de Calidad solo tiene permisos de lectura en Producción.');
        }

        $grantedOverrides = $user->getCustomPermissionArrays()['grant'] ?? [];
        $isRestrictedProfile = $user->hasRole('Analista de Producción') || $user->isQualityUser();

        $allowed = $user->isAdmin()
            || ($user->hasPermission('acceso_maquilas_externas') && !$isRestrictedProfile)
            || in_array('acceso_maquilas_externas', $grantedOverrides, true);

        if (!$allowed) {
            abort(403, 'No tiene permisos para acceder al módulo de Producción.');
        }
    }

    /**
     * Obtiene el listado limpio de maquiladores activos (cacheado 5 min para evitar queries en Supabase).
     */
    protected function getActiveMaquiladores()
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
                Log::warning('Error cargando maquiladores: ' . $e->getMessage());
                return collect();
            }
        });
    }

    /**
     * SUBPÁGINA 1: Dashboard de Producción + Diagrama de Gantt Multi-Etapa + 4 Resúmenes.
     */
    public function dashboard(Request $request)
    {
        $this->authorizeProductionAccess(false);
        $this->ensurePlanningSchema();

        $stageDefs = MaquilaOrderStageLog::stageDefinitions();
        $maquiladores = $this->getActiveMaquiladores();

        // 1. Filtro de Año para KPIs (por año o todo el histórico)
        $rawKpiYear = trim((string) $request->query('kpi_year', 'all'));
        $kpiYear = (ctype_digit($rawKpiYear) && (int) $rawKpiYear >= 2000 && (int) $rawKpiYear <= 2100)
            ? (string) ((int) $rawKpiYear)
            : 'all';

        $cacheVer = MaquilaProductionOrder::cacheVersion();

        // 1. Años disponibles (cacheado y compartido por versión)
        $availableKpiYears = Cache::remember("aurotrace_prod_available_years_{$cacheVer}", 120, function () {
            $yearDates = DB::table('maquila_production_orders')
                ->whereNull('deleted_at')
                ->select('fecha_planeacion', 'fecha_creacion', 'fecha_envio_maquila', 'fecha_fabricacion', 'created_at')
                ->get();

            $kpiYearsSet = [Carbon::now()->year => true];
            foreach ($yearDates as $row) {
                foreach (['fecha_planeacion', 'fecha_creacion', 'fecha_envio_maquila', 'fecha_fabricacion', 'created_at'] as $col) {
                    $val = $row->{$col} ?? null;
                    if (!empty($val) && preg_match('/^(\d{4})/', (string) $val, $m)) {
                        $y = (int) $m[1];
                        if ($y >= 2000 && $y <= 2100) {
                            $kpiYearsSet[$y] = true;
                            break;
                        }
                    }
                }
            }
            $years = array_keys($kpiYearsSet);
            rsort($years);

            return $years;
        });

        // 1B. KPIs globales + volúmenes planeados consolidados en 1 sola consulta SQL cacheada
        $kpiBundle = Cache::remember("aurotrace_prod_kpis_{$cacheVer}_{$kpiYear}", 120, function () use ($kpiYear) {
            $cutoffDestruccion = Carbon::now()->format('Y-m') . '-31';
            $kpiQuery = DB::table('maquila_production_orders')
                ->whereNull('deleted_at');

            if ($kpiYear !== 'all') {
                $yStart = "{$kpiYear}-01-01";
                $yEnd = "{$kpiYear}-12-31";
                $kpiQuery->where(function ($q) use ($kpiYear, $yStart, $yEnd) {
                    $q->whereBetween('fecha_planeacion', [$yStart, $yEnd])
                        ->orWhereBetween('fecha_creacion', [$yStart, $yEnd])
                        ->orWhereBetween('fecha_envio_maquila', [$yStart, $yEnd])
                        ->orWhere('fecha_fabricacion', 'like', "{$kpiYear}%")
                        ->orWhere(function ($q2) use ($yStart, $yEnd) {
                            $q2->whereNull('fecha_planeacion')
                                ->whereNull('fecha_creacion')
                                ->whereNull('fecha_envio_maquila')
                                ->where(function ($q3) {
                                    $q3->whereNull('fecha_fabricacion')->orWhere('fecha_fabricacion', '');
                                })
                                ->whereBetween('created_at', ["{$yStart} 00:00:00", "{$yEnd} 23:59:59"]);
                        });
                });
            }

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

            // Volúmenes planeados totales en 1 sola consulta agregada (independiente del año seleccionado)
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

        $kpis = $kpiBundle['kpis'];
        $volumenPlaneadoKg = $kpiBundle['volumen_kg'];
        $volumenPlaneadoL = $kpiBundle['volumen_l'];

        // 2. Datos del Diagrama de Gantt (SOLO órdenes nuevas que tengan registros en maquila_order_stage_logs)
        $ganttOrders = MaquilaProductionOrder::with(['maquilador:id,nombre', 'items', 'stageLogs'])
            ->whereHas('stageLogs')
            ->orderByDesc('id')
            ->get();

        $now = Carbon::now();
        $ganttData = [];

        foreach ($ganttOrders as $order) {
            $entry = $this->buildOrderTimelineEntry($order, $stageDefs, $now, false);
            if ($entry !== null) {
                $ganttData[] = $entry;
            }
        }

        // 3. Resúmenes inferiores (4 bloques articulados)
        $resumenPlaneacion = MaquilaProductionOrder::with(['maquilador:id,nombre', 'items'])
            ->planeadas()
            ->orderByRaw("CASE UPPER(COALESCE(prioridad, 'MEDIA')) WHEN 'CRITICA' THEN 1 WHEN 'ALTA' THEN 2 WHEN 'MEDIA' THEN 3 ELSE 4 END")
            ->latest('id')
            ->limit(6)
            ->get();

        $resumenGeneracion = MaquilaProductionOrder::with(['maquilador:id,nombre', 'items'])
            ->porGenerar()
            ->orderByRaw("CASE UPPER(COALESCE(prioridad, 'MEDIA')) WHEN 'CRITICA' THEN 1 WHEN 'ALTA' THEN 2 WHEN 'MEDIA' THEN 3 ELSE 4 END")
            ->latest('id')
            ->limit(6)
            ->get();

        $resumenControlOp = MaquilaProductionOrder::with(['maquilador:id,nombre', 'items.deliveries'])
            ->enControlOp()
            ->whereIn('estado', ['OP CREADA', 'borrador', 'OP EN PRODUCCION', 'enviada_a_maquila', 'en_proceso', 'entrega_parcial'])
            ->latest('id')
            ->limit(6)
            ->get();

        $resumenBatchRecords = MaquilaProductionOrder::with(['maquilador:id,nombre'])
            ->enControlOp()
            ->whereIn('estado', ['OP TERMINADA - BR PENDIENTE', 'BR REVISION DT', 'BR REVISION CALIDAD', 'BR ABIERTO', 'BR CERRADO'])
            ->latest('updated_at')
            ->limit(6)
            ->get();

        return view('produccion.dashboard', compact(
            'kpis',
            'kpiYear',
            'availableKpiYears',
            'stageDefs',
            'maquiladores',
            'ganttData',
            'resumenPlaneacion',
            'volumenPlaneadoKg',
            'volumenPlaneadoL',
            'resumenGeneracion',
            'resumenControlOp',
            'resumenBatchRecords'
        ));
    }

    /**
     * Parsea de forma segura fechas en formatos Y-m-d, Y-m, Carbon o DateTime.
     * Retorna [Carbon $date, bool $isMonthOnly] o null si no es válida.
     */
    protected function parseSafeDate($value): ?array
    {
        if (empty($value)) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return [Carbon::instance($value), false];
        }

        $str = trim((string) $value);
        if ($str === '' || strtolower($str) === 'null') {
            return null;
        }

        try {
            if (preg_match('/^(\d{4})-(\d{2})$/', $str, $m)) {
                return [Carbon::create((int) $m[1], (int) $m[2], 1, 0, 0, 0), true];
            }
            if (preg_match('/^(\d{2})\/(\d{4})$/', $str, $m)) {
                return [Carbon::create((int) $m[2], (int) $m[1], 1, 0, 0, 0), true];
            }
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $str)) {
                return [Carbon::createFromFormat('Y-m-d', $str)->startOfDay(), false];
            }

            return [Carbon::parse($str), false];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Construye la estructura multi-etapa (sincronizada con el Gantt) para una orden.
     * Si $includeHistoricFallback = true, reconstruye también etapas de lotes históricos sin stageLogs.
     */
    protected function buildOrderTimelineEntry(
        MaquilaProductionOrder $order,
        array $stageDefs,
        Carbon $now,
        bool $includeHistoricFallback = false
    ): ?array {
        $currentStage = MaquilaOrderStageLog::canonicalStage($order->estado);
        $terminalStages = ['BR CERRADO', 'BR DESTRUIDO', 'ANULADA'];
        $hasStageLogs = $order->stageLogs && $order->stageLogs->isNotEmpty();

        $rawStages = [];
        $monthOnlySingle = false;

        if ($hasStageLogs) {
            // 1. Extraer cada etapa en estricto orden de flujo (id ASC: Planeada -> En Generación -> OP Creada -> ...)
            foreach ($order->stageLogs->sortBy('id')->values() as $log) {
                $stageKey = MaquilaOrderStageLog::canonicalStage($log->estado);
                $start = Carbon::parse($log->started_at);

                // Respetar la fecha oficial digitada por el usuario para cada etapa clave
                if ($stageKey === 'PLANEADA' && !empty($order->fecha_planeacion)) {
                    $start = Carbon::parse($order->fecha_planeacion)->startOfDay();
                } elseif ($stageKey === 'OP CREADA' && !empty($order->fecha_creacion)) {
                    $start = Carbon::parse($order->fecha_creacion)->startOfDay();
                } elseif ($stageKey === 'OP EN PRODUCCION' && !empty($order->fecha_envio_maquila)) {
                    $start = Carbon::parse($order->fecha_envio_maquila)->startOfDay();
                } elseif ($stageKey === 'BR REVISION DT' && !empty($order->fecha_llegada_br)) {
                    $start = Carbon::parse($order->fecha_llegada_br)->startOfDay();
                } elseif ($stageKey === 'BR REVISION CALIDAD' && !empty($order->fecha_revision_dt)) {
                    $start = Carbon::parse($order->fecha_revision_dt);
                } elseif ($stageKey === 'BR CERRADO' && !empty($order->fecha_liberacion_br)) {
                    $start = Carbon::parse($order->fecha_liberacion_br)->startOfDay();
                }

                $rawStages[] = [
                    'stage' => $stageKey,
                    'start' => $start,
                    'ended_at' => $log->ended_at ? Carbon::parse($log->ended_at) : null,
                    'is_active' => is_null($log->ended_at),
                ];
            }
        } elseif ($includeHistoricFallback) {
            // Reconstrucción cronológica de lotes históricos a partir de sus fechas reales registradas
            $candidates = [
                ['PLANEADA', $order->fecha_planeacion],
                ['POR GENERAR', $order->fecha_paso_generacion],
                ['OP CREADA', $order->fecha_creacion],
                ['OP EN PRODUCCION', $order->fecha_envio_maquila],
                ['BR REVISION DT', $order->fecha_llegada_br],
                ['BR REVISION CALIDAD', $order->fecha_revision_dt],
                ['BR CERRADO', $order->fecha_liberacion_br],
                ['BR DESTRUIDO', $order->fecha_destruccion_ejecutada],
            ];

            $hasProdStart = !empty($order->fecha_creacion) || !empty($order->fecha_envio_maquila);
            $hasLaterBr = !empty($order->fecha_llegada_br) || !empty($order->fecha_revision_dt) || !empty($order->fecha_liberacion_br);

            foreach ($candidates as [$stageKey, $rawVal]) {
                $parsed = $this->parseSafeDate($rawVal);
                if ($parsed !== null) {
                    $rawStages[] = [
                        'stage' => $stageKey,
                        'start' => $parsed[0],
                        'ended_at' => null,
                        'is_active' => false,
                    ];
                }
            }

            // Si no hay fecha de creación ni envío, usar fecha_fabricacion (puede ser YYYY-MM o YYYY-MM-DD)
            if (!$hasProdStart && !empty($order->fecha_fabricacion)) {
                $parsedFab = $this->parseSafeDate($order->fecha_fabricacion);
                if ($parsedFab !== null) {
                    $fabStage = $hasLaterBr ? 'OP EN PRODUCCION' : $currentStage;
                    array_unshift($rawStages, [
                        'stage' => $fabStage,
                        'start' => $parsedFab[0],
                        'ended_at' => null,
                        'is_active' => !in_array($currentStage, $terminalStages, true),
                    ]);
                    if ($parsedFab[1] && count($rawStages) === 1) {
                        $monthOnlySingle = true;
                    }
                }
            }

            // Fallback absoluto: created_at con el estado actual del lote
            if (empty($rawStages) && !empty($order->created_at)) {
                $rawStages[] = [
                    'stage' => $currentStage,
                    'start' => Carbon::parse($order->created_at)->startOfDay(),
                    'ended_at' => null,
                    'is_active' => !in_array($currentStage, $terminalStages, true),
                ];
            }

            // Marcar último segmento activo solo si el lote NO está cerrado/destruido/anulado
            if (!empty($rawStages)) {
                $lastIdx = count($rawStages) - 1;
                $rawStages[$lastIdx]['is_active'] = !in_array($currentStage, $terminalStages, true);
            }
        }

        if (empty($rawStages)) {
            return null;
        }

        // 2. Garantizar orden monotónico hacia atrás si el usuario digitó una fecha retroactiva
        for ($i = count($rawStages) - 2; $i >= 0; $i--) {
            if ($rawStages[$i]['start']->gt($rawStages[$i + 1]['start'])) {
                $rawStages[$i]['start'] = $rawStages[$i + 1]['start']->copy();
            }
        }

        // 3. Encadenar segmentos contiguos (end[i] = start[i+1], último según estado terminal o actual)
        $segments = [];
        $totalStages = count($rawStages);
        for ($i = 0; $i < $totalStages; $i++) {
            $stageKey = $rawStages[$i]['stage'];
            $start = $rawStages[$i]['start'];
            $isLast = ($i === $totalStages - 1);

            if ($isLast) {
                $isTerminal = in_array($stageKey, $terminalStages, true) || in_array($currentStage, $terminalStages, true);
                if ($monthOnlySingle) {
                    $end = $start->copy()->endOfMonth();
                } elseif (!empty($rawStages[$i]['ended_at'])) {
                    $end = $rawStages[$i]['ended_at']->copy();
                } elseif ($isTerminal) {
                    $end = $start->copy()->endOfDay();
                } else {
                    $end = $now->gt($start) ? $now->copy() : $start->copy()->endOfDay();
                }
            } else {
                $end = $rawStages[$i + 1]['start']->copy();
            }

            if ($end->lt($start)) {
                $end = $start->copy()->endOfDay();
            }

            $durationHours = round($start->diffInMinutes($end) / 60, 1);
            $durationDays = max(1, (int) ceil(max(1, $start->diffInSeconds($end)) / 86400));

            $segments[] = [
                'stage' => $stageKey,
                'label' => $stageDefs[$stageKey]['label'] ?? $stageKey,
                'color' => $stageDefs[$stageKey]['color'] ?? '#64748B',
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
                'start_iso' => $start->toIso8601String(),
                'end_iso' => $end->toIso8601String(),
                'is_active' => $isLast && $rawStages[$i]['is_active'] && !in_array($currentStage, $terminalStages, true),
                'is_month_only' => $monthOnlySingle,
                'days' => $durationDays,
                'hours' => $durationHours,
            ];
        }

        if (empty($segments)) {
            return null;
        }

        $presentaciones = $order->items->map(function ($it) {
            return [
                'codigo_item' => $it->codigo_item,
                'presentacion' => $it->presentacion,
                'cantidad' => (float) $it->cantidad_programada,
                'unidad' => $it->unidad_medida,
                'sdm' => $it->sdm,
            ];
        })->values()->all();

        $firstSegStart = Carbon::parse($segments[0]['start_iso']);
        $estProdParsed = $this->parseSafeDate($order->fecha_estimada_produccion);
        $fechaEstProd = $estProdParsed ? $estProdParsed[0]->format('Y-m-d') : null;

        return [
            'id' => $order->id,
            'maquilador_id' => $order->maquilador_id,
            'maquilador' => $order->maquilador->nombre ?? 'Sin Maquilador',
            'producto' => $order->producto_nombre ?: 'Producto sin nombre',
            'forma_farmaceutica' => $order->forma_farmaceutica,
            'lote' => $order->lote ?: 'Pendiente lote',
            'op' => $order->op ?: 'Sin OP',
            'odm' => $order->numero_odm ?: null,
            'prioridad' => strtoupper((string) ($order->prioridad ?: 'MEDIA')),
            'tamano_lote' => $order->tamano_lote,
            'unidad_medida' => $order->unidad_medida ?: 'KG',
            'estado_actual' => $currentStage,
            'estado_label' => $stageDefs[$currentStage]['label'] ?? $currentStage,
            'has_stage_logs' => $hasStageLogs,
            'fecha_estimada_produccion' => $fechaEstProd,
            'first_date' => $firstSegStart->format('Y-m-d'),
            'sort_timestamp' => $firstSegStart->timestamp,
            'presentaciones' => $presentaciones,
            'segments' => $segments,
            'url' => in_array($currentStage, ['PLANEADA'])
                ? route('produccion.planeacion')
                : (in_array($currentStage, ['POR GENERAR'])
                    ? route('produccion.generacion')
                    : route('maquila.show', $order->id)),
        ];
    }

    /**
     * Construye el payload del Calendario de Producción para cualquier escala temporal
     * (month = 1M, quarter = 3M, half = 6M, year = 1A, all = Multi-Año),
     * sincronizado con el Gantt multi-etapa y ordenado cronológicamente (más antiguas primero).
     */
    protected function buildCalendarPayload(int $year, int $month, string $mode = 'all', string $scale = 'month'): array
    {
        $year = max(2000, min(2100, $year));
        $month = max(1, min(12, $month));
        $mode = $mode === 'gantt' ? 'gantt' : 'all';
        if (!in_array($scale, ['month', 'quarter', 'half', 'year', 'all'], true)) {
            $scale = 'month';
        }

        $stageDefs = MaquilaOrderStageLog::stageDefinitions();
        $now = Carbon::now();

        $query = MaquilaProductionOrder::with(['maquilador', 'items', 'stageLogs'])
            ->orderBy('id');

        if ($mode === 'gantt') {
            $query->whereHas('stageLogs');
        }

        $allOrders = $query->get();

        $yearsSet = [
            $now->year => true,
            $year => true,
        ];

        $monthCounts = [];
        for ($m = 1; $m <= 12; $m++) {
            $monthCounts[$m] = 0;
        }

        $yearStart = Carbon::create($year, 1, 1, 0, 0, 0);
        $yearEnd = Carbon::create($year, 12, 31, 23, 59, 59);

        $entries = [];
        foreach ($allOrders as $order) {
            $entry = $this->buildOrderTimelineEntry($order, $stageDefs, $now, $mode === 'all');
            if ($entry === null || empty($entry['segments'])) {
                continue;
            }

            $orderMin = Carbon::parse($entry['segments'][0]['start_iso']);
            $orderMax = Carbon::parse($entry['segments'][count($entry['segments']) - 1]['end_iso']);

            // Incluir también fecha_estimada_produccion en el rango cubierto por la orden
            if (!empty($entry['fecha_estimada_produccion'])) {
                $estDate = Carbon::createFromFormat('Y-m-d', $entry['fecha_estimada_produccion'])->startOfDay();
                if ($estDate->lt($orderMin)) {
                    $orderMin = $estDate->copy();
                }
                if ($estDate->gt($orderMax)) {
                    $orderMax = $estDate->copy()->endOfDay();
                }
            }

            $startY = max(2000, min(2100, $orderMin->year));
            $endY = max(2000, min(2100, $orderMax->year));
            for ($y = $startY; $y <= $endY; $y++) {
                $yearsSet[$y] = true;
            }

            // Contar actividad por mes dentro del año seleccionado
            if ($orderMin->lte($yearEnd) && $orderMax->gte($yearStart)) {
                $fromM = $orderMin->year < $year ? 1 : $orderMin->month;
                $toM = $orderMax->year > $year ? 12 : $orderMax->month;
                for ($m = $fromM; $m <= $toM; $m++) {
                    $monthCounts[$m]++;
                }
            }

            $entries[] = [
                'entry' => $entry,
                'min' => $orderMin,
                'max' => $orderMax,
            ];
        }

        $availableYears = array_keys($yearsSet);
        sort($availableYears);

        // Calcular ventana temporal según escala (1M, 3M, 6M, 1A, Multi-Año)
        if ($scale === 'month') {
            $rangeStart = Carbon::create($year, $month, 1, 0, 0, 0);
            $rangeEnd = $rangeStart->copy()->endOfMonth()->endOfDay();
        } elseif ($scale === 'quarter') {
            $rangeStart = Carbon::create($year, $month, 1, 0, 0, 0);
            $rangeEnd = $rangeStart->copy()->addMonths(2)->endOfMonth()->endOfDay();
        } elseif ($scale === 'half') {
            $rangeStart = Carbon::create($year, $month, 1, 0, 0, 0);
            $rangeEnd = $rangeStart->copy()->addMonths(5)->endOfMonth()->endOfDay();
        } elseif ($scale === 'year') {
            $rangeStart = Carbon::create($year, 1, 1, 0, 0, 0);
            $rangeEnd = Carbon::create($year, 12, 31, 23, 59, 59);
        } else {
            // 'all' => rango histórico completo (del primer año al último año disponible)
            $minY = $availableYears[0] ?? $year;
            $maxY = $availableYears[count($availableYears) - 1] ?? $year;
            $rangeStart = Carbon::create($minY, 1, 1, 0, 0, 0);
            $rangeEnd = Carbon::create($maxY, 12, 31, 23, 59, 59);
        }

        $ordersInRange = [];
        foreach ($entries as $item) {
            if ($item['min']->lte($rangeEnd) && $item['max']->gte($rangeStart)) {
                $ordersInRange[] = $item['entry'];
            }
        }

        // Ordenar SIEMPRE de más antiguas primero (arriba) a más recientes (abajo)
        usort($ordersInRange, function ($a, $b) {
            $cmp = ($a['sort_timestamp'] ?? 0) <=> ($b['sort_timestamp'] ?? 0);
            return $cmp !== 0 ? $cmp : (($a['id'] ?? 0) <=> ($b['id'] ?? 0));
        });

        return [
            'year' => $year,
            'month' => $month,
            'scale' => $scale,
            'days_in_month' => Carbon::create($year, $month, 1)->daysInMonth,
            'range_start' => $rangeStart->format('Y-m-d'),
            'range_end' => $rangeEnd->format('Y-m-d'),
            'mode' => $mode,
            'available_years' => $availableYears,
            'month_counts' => $monthCounts,
            'total_in_month' => count($ordersInRange),
            'orders' => $ordersInRange,
        ];
    }

    /**
     * SUBPÁGINA 1B: Calendario de Producción (Vista dedicada a pantalla completa,
     * sincronizada con el Diagrama de Gantt y con navegación histórica por años y meses).
     */
    public function calendario(Request $request)
    {
        $this->authorizeProductionAccess(false);
        $this->ensurePlanningSchema();

        $now = Carbon::now();
        $initialYear = (int) $request->query('year', $now->year);
        $initialMonth = (int) $request->query('month', $now->month);
        $initialMode = $request->query('mode') === 'gantt' ? 'gantt' : 'all';
        $initialScale = (string) $request->query('scale', 'month');

        $stageDefs = MaquilaOrderStageLog::stageDefinitions();
        $maquiladores = $this->getActiveMaquiladores();
        $initialPayload = $this->buildCalendarPayload($initialYear, $initialMonth, $initialMode, $initialScale);

        return view('produccion.calendario', compact(
            'stageDefs',
            'maquiladores',
            'initialPayload'
        ));
    }

    /**
     * API JSON: Datos del Calendario de Producción para cualquier año/mes/escala/modo sin recargar página.
     */
    public function calendarioData(Request $request)
    {
        $this->authorizeProductionAccess(false);
        $this->ensurePlanningSchema();

        $now = Carbon::now();
        $year = (int) $request->query('year', $now->year);
        $month = (int) $request->query('month', $now->month);
        $mode = $request->query('mode') === 'gantt' ? 'gantt' : 'all';
        $scale = (string) $request->query('scale', 'month');

        return response()->json($this->buildCalendarPayload($year, $month, $mode, $scale));
    }

    /**
     * SUBPÁGINA 2: Planeación de Producción.
     */
    public function planeacion(Request $request)
    {
        $this->authorizeProductionAccess(false);
        $this->ensurePlanningSchema();

        $search = trim((string) $request->query('buscar', ''));
        $maquiladorFilter = $request->query('maquilador_id');
        $prioridadFilter = $request->query('prioridad');

        $query = MaquilaProductionOrder::with(['maquilador', 'items', 'creator'])
            ->planeadas();

        if ($search !== '') {
            $likeOp = (DB::getDriverName() === 'pgsql') ? 'ILIKE' : 'LIKE';
            $term = "%{$search}%";
            $query->where(function ($q) use ($term, $likeOp) {
                $q->where('producto_nombre', $likeOp, $term)
                    ->orWhere('forma_farmaceutica', $likeOp, $term)
                    ->orWhere('observaciones', $likeOp, $term)
                    ->orWhereHas('maquilador', fn ($m) => $m->where('nombre', $likeOp, $term))
                    ->orWhereHas('items', fn ($it) => $it->where('codigo_item', $likeOp, $term)->orWhere('presentacion', $likeOp, $term));
            });
        }

        if ($maquiladorFilter) {
            $query->where('maquilador_id', $maquiladorFilter);
        }

        if ($prioridadFilter) {
            $query->whereRaw('UPPER(COALESCE(prioridad, \'MEDIA\')) = ?', [strtoupper($prioridadFilter)]);
        }

        $ordenesPlaneadas = $query
            ->orderByRaw("CASE UPPER(COALESCE(prioridad, 'MEDIA')) WHEN 'CRITICA' THEN 1 WHEN 'ALTA' THEN 2 WHEN 'MEDIA' THEN 3 ELSE 4 END")
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $maquiladores = $this->getActiveMaquiladores();

        $stats = [
            'total' => MaquilaProductionOrder::planeadas()->count(),
            'critica' => MaquilaProductionOrder::planeadas()->whereRaw("UPPER(COALESCE(prioridad, '')) = 'CRITICA'")->count(),
            'alta' => MaquilaProductionOrder::planeadas()->whereRaw("UPPER(COALESCE(prioridad, '')) = 'ALTA'")->count(),
            'total_kg' => round((float) MaquilaProductionOrder::planeadas()->where('unidad_medida', 'KG')->sum('tamano_lote'), 2),
            'total_l' => round((float) MaquilaProductionOrder::planeadas()->where('unidad_medida', 'L')->sum('tamano_lote'), 2),
            'en_generacion' => MaquilaProductionOrder::porGenerar()->count(),
        ];

        return view('produccion.planeacion', compact('ordenesPlaneadas', 'maquiladores', 'stats'));
    }

    /**
     * Sanitiza y valida los datos del formulario de Planeación (Crear y Editar).
     */
    protected function validatePlaneacionRequest(Request $request): array
    {
        $rawItems = $request->input('items', []);
        $cleanItems = [];
        if (is_array($rawItems)) {
            foreach ($rawItems as $it) {
                $code = trim((string) ($it['codigo_item'] ?? ''));
                $pres = trim((string) ($it['presentacion'] ?? ''));
                if ($code !== '' || $pres !== '') {
                    $cant = isset($it['cantidad_programada']) && is_numeric($it['cantidad_programada']) && (float) $it['cantidad_programada'] > 0
                        ? (float) $it['cantidad_programada']
                        : 1.0;
                    $cleanItems[] = [
                        'codigo_item' => strtoupper($code ?: 'GEN-ITEM'),
                        'presentacion' => strtoupper($pres ?: ($request->input('producto_nombre') ?: 'PRESENTACIÓN')),
                        'cantidad_programada' => $cant,
                        'unidad_medida' => !empty($it['unidad_medida']) ? strtoupper(trim($it['unidad_medida'])) : 'UND',
                    ];
                }
            }
        }
        $request->merge(['items' => $cleanItems]);

        $prodId = $request->input('producto_id');
        if (empty($prodId) || !is_numeric($prodId) || !Product::where('id', $prodId)->exists()) {
            $request->merge(['producto_id' => null]);
        }

        return $request->validate([
            'fecha_planeacion' => 'required|date',
            'fecha_estimada_produccion' => 'nullable|date',
            'producto_nombre' => 'required|string|max:255',
            'producto_id' => 'nullable|integer',
            'prioridad' => 'required|in:CRITICA,ALTA,MEDIA,BAJA',
            'forma_farmaceutica' => 'nullable|string|max:150',
            'tamano_lote' => 'required|numeric|min:0.001',
            'tamano_lote_unidad' => 'required|in:KG,L',
            'vigencia_meses' => 'required|integer|min:1|max:120',
            'maquilador_id' => 'required|exists:maquiladores,id',
            'observaciones' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.codigo_item' => 'required|string|max:100',
            'items.*.presentacion' => 'required|string|max:255',
            'items.*.cantidad_programada' => 'required|numeric|min:0.001',
            'items.*.unidad_medida' => 'required|string|max:30',
        ], [
            'tamano_lote_unidad.in' => 'El tamaño de lote únicamente puede estar en KG o L.',
            'items.required' => 'Debe agregar al menos una presentación.',
            'items.min' => 'Debe agregar al menos una presentación.',
        ]);
    }

    /**
     * Guarda una nueva orden en Planeación (estado PLANEADA).
     */
    public function storePlaneacion(Request $request)
    {
        $this->authorizeProductionAccess(true);
        $this->ensurePlanningSchema();

        $validated = $this->validatePlaneacionRequest($request);

        DB::beginTransaction();
        try {
            $order = MaquilaProductionOrder::create([
                'fecha_planeacion' => $validated['fecha_planeacion'],
                'fecha_estimada_produccion' => $validated['fecha_estimada_produccion'] ?? null,
                'fecha_creacion' => $validated['fecha_planeacion'],
                'producto_nombre' => strtoupper(trim($validated['producto_nombre'])),
                'producto_id' => $validated['producto_id'] ?? null,
                'prioridad' => strtoupper($validated['prioridad']),
                'forma_farmaceutica' => !empty($validated['forma_farmaceutica']) ? strtoupper(trim($validated['forma_farmaceutica'])) : null,
                'tamano_lote' => (float) $validated['tamano_lote'],
                'unidad_medida' => strtoupper($validated['tamano_lote_unidad']),
                'vigencia_meses' => (int) $validated['vigencia_meses'],
                'maquilador_id' => $validated['maquilador_id'],
                'tipo_producto' => 'producto_terminado',
                'estado' => 'PLANEADA',
                'usuario_creador_id' => Auth::id(),
                'observaciones' => $validated['observaciones'] ?? null,
            ]);

            foreach ($validated['items'] as $itemData) {
                MaquilaItem::create([
                    'maquila_production_order_id' => $order->id,
                    'codigo_item' => $itemData['codigo_item'],
                    'descripcion_producto' => $order->producto_nombre,
                    'forma_farmaceutica' => $order->forma_farmaceutica,
                    'lote_fisico' => 'PENDIENTE',
                    'presentacion' => $itemData['presentacion'],
                    'cantidad_programada' => (float) $itemData['cantidad_programada'],
                    'unidad_medida' => $itemData['unidad_medida'],
                ]);
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'CREACION_PLANEACION_PRODUCCION',
                'model_type' => MaquilaProductionOrder::class,
                'model_id' => $order->id,
                'reason' => substr("Creación de Planeación #{$order->id} ({$order->producto_nombre}, Prioridad: {$order->prioridad}, Lote: {$order->tamano_lote} {$order->unidad_medida}).", 0, 250),
                'new_values' => json_encode([
                    'estado' => 'PLANEADA',
                    'producto' => $order->producto_nombre,
                    'prioridad' => $order->prioridad,
                    'fecha_estimada_produccion' => $validated['fecha_estimada_produccion'] ?? null,
                    'tamano_lote' => $order->tamano_lote . ' ' . $order->unidad_medida,
                ]),
                'ip_address' => $request->ip(),
            ]);

            DB::commit();

            return redirect()->route('produccion.planeacion')
                ->with('success', "Planeación #{$order->id} ({$order->producto_nombre}) registrada correctamente.");
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error creando planeación: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Error al guardar la planeación: ' . $e->getMessage());
        }
    }

    /**
     * Actualiza una orden existente en estado PLANEADA.
     */
    public function updatePlaneacion(Request $request, $id)
    {
        $this->authorizeProductionAccess(true);
        $this->ensurePlanningSchema();

        $order = MaquilaProductionOrder::with('items')->findOrFail($id);
        if ($order->estado !== 'PLANEADA') {
            return back()->with('error', 'Solo se pueden editar órdenes que aún estén en estado PLANEADA.');
        }

        $validated = $this->validatePlaneacionRequest($request);

        $oldValues = [
            'fecha_planeacion' => $order->fecha_planeacion ? $order->fecha_planeacion->format('Y-m-d') : null,
            'fecha_estimada_produccion' => $order->fecha_estimada_produccion ? $order->fecha_estimada_produccion->format('Y-m-d') : null,
            'producto_nombre' => $order->producto_nombre,
            'prioridad' => $order->prioridad,
            'maquilador_id' => $order->maquilador_id,
            'tamano_lote' => $order->tamano_lote . ' ' . $order->unidad_medida,
            'vigencia_meses' => $order->vigencia_meses,
            'observaciones' => $order->observaciones,
        ];

        DB::beginTransaction();
        try {
            $order->update([
                'fecha_planeacion' => $validated['fecha_planeacion'],
                'fecha_estimada_produccion' => $validated['fecha_estimada_produccion'] ?? null,
                'fecha_creacion' => $validated['fecha_planeacion'],
                'producto_nombre' => strtoupper(trim($validated['producto_nombre'])),
                'producto_id' => $validated['producto_id'] ?? null,
                'prioridad' => strtoupper($validated['prioridad']),
                'forma_farmaceutica' => !empty($validated['forma_farmaceutica']) ? strtoupper(trim($validated['forma_farmaceutica'])) : null,
                'tamano_lote' => (float) $validated['tamano_lote'],
                'unidad_medida' => strtoupper($validated['tamano_lote_unidad']),
                'vigencia_meses' => (int) $validated['vigencia_meses'],
                'maquilador_id' => $validated['maquilador_id'],
                'observaciones' => $validated['observaciones'] ?? null,
            ]);

            $order->items()->delete();
            foreach ($validated['items'] as $itemData) {
                MaquilaItem::create([
                    'maquila_production_order_id' => $order->id,
                    'codigo_item' => $itemData['codigo_item'],
                    'descripcion_producto' => $order->producto_nombre,
                    'forma_farmaceutica' => $order->forma_farmaceutica,
                    'lote_fisico' => 'PENDIENTE',
                    'presentacion' => $itemData['presentacion'],
                    'cantidad_programada' => (float) $itemData['cantidad_programada'],
                    'unidad_medida' => $itemData['unidad_medida'],
                ]);
            }

            MaquilaOrderStageLog::where('maquila_production_order_id', $order->id)
                ->where('estado', 'PLANEADA')
                ->update([
                    'started_at' => Carbon::parse($validated['fecha_planeacion'])->startOfDay(),
                ]);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'EDICION_PLANEACION_PRODUCCION',
                'model_type' => MaquilaProductionOrder::class,
                'model_id' => $order->id,
                'reason' => substr("Actualización de Planeación #{$order->id} ({$order->producto_nombre}, Prioridad: {$order->prioridad}).", 0, 250),
                'old_values' => json_encode($oldValues),
                'new_values' => json_encode([
                    'fecha_planeacion' => $validated['fecha_planeacion'],
                    'fecha_estimada_produccion' => $validated['fecha_estimada_produccion'] ?? null,
                    'producto_nombre' => $order->producto_nombre,
                    'prioridad' => $order->prioridad,
                    'maquilador_id' => $order->maquilador_id,
                    'tamano_lote' => $order->tamano_lote . ' ' . $order->unidad_medida,
                    'vigencia_meses' => $order->vigencia_meses,
                    'observaciones' => $order->observaciones,
                ]),
                'ip_address' => $request->ip(),
            ]);

            DB::commit();

            return redirect()->route('produccion.planeacion')
                ->with('success', "Planeación #{$order->id} ({$order->producto_nombre}) actualizada correctamente.");
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error actualizando planeación: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Error al actualizar la planeación: ' . $e->getMessage());
        }
    }

    /**
     * Pasa una orden de PLANEADA -> POR GENERAR (la envía a la subpágina Generación).
     */
    public function enviarAGeneracion(Request $request, $id)
    {
        $this->authorizeProductionAccess(true);
        $this->ensurePlanningSchema();

        $order = MaquilaProductionOrder::findOrFail($id);
        if ($order->estado !== 'PLANEADA') {
            return back()->with('error', 'Solo las órdenes en estado PLANEADA pueden enviarse a Generación.');
        }

        $order->update([
            'estado' => 'POR GENERAR',
            'fecha_paso_generacion' => now(),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'PASE_A_GENERACION_OP',
            'model_type' => MaquilaProductionOrder::class,
            'model_id' => $order->id,
            'reason' => substr("Orden planeada #{$order->id} ({$order->producto_nombre}) enviada a Generación.", 0, 250),
            'old_values' => json_encode(['estado' => 'PLANEADA']),
            'new_values' => json_encode(['estado' => 'POR GENERAR']),
            'ip_address' => $request->ip(),
        ]);

        return redirect()->route('produccion.generacion')
            ->with('success', "La orden #{$order->id} ({$order->producto_nombre}) fue enviada al módulo de Generación.");
    }

    /**
     * Elimina una orden que aún está en estado PLANEADA.
     */
    public function destroyPlaneacion(Request $request, $id)
    {
        $this->authorizeProductionAccess(true);
        $order = MaquilaProductionOrder::findOrFail($id);

        if (!in_array($order->estado, ['PLANEADA', 'POR GENERAR'], true)) {
            return back()->with('error', 'No se puede eliminar desde Planeación una orden que ya es OP.');
        }

        $nombre = $order->producto_nombre;
        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'ELIMINACION_PLANEACION',
            'model_type' => MaquilaProductionOrder::class,
            'model_id' => $order->id,
            'reason' => substr("Eliminación de orden planeada #{$order->id} ({$nombre}).", 0, 250),
            'old_values' => json_encode(['estado' => $order->estado, 'producto' => $nombre]),
            'ip_address' => $request->ip(),
        ]);

        $order->items()->delete();
        $order->stageLogs()->delete();
        $order->forceDelete();

        return back()->with('success', "Planeación ({$nombre}) eliminada correctamente.");
    }

    /**
     * SUBPÁGINA 3: Generación de Órdenes de Producción.
     */
    public function generacion(Request $request)
    {
        $this->authorizeProductionAccess(false);
        $this->ensurePlanningSchema();

        $search = trim((string) $request->query('buscar', ''));
        $maquiladorFilter = $request->query('maquilador_id');

        $query = MaquilaProductionOrder::with(['maquilador', 'items', 'creator'])
            ->porGenerar();

        if ($search !== '') {
            $likeOp = (DB::getDriverName() === 'pgsql') ? 'ILIKE' : 'LIKE';
            $term = "%{$search}%";
            $query->where(function ($q) use ($term, $likeOp) {
                $q->where('producto_nombre', $likeOp, $term)
                    ->orWhere('forma_farmaceutica', $likeOp, $term)
                    ->orWhere('observaciones', $likeOp, $term)
                    ->orWhereHas('maquilador', fn ($m) => $m->where('nombre', $likeOp, $term))
                    ->orWhereHas('items', fn ($it) => $it->where('codigo_item', $likeOp, $term)->orWhere('presentacion', $likeOp, $term));
            });
        }

        if ($maquiladorFilter) {
            $query->where('maquilador_id', $maquiladorFilter);
        }

        $ordenesPorGenerar = $query
            ->orderByRaw("CASE UPPER(COALESCE(prioridad, 'MEDIA')) WHEN 'CRITICA' THEN 1 WHEN 'ALTA' THEN 2 WHEN 'MEDIA' THEN 3 ELSE 4 END")
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $maquiladores = $this->getActiveMaquiladores();

        // Sugerencias automáticas de ODM y Lote por orden
        $year = date('Y');
        $baseOdmCount = MaquilaProductionOrder::enControlOp()->whereYear('fecha_creacion', $year)->count();
        $nextOdmSuggestion = $year . '-' . str_pad((string) ($baseOdmCount + 1), 3, '0', STR_PAD_LEFT);

        $loteSuggestions = [];
        foreach ($ordenesPorGenerar as $ord) {
            $loteSuggestions[$ord->id] = MaquilaProductionOrderController::generarSugerenciaLote($ord->producto_nombre, now());
        }

        $stats = [
            'por_generar' => MaquilaProductionOrder::porGenerar()->count(),
            'planeadas' => MaquilaProductionOrder::planeadas()->count(),
            'op_creadas' => MaquilaProductionOrder::whereIn('estado', ['OP CREADA', 'borrador'])->count(),
        ];

        return view('produccion.generacion', compact(
            'ordenesPorGenerar',
            'maquiladores',
            'nextOdmSuggestion',
            'loteSuggestions',
            'stats'
        ));
    }

    /**
     * Devuelve una orden de POR GENERAR -> PLANEADA si requiere ajuste en planeación.
     */
    public function devolverAPlaneacion(Request $request, $id)
    {
        $this->authorizeProductionAccess(true);
        $order = MaquilaProductionOrder::findOrFail($id);

        if ($order->estado !== 'POR GENERAR') {
            return back()->with('error', 'Solo las órdenes en estado POR GENERAR pueden devolverse a Planeación.');
        }

        $order->update(['estado' => 'PLANEADA']);

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'DEVOLUCION_A_PLANEACION',
            'model_type' => MaquilaProductionOrder::class,
            'model_id' => $order->id,
            'reason' => substr("Orden #{$order->id} ({$order->producto_nombre}) devuelta de Generación a Planeación.", 0, 250),
            'old_values' => json_encode(['estado' => 'POR GENERAR']),
            'new_values' => json_encode(['estado' => 'PLANEADA']),
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "La orden #{$order->id} fue devuelta a Planeación.");
    }

    /**
     * Emite oficialmente la OP desde Generación: completa datos operativos y SDM por presentación -> OP CREADA.
     */
    public function generarOp(Request $request, $id)
    {
        $this->authorizeProductionAccess(true);
        $this->ensurePlanningSchema();

        $order = MaquilaProductionOrder::with('items')->findOrFail($id);
        if ($order->estado !== 'POR GENERAR') {
            return back()->with('error', 'Esta orden ya no se encuentra en estado POR GENERAR.');
        }

        $odmRaw = trim((string) ($request->input('numero_odm') ?: $request->input('numero_odm_valor', '')));
        if ($odmRaw !== '' && !str_starts_with(strtoupper($odmRaw), 'ODM-')) {
            $odmRaw = 'ODM-' . $odmRaw;
        }
        $request->merge(['numero_odm' => strtoupper($odmRaw)]);

        $validated = $request->validate([
            'fecha_creacion' => 'required|date',
            'op' => 'required|string|max:50',
            'numero_odm' => 'required|string|max:100',
            'lote' => 'required|string|max:100',
            'fecha_fabricacion' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'fecha_vencimiento' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'fecha_destruccion_br' => 'nullable|string|max:20',
            'observaciones' => 'nullable|string',
            'items' => 'nullable|array',
            'items.*.sdm' => 'nullable|string|max:100',
        ], [
            'fecha_fabricacion.regex' => 'La fecha de fabricación debe tener formato AAAA-MM.',
            'fecha_vencimiento.regex' => 'La fecha de vencimiento debe tener formato AAAA-MM.',
        ]);

        DB::beginTransaction();
        try {
            $fechaDestruccion = trim((string) ($validated['fecha_destruccion_br'] ?? ''));
            if ($fechaDestruccion === '' && preg_match('/^(\d{4})-(\d{2})$/', $validated['fecha_vencimiento'], $m)) {
                $fechaDestruccion = ((int) $m[1] + 1) . '-' . $m[2];
            }

            $loteUpper = strtoupper(trim($validated['lote']));
            $opUpper = strtoupper(trim($validated['op']));
            $odmUpper = strtoupper(trim($validated['numero_odm']));

            $order->update([
                'fecha_creacion' => $validated['fecha_creacion'],
                'op' => $opUpper,
                'numero_odm' => $odmUpper,
                'lote' => $loteUpper,
                'fecha_fabricacion' => $validated['fecha_fabricacion'],
                'fecha_vencimiento' => $validated['fecha_vencimiento'],
                'fecha_destruccion_br' => $fechaDestruccion,
                'observaciones' => $validated['observaciones'] ?? $order->observaciones,
                'estado' => 'OP CREADA',
            ]);

            $itemsInput = $request->input('items', []);
            foreach ($order->items as $item) {
                $sdmVal = isset($itemsInput[$item->id]['sdm']) ? strtoupper(trim((string) $itemsInput[$item->id]['sdm'])) : $item->sdm;
                $item->update([
                    'sdm' => $sdmVal !== '' ? $sdmVal : null,
                    'lote_fisico' => $loteUpper,
                ]);
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'GENERACION_OP_DESDE_PLANEACION',
                'model_type' => MaquilaProductionOrder::class,
                'model_id' => $order->id,
                'reason' => substr("Generación oficial de OP {$opUpper} (ODM: {$odmUpper}, Lote: {$loteUpper}) desde módulo Generación.", 0, 250),
                'old_values' => json_encode(['estado' => 'POR GENERAR']),
                'new_values' => json_encode([
                    'estado' => 'OP CREADA',
                    'op' => $opUpper,
                    'numero_odm' => $odmUpper,
                    'lote' => $loteUpper,
                ]),
                'ip_address' => $request->ip(),
            ]);

            Cache::forget('maquila_dashboard_kpis_v1');

            DB::commit();

            return redirect()->route('maquila.index')
                ->with('success', "OP {$opUpper} (Lote {$loteUpper}) generada con éxito. Estado actualizado a OP CREADA en Control Órdenes de Producción.");
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error generando OP: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Error al generar la OP: ' . $e->getMessage());
        }
    }
}
