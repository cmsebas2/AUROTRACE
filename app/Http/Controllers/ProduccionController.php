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
        Cache::remember('aurotrace_produccion_planning_schema_v3', 86400, function () {
            try {
                if (Schema::hasTable('maquila_production_orders')) {
                    Schema::table('maquila_production_orders', function ($table) {
                        if (!Schema::hasColumn('maquila_production_orders', 'fecha_planeacion')) {
                            $table->date('fecha_planeacion')->nullable();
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
                        $likeOp = (DB::getDriverName() === 'pgsql') ? 'ILIKE' : 'LIKE';

                        // 1. Retirar QOPPA de la lista activa (sin eliminar órdenes históricas)
                        DB::table('maquiladores')
                            ->where('nombre', $likeOp, '%QOPPA%')
                            ->update([
                                'activo' => false,
                                'deleted_at' => Carbon::now(),
                                'updated_at' => Carbon::now(),
                            ]);

                        // 2. Renombrar AUROFARMA MAQUILADOR GENERAL -> LABORATORIOS AUROFARMA
                        $existingLabAuro = DB::table('maquiladores')->where('nombre', 'LABORATORIOS AUROFARMA')->first();
                        $oldGeneral = DB::table('maquiladores')->where('nombre', $likeOp, '%MAQUILADOR GENERAL%')->first();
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

                        // 3. Agregar HERBARIO LAB SAS
                        $herbario = DB::table('maquiladores')->where('nombre', 'HERBARIO LAB SAS')->first();
                        if ($herbario) {
                            DB::table('maquiladores')
                                ->where('id', $herbario->id)
                                ->update(['activo' => true, 'deleted_at' => null, 'updated_at' => Carbon::now()]);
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
     * Obtiene el listado limpio de maquiladores activos.
     */
    protected function getActiveMaquiladores()
    {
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

        // 1. KPIs globales consolidados (1 sola consulta)
        $cutoffDestruccion = Carbon::now()->format('Y-m') . '-31';
        $kpisRaw = DB::table('maquila_production_orders')
            ->whereNull('deleted_at')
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

        $kpis = [
            'total_general' => (int) ($kpisRaw->total_general ?? 0),
            'planeadas' => (int) ($kpisRaw->planeadas ?? 0),
            'por_generar' => (int) ($kpisRaw->por_generar ?? 0),
            'op_creada' => (int) ($kpisRaw->op_creada ?? 0),
            'en_produccion' => (int) ($kpisRaw->en_produccion ?? 0),
            'br_pendiente' => (int) ($kpisRaw->br_pendiente ?? 0),
            'br_dt' => (int) ($kpisRaw->br_dt ?? 0),
            'br_qa' => (int) ($kpisRaw->br_qa ?? 0),
            'br_cerrado' => (int) ($kpisRaw->br_cerrado ?? 0),
            'br_abierto' => (int) ($kpisRaw->br_abierto ?? 0),
            'br_destruido' => (int) ($kpisRaw->br_destruido ?? 0),
            'total_control_op' => (int) ($kpisRaw->total_control_op ?? 0),
            'para_destruccion' => (int) ($kpisRaw->para_destruccion ?? 0),
            'avg_yield' => round((float) ($kpisRaw->avg_yield ?? 0), 1),
        ];

        // 2. Datos del Diagrama de Gantt (SOLO órdenes nuevas que tengan registros en maquila_order_stage_logs)
        $ganttOrders = MaquilaProductionOrder::with(['maquilador', 'items', 'stageLogs'])
            ->whereHas('stageLogs')
            ->orderByDesc('id')
            ->get();

        $now = Carbon::now();
        $ganttData = [];

        foreach ($ganttOrders as $order) {
            // 1. Extraer cada etapa en estricto orden de flujo (id ASC: Planeada -> En Generación -> OP Creada -> ...)
            $rawStages = [];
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
                    'is_active' => is_null($log->ended_at),
                ];
            }

            if (empty($rawStages)) {
                continue;
            }

            // 2. Garantizar orden monotónico hacia atrás si el usuario digitó una fecha retroactiva
            //    (ej: planeó hoy pero digitó fecha_creacion de OP de un día anterior)
            for ($i = count($rawStages) - 2; $i >= 0; $i--) {
                if ($rawStages[$i]['start']->gt($rawStages[$i + 1]['start'])) {
                    $rawStages[$i]['start'] = $rawStages[$i + 1]['start']->copy();
                }
            }

            // 3. Encadenar segmentos contiguos (end[i] = start[i+1], último = ahora)
            $segments = [];
            $totalStages = count($rawStages);
            for ($i = 0; $i < $totalStages; $i++) {
                $stageKey = $rawStages[$i]['stage'];
                $start = $rawStages[$i]['start'];
                $isLast = ($i === $totalStages - 1);
                $end = $isLast ? $now->copy() : $rawStages[$i + 1]['start']->copy();
                if ($end->lt($start)) {
                    $end = $start->copy();
                }

                $durationHours = round($start->diffInMinutes($end) / 60, 1);
                $durationDays = max(1, (int) ceil($start->diffInSeconds($end) / 86400));

                $segments[] = [
                    'stage' => $stageKey,
                    'label' => $stageDefs[$stageKey]['label'] ?? $stageKey,
                    'color' => $stageDefs[$stageKey]['color'] ?? '#64748B',
                    'start_date' => $start->format('Y-m-d'),
                    'end_date' => $end->format('Y-m-d'),
                    'start_iso' => $start->toIso8601String(),
                    'end_iso' => $end->toIso8601String(),
                    'is_active' => $isLast && $rawStages[$i]['is_active'],
                    'days' => $durationDays,
                    'hours' => $durationHours,
                ];
            }

            if (empty($segments)) {
                continue;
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

            $currentStage = MaquilaOrderStageLog::canonicalStage($order->estado);

            $ganttData[] = [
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
                'presentaciones' => $presentaciones,
                'segments' => $segments,
                'url' => in_array($currentStage, ['PLANEADA'])
                    ? route('produccion.planeacion')
                    : (in_array($currentStage, ['POR GENERAR'])
                        ? route('produccion.generacion')
                        : route('maquila.show', $order->id)),
            ];
        }

        // 3. Resúmenes inferiores (4 bloques articulados)
        $resumenPlaneacion = MaquilaProductionOrder::with(['maquilador', 'items'])
            ->planeadas()
            ->orderByRaw("CASE UPPER(COALESCE(prioridad, 'MEDIA')) WHEN 'CRITICA' THEN 1 WHEN 'ALTA' THEN 2 WHEN 'MEDIA' THEN 3 ELSE 4 END")
            ->latest('id')
            ->limit(6)
            ->get();

        $volumenPlaneadoKg = (float) MaquilaProductionOrder::planeadas()->where('unidad_medida', 'KG')->sum('tamano_lote');
        $volumenPlaneadoL = (float) MaquilaProductionOrder::planeadas()->where('unidad_medida', 'L')->sum('tamano_lote');

        $resumenGeneracion = MaquilaProductionOrder::with(['maquilador', 'items'])
            ->porGenerar()
            ->orderByRaw("CASE UPPER(COALESCE(prioridad, 'MEDIA')) WHEN 'CRITICA' THEN 1 WHEN 'ALTA' THEN 2 WHEN 'MEDIA' THEN 3 ELSE 4 END")
            ->latest('id')
            ->limit(6)
            ->get();

        $resumenControlOp = MaquilaProductionOrder::with(['maquilador', 'items'])
            ->enControlOp()
            ->whereIn('estado', ['OP CREADA', 'borrador', 'OP EN PRODUCCION', 'enviada_a_maquila', 'en_proceso', 'entrega_parcial'])
            ->latest('id')
            ->limit(6)
            ->get();

        $resumenBatchRecords = MaquilaProductionOrder::with(['maquilador'])
            ->enControlOp()
            ->whereIn('estado', ['OP TERMINADA - BR PENDIENTE', 'BR REVISION DT', 'BR REVISION CALIDAD', 'BR ABIERTO', 'BR CERRADO'])
            ->latest('updated_at')
            ->limit(6)
            ->get();

        return view('produccion.dashboard', compact(
            'kpis',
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
     * Guarda una nueva orden en Planeación (estado PLANEADA).
     */
    public function storePlaneacion(Request $request)
    {
        $this->authorizeProductionAccess(true);
        $this->ensurePlanningSchema();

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

        $validated = $request->validate([
            'fecha_planeacion' => 'required|date',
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

        DB::beginTransaction();
        try {
            $order = MaquilaProductionOrder::create([
                'fecha_planeacion' => $validated['fecha_planeacion'],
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
