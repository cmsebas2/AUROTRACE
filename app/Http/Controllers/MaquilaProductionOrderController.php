<?php

/**
 * ============================================================================
 * CONTROLADOR: MaquilaProductionOrderController (Gestión 360° de Maquilas Externas)
 * ============================================================================
 * ¿QUÉ HACE ESTE ARCHIVO? (Explicación "For Dummies")
 * Este controlador gestiona las Órdenes de Producción fabricadas por laboratorios
 * terceros (Maquiladores) a través de 6 pasos controlados:
 *
 *   - Paso 1 (`create`, `store`): Creación de la Orden de Maquila (ODM / OP) -> `OP CREADA`.
 *   - Paso 2 (`enviarMaquilador`): Envío de insumos al maquilador -> `OP EN PRODUCCION`.
 *   - Paso 3 (`recepcionForm`, `storeRecepcion`): Recepción parcial o total de producto terminado
 *     con factura y ESM -> `OP TERMINADA - BR PENDIENTE` (si es recepción TOTAL).
 *   - Paso 4 (`llegadaBrForm`, `registrarLlegadaBr`): Recepción física del Batch Record y asignación
 *     de coordenada 3D en el Archivo Físico (`R 1 N X A Y S Z`) -> `BR REVISION DT`.
 *   - Paso 5 (`revisionDt`): Revisión por Dirección Técnica y Producción -> `BR REVISION CALIDAD`.
 *   - Paso 6 (`revisionCalidad`): Dictamen de Aseguramiento de Calidad (QA) y liberación final
 *     -> `BR CERRADO` (si DT y QA están cerrados) o `BR ABIERTO` (si hay pendientes).
 * ============================================================================
 */

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\MaquilaProductionOrder;
use App\Models\MaquilaItem;
use App\Models\MaquilaDelivery;
use App\Models\Maquilador;
use App\Models\Product;
use App\Models\Item;
use App\Models\AuditLog;
use App\Models\BatchRecordArchiveLocation;
use App\Models\BatchRecordDestruction;
use App\Services\Cfr21SignatureService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class MaquilaProductionOrderController extends Controller
{
    protected $cfr21Service;

    public function __construct(Cfr21SignatureService $cfr21Service)
    {
        $this->cfr21Service = $cfr21Service;
    }

    /**
     * Auto-migración en caliente para garantizar esquema en cualquier base de datos.
     * OPTIMIZACIÓN PILAR 4: Se almacena en caché durante 24 horas para evitar ejecutar
     * consultas DDL (`ALTER TABLE`, `Schema::hasColumn`) en cada petición HTTP.
     */
    protected function ensureSchema()
    {
        return Cache::remember('aurotrace_maquila_schema_ensured_v7', 86400, function () {
            try {
                if (!Schema::hasTable('batch_record_destructions')) {
                    Schema::create('batch_record_destructions', function ($table) {
                        $table->id();
                        $table->string('acta_numero', 100)->unique();
                        $table->date('fecha_destruccion');
                        $table->string('metodo_destruccion', 150)->default('INCINERACIÓN / TRITURACIÓN CERTIFICADA');
                        $table->text('motivo');
                        $table->text('observaciones')->nullable();
                        $table->integer('cantidad_lotes')->default(0);
                        $table->json('lotes_detalle')->nullable();
                        $table->unsignedBigInteger('usuario_id')->nullable();
                        $table->string('usuario_nombre', 150)->nullable();
                        $table->string('ip_address', 45)->nullable();
                        $table->timestamps();
                    });
                }

                if (Schema::hasTable('maquila_production_orders')) {
                    Schema::table('maquila_production_orders', function ($table) {
                        if (!Schema::hasColumn('maquila_production_orders', 'unidad_medida')) {
                            $table->string('unidad_medida', 20)->nullable()->default('KG');
                        }
                        if (!Schema::hasColumn('maquila_production_orders', 'vigencia_meses')) {
                            $table->integer('vigencia_meses')->nullable()->default(24);
                        }
                        if (!Schema::hasColumn('maquila_production_orders', 'fecha_destruccion_br')) {
                            $table->string('fecha_destruccion_br', 20)->nullable();
                        }
                        if (!Schema::hasColumn('maquila_production_orders', 'lead_time_dias')) {
                            $table->integer('lead_time_dias')->nullable()->default(0);
                        }
                        if (!Schema::hasColumn('maquila_production_orders', 'acta_destruccion_id')) {
                            $table->unsignedBigInteger('acta_destruccion_id')->nullable();
                        }
                        if (!Schema::hasColumn('maquila_production_orders', 'acta_destruccion_numero')) {
                            $table->string('acta_destruccion_numero', 100)->nullable();
                        }
                        if (!Schema::hasColumn('maquila_production_orders', 'fecha_destruccion_ejecutada')) {
                            $table->date('fecha_destruccion_ejecutada')->nullable();
                        }
                    });

                    try {
                        DB::statement('ALTER TABLE "maquila_production_orders" DROP CONSTRAINT IF EXISTS "maquila_production_orders_estado_check"');
                        DB::statement('ALTER TABLE "maquila_production_orders" DROP CONSTRAINT IF EXISTS "maquila_production_orders_tipo_producto_check"');
                        DB::statement('ALTER TABLE "maquila_production_orders" DROP CONSTRAINT IF EXISTS "maquila_production_orders_numero_odm_unique"');
                        DB::statement('DROP INDEX IF EXISTS "maquila_production_orders_numero_odm_unique"');
                        DB::statement('ALTER TABLE "maquila_production_orders" ALTER COLUMN "estado" TYPE VARCHAR(60)');
                    } catch (\Throwable $e) {}

                    // Limpiar registros eliminados lógicamente para liberar números de ODM/OP en PostgreSQL
                    try {
                        DB::table('maquila_production_orders')->whereNotNull('deleted_at')->delete();
                    } catch (\Throwable $e) {}
                }

                if (Schema::hasTable('maquila_items')) {
                    try {
                        DB::statement('ALTER TABLE "maquila_items" DROP CONSTRAINT IF EXISTS "maquila_items_unidad_medida_check"');
                        DB::statement('ALTER TABLE "maquila_items" ALTER COLUMN "unidad_medida" TYPE VARCHAR(30) USING "unidad_medida"::text');
                    } catch (\Throwable $e) {}
                    try {
                        DB::statement('ALTER TABLE "maquila_items" ADD COLUMN IF NOT EXISTS "forma_farmaceutica" VARCHAR(100)');
                        DB::statement('ALTER TABLE "maquila_items" ADD COLUMN IF NOT EXISTS "esm" VARCHAR(100)');
                    } catch (\Throwable $e) {}
                }

                if (Schema::hasTable('maquiladores')) {
                    try {
                        DB::statement("DELETE FROM maquiladores WHERE nombre ~ '^[0-9]' OR nombre IN ('4 MILLONES', '24 G', '5 ML', '5 KG', '200 L')");
                    } catch (\Throwable $e) {}

                    try {
                        // 1. Retirar ÚNICAMENTE "QOPPA" exacto (mantener "QOPPA PHARMA" activo)
                        DB::statement("UPDATE maquiladores SET activo = false, deleted_at = NOW(), updated_at = NOW() WHERE UPPER(TRIM(nombre)) = 'QOPPA'");
                        DB::statement("UPDATE maquiladores SET activo = true, deleted_at = NULL, updated_at = NOW() WHERE UPPER(TRIM(nombre)) = 'QOPPA PHARMA'");
                    } catch (\Throwable $e) {
                        Log::warning('ensureSchema QOPPA notice: ' . $e->getMessage());
                    }

                    try {
                        // 2. Renombrar "AUROFARMA MAQUILADOR GENERAL" -> "LABORATORIOS AUROFARMA"
                        $existingLabAuro = DB::table('maquiladores')->whereRaw("UPPER(TRIM(nombre)) = 'LABORATORIOS AUROFARMA'")->first();
                        $oldGen = DB::table('maquiladores')->whereRaw("UPPER(TRIM(nombre)) LIKE '%MAQUILADOR GENERAL%'")->first();
                        if ($oldGen) {
                            if ($existingLabAuro && $existingLabAuro->id !== $oldGen->id) {
                                DB::table('maquila_production_orders')
                                    ->where('maquilador_id', $oldGen->id)
                                    ->update(['maquilador_id' => $existingLabAuro->id]);
                                DB::statement("UPDATE maquiladores SET activo = false, deleted_at = NOW(), updated_at = NOW() WHERE id = ?", [$oldGen->id]);
                            } else {
                                DB::statement("UPDATE maquiladores SET nombre = 'LABORATORIOS AUROFARMA', activo = true, deleted_at = NULL, updated_at = NOW() WHERE id = ?", [$oldGen->id]);
                            }
                        } elseif (!$existingLabAuro) {
                            DB::statement(
                                "INSERT INTO maquiladores (nombre, activo, certificado_bpm_ica_vigente_hasta, created_at, updated_at) VALUES (?, true, ?, NOW(), NOW())",
                                ['LABORATORIOS AUROFARMA', Carbon::now()->addMonths(24)->toDateString()]
                            );
                        } else {
                            DB::statement("UPDATE maquiladores SET activo = true, deleted_at = NULL, updated_at = NOW() WHERE id = ?", [$existingLabAuro->id]);
                        }
                    } catch (\Throwable $e) {
                        Log::warning('ensureSchema LABORATORIOS AUROFARMA notice: ' . $e->getMessage());
                    }

                    try {
                        // 3. Agregar o reactivar "HERBARIO LAB SAS"
                        $herbario = DB::table('maquiladores')->whereRaw("UPPER(TRIM(nombre)) = 'HERBARIO LAB SAS'")->first();
                        if ($herbario) {
                            DB::statement("UPDATE maquiladores SET activo = true, deleted_at = NULL, updated_at = NOW() WHERE id = ?", [$herbario->id]);
                        } else {
                            DB::statement(
                                "INSERT INTO maquiladores (nombre, activo, certificado_bpm_ica_vigente_hasta, created_at, updated_at) VALUES (?, true, ?, NOW(), NOW())",
                                ['HERBARIO LAB SAS', Carbon::now()->addMonths(12)->toDateString()]
                            );
                        }
                    } catch (\Throwable $e) {
                        Log::warning('ensureSchema HERBARIO notice: ' . $e->getMessage());
                    }

                    Cache::forget('maquila_active_maquiladores_list');
                    Cache::forget('maquiladores_activos_v1');
                    Cache::forget('aurotrace_product_maquiladores_names_v1');
                }
            } catch (\Throwable $e) {
                Log::warning('Error en ensureSchema: ' . $e->getMessage());
            }
            return true;
        });
    }

    /**
     * Guardia de permisos: Calidad solo tiene permisos de lectura y Dictamen Calidad (QA)
     */
    protected function checkQaNotAllowed()
    {
        if (Auth::check() && Auth::user()->isQualityUser() && !Auth::user()->hasRole(['admin', 'ADMIN', 'Administrador'])) {
            abort(403, 'Acceso Denegado: Su usuario de Calidad solo tiene permisos de lectura y emisión de Dictamen de Calidad.');
        }
    }

    /**
     * Dashboard de Maquilas Externas & Control 360° de Batch Records (Optimizado)
     */
    public function dashboard(Request $request)
    {
        $this->ensureSchema();

        $statusFilter = $request->query('estado');
        $search = trim($request->query('buscar', ''));
        $maquiladorFilter = $request->query('maquilador_id');

        $query = MaquilaProductionOrder::with(['maquilador', 'items.deliveries', 'creator', 'dtUser', 'qaUser'])
            ->enControlOp();

        // Filtro por Estado del Ciclo de Vida
        if ($statusFilter && $statusFilter !== 'todos') {
            if ($statusFilter === 'creada') {
                $query->whereIn('estado', ['OP CREADA', 'borrador']);
            } elseif ($statusFilter === 'produccion') {
                $query->whereIn('estado', ['OP EN PRODUCCION', 'enviada_a_maquila', 'en_proceso', 'entrega_parcial']);
            } elseif ($statusFilter === 'revision_qa') {
                $query->where('estado', 'BR REVISION CALIDAD');
            } elseif ($statusFilter === 'br_pendiente') {
                $query->whereIn('estado', ['OP TERMINADA - BR PENDIENTE', 'completada_pendiente_liquidacion']);
            } elseif ($statusFilter === 'revision') {
                $query->whereIn('estado', ['BR REVISION DT', 'BR REVISION CALIDAD']);
            } elseif ($statusFilter === 'cerrado') {
                $query->whereIn('estado', ['BR CERRADO', 'liquidada', 'cerrada_tecnicamente']);
            } elseif ($statusFilter === 'abierto') {
                $query->where('estado', 'BR ABIERTO');
            } elseif ($statusFilter === 'destruido') {
                $query->where('estado', 'BR DESTRUIDO');
            } elseif ($statusFilter === 'para_destruccion') {
                $cutoffDestruccion = Carbon::now()->format('Y-m') . '-31';
                $query->where('estado', '!=', 'BR DESTRUIDO')
                      ->whereNotNull('fecha_destruccion_br')
                      ->where('fecha_destruccion_br', '!=', '')
                      ->where('fecha_destruccion_br', '<=', $cutoffDestruccion);
            }
        }

        // Búsqueda inteligente universal por cualquier parámetro (Case-insensitive en PostgreSQL)
        if ($search !== '') {
            $likeOp = (\Illuminate\Support\Facades\DB::getDriverName() === 'pgsql') ? 'ILIKE' : 'LIKE';
            $term = "%{$search}%";

            $query->where(function ($q) use ($term, $likeOp) {
                $q->where('op', $likeOp, $term)
                  ->orWhere('numero_odm', $likeOp, $term)
                  ->orWhere('lote', $likeOp, $term)
                  ->orWhere('producto_nombre', $likeOp, $term)
                  ->orWhere('forma_farmaceutica', $likeOp, $term)
                  ->orWhere('posicion_archivo_fisico', $likeOp, $term)
                  ->orWhere('estado', $likeOp, $term)
                  ->orWhere('observaciones', $likeOp, $term)
                  ->orWhereHas('maquilador', function ($maqQ) use ($term, $likeOp) {
                      $maqQ->where('nombre', $likeOp, $term);
                  })
                  ->orWhereHas('items', function ($itemQ) use ($term, $likeOp) {
                      $itemQ->where('codigo_item', $likeOp, $term)
                            ->orWhere('presentacion', $likeOp, $term)
                            ->orWhere('descripcion_producto', $likeOp, $term)
                            ->orWhere('sdm', $likeOp, $term)
                            ->orWhere('esm', $likeOp, $term);
                  });
            });
        }

        if ($maquiladorFilter) {
            $query->where('maquilador_id', $maquiladorFilter);
        }

        try {
            $orders = $query->latest('id')->paginate(50)->withQueryString();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Error consultando maquila_production_orders: ' . $e->getMessage());
            $orders = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 50);
        }

        // Métricas y KPIs de Planta consolidadas en 1 sola consulta SQL ultrarrápida (con invalidación automática por versión)
        $cacheVer = MaquilaProductionOrder::cacheVersion();
        $kpis = \Illuminate\Support\Facades\Cache::remember("maquila_dashboard_kpis_{$cacheVer}", 120, function () {
            try {
                $hasLeadTime = \Illuminate\Support\Facades\Cache::rememberForever('maquila_has_lead_time_col', function () {
                    return \Illuminate\Support\Facades\Schema::hasColumn('maquila_production_orders', 'lead_time_dias');
                });
                $leadTimeExpr = $hasLeadTime ? "AVG(lead_time_dias)" : "0";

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
                    ", [$cutoffDestruccion])->first();

                return [
                    'totalOps' => (int) ($raw->total ?? 0),
                    'opsEnProduccion' => (int) ($raw->produccion ?? 0),
                    'opsBrPendiente' => (int) ($raw->br_pendiente ?? 0),
                    'opsEnRevision' => (int) ($raw->revision ?? 0),
                    'opsBrCerrado' => (int) ($raw->cerrado ?? 0),
                    'opsParaDestruccion' => (int) ($raw->para_destruccion ?? 0),
                    'rendimientoPromedioGlobal' => $raw->avg_yield ? round($raw->avg_yield, 2) : 100.0,
                    'leadTimePromedio' => $raw->avg_lead_time ? round($raw->avg_lead_time, 1) : 0.0,
                ];
            } catch (\Throwable $e) {
                return [
                    'totalOps' => 0,
                    'opsEnProduccion' => 0,
                    'opsBrPendiente' => 0,
                    'opsEnRevision' => 0,
                    'opsBrCerrado' => 0,
                    'opsParaDestruccion' => 0,
                    'rendimientoPromedioGlobal' => 100.0,
                    'leadTimePromedio' => 0.0,
                ];
            }
        });

        $totalOps = $kpis['totalOps'];
        $opsEnProduccion = $kpis['opsEnProduccion'];
        $opsBrPendiente = $kpis['opsBrPendiente'];
        $opsEnRevision = $kpis['opsEnRevision'];
        $opsBrCerrado = $kpis['opsBrCerrado'];
        $opsParaDestruccion = $kpis['opsParaDestruccion'] ?? 0;
        $rendimientoPromedioGlobal = $kpis['rendimientoPromedioGlobal'];
        $leadTimePromedio = $kpis['leadTimePromedio'];

        $maquiladores = \Illuminate\Support\Facades\Cache::remember('maquiladores_activos_v1', 300, function () {
            try {
                return Maquilador::whereRaw('"activo" IS NOT FALSE')->orderBy('nombre')->get();
            } catch (\Throwable $e) {
                return collect();
            }
        });

        return view('maquila.dashboard', compact(
            'orders',
            'kpis',
            'totalOps',
            'opsEnProduccion',
            'opsBrPendiente',
            'opsEnRevision',
            'opsBrCerrado',
            'opsParaDestruccion',
            'rendimientoPromedioGlobal',
            'leadTimePromedio',
            'maquiladores',
            'statusFilter',
            'search',
            'maquiladorFilter'
        ));
    }

    /**
     * Paso 1: Formulario de Creación de Orden de Maquila
     */
    public function create()
    {
        $this->checkQaNotAllowed();
        $this->ensureSchema();

        try {
            $maquiladores = Maquilador::whereRaw('"activo" IS NOT FALSE')
                ->whereRaw('"nombre" !~ \'^[0-9]\'')
                ->whereNotIn('nombre', ['4 MILLONES', '24 G', '5 ML', '5 KG', '200 L'])
                ->orderBy('nombre')
                ->get();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Error cargando maquiladores activos: ' . $e->getMessage());
            $maquiladores = collect();
        }
        $productos = Product::where('status', 'ACTIVO')->orderBy('name')->get();

        // Sugerencia correlativa de ODM
        $year = date('Y');
        $countThisYear = MaquilaProductionOrder::whereYear('fecha_creacion', $year)->count() + 1;
        $nextOdm = 'ODM-' . $year . '-' . str_pad($countThisYear, 3, '0', STR_PAD_LEFT);

        return view('maquila.create', compact('maquiladores', 'productos', 'nextOdm'));
    }

    /**
     * Generador de Lote según la norma alfanumérica de 7 caracteres (XYYZZVV):
     * X  : Último dígito del año (ej: 6 para 2026, 3 para 2023)
     * YY : Mes de creación en 2 dígitos (ej: 01 para Enero)
     * ZZ : Abreviatura de 2 letras del producto (ej: AN para Anapiran)
     * VV : Consecutivo anual de 2 dígitos del producto (ej: 01)
     */
    public static function generarSugerenciaLote($productoNombre, $fechaCreacion = null)
    {
        $date = $fechaCreacion ? \Carbon\Carbon::parse($fechaCreacion) : now();
        $x = substr((string)$date->year, -1);
        $yy = str_pad((string)$date->month, 2, '0', STR_PAD_LEFT);
        
        $cleanName = strtoupper(trim(preg_replace('/[^A-Z0-9]/i', '', $productoNombre)));
        $zz = substr($cleanName, 0, 2);
        if (strlen($zz) < 2) {
            $zz = str_pad($zz, 2, 'X', STR_PAD_RIGHT);
        }

        $prefix = $x . $yy . $zz;
        $count = MaquilaProductionOrder::whereYear('fecha_creacion', $date->year)
            ->where('lote', 'LIKE', $prefix . '%')
            ->count() + 1;
        $vv = str_pad((string)$count, 2, '0', STR_PAD_LEFT);

        return $prefix . $vv;
    }

    /**
     * Paso 1 (Store): Guarda la OP con estado OP CREADA y redirige al Dashboard
     */
    public function store(Request $request)
    {
        $this->checkQaNotAllowed();
        $this->ensureSchema();

        // 1. Normalizar ODM si viene con prefijo o separado
        $odmRaw = trim($request->input('numero_odm') ?: $request->input('numero_odm_valor', ''));
        if (empty($odmRaw)) {
            $year = date('Y');
            $countThisYear = MaquilaProductionOrder::whereYear('fecha_creacion', $year)->count() + 1;
            $odmRaw = 'ODM-' . $year . '-' . str_pad($countThisYear, 3, '0', STR_PAD_LEFT);
        } elseif (!str_starts_with(strtoupper($odmRaw), 'ODM-')) {
            $odmRaw = 'ODM-' . $odmRaw;
        }
        $request->merge(['numero_odm' => strtoupper($odmRaw)]);

        // 2. Normalizar producto_id (no fallar si no existe en tabla products)
        $prodId = $request->input('producto_id');
        if (empty($prodId) || !is_numeric($prodId) || !Product::where('id', $prodId)->exists()) {
            $request->merge(['producto_id' => null]);
        }

        // 3. Normalizar y limpiar ítems / presentaciones
        $rawItems = $request->input('items', []);
        if (is_array($rawItems)) {
            $cleanItems = [];
            foreach ($rawItems as $it) {
                $code = trim($it['codigo_item'] ?? '');
                $pres = trim($it['presentacion'] ?? '');
                if (!empty($code) || !empty($pres)) {
                    $cant = isset($it['cantidad_programada']) && is_numeric($it['cantidad_programada']) && (float)$it['cantidad_programada'] > 0
                        ? (float)$it['cantidad_programada']
                        : 1.0;
                    $cleanItems[] = [
                        'codigo_item' => strtoupper($code ?: 'GEN-ITEM'),
                        'presentacion' => strtoupper($pres ?: ($request->input('producto_nombre') ?: 'PRESENTACIÓN')),
                        'cantidad_programada' => $cant,
                        'unidad_medida' => !empty($it['unidad_medida']) ? strtoupper(trim($it['unidad_medida'])) : 'UND',
                        'sdm' => !empty($it['sdm']) ? strtoupper(trim($it['sdm'])) : null,
                    ];
                }
            }
            if (count($cleanItems) > 0) {
                $request->merge(['items' => $cleanItems]);
            }
        }

        $validated = $request->validate([
            'fecha_creacion' => 'required|date',
            'op' => 'required|string|max:50',
            'numero_odm' => 'required|string|max:100',
            'producto_nombre' => 'required|string|max:255',
            'producto_id' => 'nullable',
            'forma_farmaceutica' => 'nullable|string|max:100',
            'lote' => 'required|string|max:50',
            'tamano_lote' => 'required|numeric|min:0.001',
            'tamano_lote_unidad' => 'nullable|string|max:20',
            'fecha_fabricacion' => 'required|regex:/^\d{4}-\d{2}$/',
            'fecha_vencimiento' => 'required|regex:/^\d{4}-\d{2}$/',
            'vigencia_meses' => 'nullable|integer|min:1|max:120',
            'maquilador_id' => 'required|exists:maquiladores,id',
            'observaciones' => 'nullable|string',

            // Presentaciones (Repeater)
            'items' => 'required|array|min:1',
            'items.*.codigo_item' => 'required|string',
            'items.*.presentacion' => 'required|string',
            'items.*.cantidad_programada' => 'required|numeric|min:0.001',
            'items.*.unidad_medida' => 'required|string',
            'items.*.sdm' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $maquilador = Maquilador::findOrFail($validated['maquilador_id']);

            // Calcular fecha de destrucción del Batch Record (+1 año post-vencimiento según ICA)
            $fechaVenc = $validated['fecha_vencimiento'];
            $fechaDestruccion = null;
            if (preg_match('/^(\d{4})-(\d{2})$/', $fechaVenc, $m)) {
                $fechaDestruccion = ((int)$m[1] + 1) . '-' . $m[2];
            } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fechaVenc, $m)) {
                $fechaDestruccion = ((int)$m[1] + 1) . '-' . $m[2] . '-' . $m[3];
            } else {
                try {
                    $fechaDestruccion = Carbon::parse($fechaVenc)->addYear()->format('Y-m');
                } catch (\Throwable $e) {}
            }

            $userId = Auth::id() ?? DB::table('users')->value('id') ?? 1;

            $orderData = [
                'fecha_creacion' => $validated['fecha_creacion'],
                'op' => strtoupper(trim($validated['op'])),
                'numero_odm' => strtoupper(trim($validated['numero_odm'])),
                'producto_nombre' => strtoupper(trim($validated['producto_nombre'])),
                'producto_id' => $validated['producto_id'] ?? null,
                'forma_farmaceutica' => strtoupper(trim($validated['forma_farmaceutica'] ?? 'POLVO ORAL')),
                'lote' => strtoupper(trim($validated['lote'])),
                'tamano_lote' => $validated['tamano_lote'],
                'fecha_fabricacion' => $validated['fecha_fabricacion'],
                'fecha_vencimiento' => $validated['fecha_vencimiento'],
                'fecha_destruccion_br' => $fechaDestruccion,
                'vigencia_meses' => (int) ($validated['vigencia_meses'] ?? 24),
                'maquilador_id' => $validated['maquilador_id'],
                'estado' => 'OP CREADA',
                'usuario_creador_id' => $userId,
                'observaciones' => $validated['observaciones'] ?? null,
            ];

            if (Schema::hasColumn('maquila_production_orders', 'unidad_medida')) {
                $orderData['unidad_medida'] = strtoupper(trim($validated['tamano_lote_unidad'] ?? 'KG'));
            }

            $order = MaquilaProductionOrder::create($orderData);

            // Guardar presentaciones asociadas
            foreach ($validated['items'] as $itemData) {
                $itemFab = $order->fecha_fabricacion;
                if (preg_match('/^\d{4}-\d{2}$/', $itemFab)) {
                    $itemFab .= '-01';
                }
                $itemVenc = $order->fecha_vencimiento;
                if (preg_match('/^\d{4}-\d{2}$/', $itemVenc)) {
                    $itemVenc .= '-01';
                }

                MaquilaItem::create([
                    'maquila_production_order_id' => $order->id,
                    'codigo_item' => strtoupper(trim($itemData['codigo_item'])),
                    'descripcion_producto' => $order->producto_nombre,
                    'presentacion' => strtoupper(trim($itemData['presentacion'])),
                    'forma_farmaceutica' => $order->forma_farmaceutica,
                    'lote_fisico' => $order->lote,
                    'cantidad_programada' => $itemData['cantidad_programada'],
                    'unidad_medida' => strtoupper(trim($itemData['unidad_medida'])),
                    'sdm' => !empty($itemData['sdm']) ? strtoupper(trim($itemData['sdm'])) : null,
                    'fecha_fabricacion' => $itemFab,
                    'fecha_vencimiento' => $itemVenc,
                ]);
            }

            // Invalida cache de dashboard
            Cache::forget('maquila_dashboard_kpis_v1');
            Cache::forget('aurotrace_archive_sync_v1');

            // Registro en Audit Trail (CFR 21 Part 11)
            try {
                AuditLog::create([
                    'user_id' => $userId,
                    'action' => 'CREAR_OP_MAQUILA',
                    'model_type' => 'App\Models\MaquilaProductionOrder',
                    'model_id' => $order->id,
                    'reason' => substr("Creación de OP Maquila {$order->op} (ODM: {$order->numero_odm}, Lote: {$order->lote}) para maquilador {$maquilador->nombre}. Estado inicial: OP CREADA.", 0, 250),
                    'new_values' => json_encode($order->toArray()),
                    'ip_address' => $request->ip()
                ]);
            } catch (\Throwable $e) {
                Log::warning('AuditLog warning al crear OP Maquila: ' . $e->getMessage());
            }

            DB::commit();

            return redirect()->route('maquila.index')
                ->with('success', "Orden de Producción {$order->op} guardada exitosamente con estado OP CREADA.");

        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error guardando OP Maquila: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return back()->withInput()->with('error', 'Error al guardar la orden de producción: ' . $e->getMessage());
        }
    }

    /**
     * Paso 2: Acción "OP ENVIADA A MAQUILADOR" -> cambia a OP EN PRODUCCION
     */
    public function enviarMaquilador(Request $request, $id)
    {
        $this->checkQaNotAllowed();
        $validated = $request->validate([
            'fecha_envio_maquila' => 'nullable|date'
        ]);

        $order = MaquilaProductionOrder::findOrFail($id);

        DB::beginTransaction();
        try {
            $fechaEnvio = $validated['fecha_envio_maquila'] ?? Carbon::today();

            $order->update([
                'fecha_envio_maquila' => $fechaEnvio,
                'estado' => 'OP EN PRODUCCION'
            ]);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'ENVIAR_OP_MAQUILADOR',
                'model_type' => 'App\Models\MaquilaProductionOrder',
                'model_id' => $order->id,
                'reason' => "OP {$order->op} (ODM: {$order->numero_odm}) enviada al maquilador con fecha {$fechaEnvio}. Estado actualizado a OP EN PRODUCCION.",
                'new_values' => json_encode(['estado' => 'OP EN PRODUCCION', 'fecha_envio_maquila' => $fechaEnvio]),
                'ip_address' => $request->ip()
            ]);

            DB::commit();

            return redirect()->back()
                ->with('success', "OP {$order->op} enviada al maquilador exitosamente. Estado: OP EN PRODUCCION.");

        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error al actualizar envío: ' . $e->getMessage());
        }
    }

    /**
     * Paso 3 (Formulario): Pantalla de Recepción de Producto (Ingresos Parciales o Total)
     */
    public function recepcionForm($id)
    {
        $this->checkQaNotAllowed();
        $order = MaquilaProductionOrder::with(['maquilador', 'items.deliveries.user'])->findOrFail($id);

        return view('maquila.recepcion', compact('order'));
    }

    /**
     * Paso 3 (Store): Guarda el ingreso parcial o total y calcula el rendimiento
     */
    public function storeRecepcion(Request $request, $id)
    {
        $this->checkQaNotAllowed();
        $validated = $request->validate([
            'fecha_ingreso' => 'required|date',
            'numero_factura' => 'required|string|max:100',
            'esm' => 'required|string|max:100',
            'tipo_recepcion' => 'required|in:PARCIAL,TOTAL',
            'cantidades' => 'required|array',
            'observaciones' => 'nullable|string'
        ]);

        $order = MaquilaProductionOrder::with('items')->findOrFail($id);
        $itemsById = $order->items->keyBy('id');

        DB::beginTransaction();
        try {
            $totalIngresadoEnEsteMovimiento = 0;

            foreach ($validated['cantidades'] as $itemId => $cantidad) {
                $qty = (float) $cantidad;
                if ($qty > 0) {
                    $item = $itemsById->get((int) $itemId)
                        ?? MaquilaItem::where('maquila_production_order_id', $order->id)->findOrFail($itemId);

                    // Actualizar el número ESM si no lo tenía
                    if (empty($item->esm)) {
                        $item->update(['esm' => strtoupper(trim($validated['esm']))]);
                    }

                    $deliveryPayload = [
                        'order_id' => $order->id,
                        'item_id' => $item->id,
                        'odm' => $order->numero_odm,
                        'factura' => $validated['numero_factura'],
                        'esm' => $validated['esm'],
                        'cantidad' => $qty,
                        'tipo' => $validated['tipo_recepcion'],
                        'timestamp' => now()->toIso8601String()
                    ];

                    MaquilaDelivery::create([
                        'maquila_item_id' => $item->id,
                        'fecha_recepcion' => $validated['fecha_ingreso'],
                        'numero_remision_factura' => strtoupper(trim($validated['numero_factura'])),
                        'numero_factura' => strtoupper(trim($validated['numero_factura'])),
                        'esm' => strtoupper(trim($validated['esm'])),
                        'tipo_entrega' => $validated['tipo_recepcion'],
                        'cantidad_recibida' => $qty,
                        'usuario_registro_id' => Auth::id(),
                        'hash_integridad' => hash('sha256', json_encode($deliveryPayload)),
                        'observaciones' => $validated['observaciones'] ?? null,
                    ]);

                    $totalIngresadoEnEsteMovimiento += $qty;
                }
            }

            // Actualizar estado y redirección según el tipo de recepción
            if ($validated['tipo_recepcion'] === 'TOTAL') {
                $order->update([
                    'estado' => 'OP TERMINADA - BR PENDIENTE'
                ]);
                $msg = "Ingreso TOTAL del producto registrado exitosamente para la OP {$order->op}. Estado actualizado a OP TERMINADA - BR PENDIENTE. Cuando la carpeta física del Batch Record llegue a la planta, use el botón 'Llegada BR' en el dashboard para asignar la posición en archivo.";

                AuditLog::create([
                    'user_id' => Auth::id(),
                    'action' => 'RECEPCION_PRODUCTO_MAQUILA',
                    'model_type' => 'App\Models\MaquilaProductionOrder',
                    'model_id' => $order->id,
                    'reason' => "Recepción TOTAL de producto - Factura: {$validated['numero_factura']}, ESM: {$validated['esm']}. Cantidad ingresada: {$totalIngresadoEnEsteMovimiento}. Estado actualizado a OP TERMINADA - BR PENDIENTE.",
                    'new_values' => json_encode(['estado' => $order->estado, 'tipo_recepcion' => 'TOTAL']),
                    'ip_address' => $request->ip()
                ]);

                DB::commit();

                // Redirigir al Dashboard de Maquilas (BR queda en cola PENDIENTE hasta su llegada física)
                return redirect()->route('maquila.index')->with('success', $msg);
            } else {
                // Sigue en producción con entregas parciales registradas
                $order->update([
                    'estado' => 'OP EN PRODUCCION'
                ]);
                $msg = "Ingreso PARCIAL registrado exitosamente ({$totalIngresadoEnEsteMovimiento} unidades). La orden continúa abierta en producción.";

                AuditLog::create([
                    'user_id' => Auth::id(),
                    'action' => 'RECEPCION_PRODUCTO_MAQUILA',
                    'model_type' => 'App\Models\MaquilaProductionOrder',
                    'model_id' => $order->id,
                    'reason' => "Recepción PARCIAL de producto - Factura: {$validated['numero_factura']}, ESM: {$validated['esm']}. Cantidad parcial ingresada: {$totalIngresadoEnEsteMovimiento}.",
                    'new_values' => json_encode(['estado' => $order->estado, 'tipo_recepcion' => 'PARCIAL']),
                    'ip_address' => $request->ip()
                ]);

                DB::commit();

                // Para Ingreso PARCIAL -> Volver al Dashboard de Maquilas (NO pedir ubicación de Batch Record)
                return redirect()->route('maquila.index')->with('success', $msg);
            }

        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Error al registrar la recepción: ' . $e->getMessage());
        }
    }

    /**
     * Paso 4 (Formulario Completo): Pantalla de Llegada de Batch Record y Asignación de Archivo Físico
     */
    public function llegadaBrForm($id)
    {
        $this->checkQaNotAllowed();
        $order = MaquilaProductionOrder::with(['maquilador', 'items.deliveries'])->findOrFail($id);

        $itemsData = [];
        $totalFabricadoSum = 0;

        if ($order->items->isNotEmpty()) {
            foreach ($order->items as $item) {
                $recibido = (float) $item->deliveries->sum('cantidad_recibida');
                $sugerido = $recibido > 0 ? $recibido : (float) $item->cantidad_programada;
                if ($sugerido <= 0 && $order->items->count() === 1) {
                    $sugerido = (float) $order->tamano_lote;
                }
                $totalFabricadoSum += $sugerido;
                $itemsData[] = [
                    'id' => $item->id,
                    'codigo_item' => $item->codigo_item ?? 'N/A',
                    'presentacion' => $item->presentacion ?? $order->producto_nombre,
                    'unidad_medida' => $item->unidad_medida ?? 'UND',
                    'cantidad_programada' => (float) $item->cantidad_programada,
                    'cantidad_recibida' => $recibido,
                    'cantidad_fabricada' => $sugerido,
                ];
            }
        } else {
            $sugerido = (float) ($order->total_programado > 0 ? $order->total_programado : $order->tamano_lote);
            $totalFabricadoSum = $sugerido;
            $itemsData[] = [
                'id' => 0,
                'codigo_item' => 'PT-01',
                'presentacion' => $order->producto_nombre,
                'unidad_medida' => $order->unidad_medida ?? 'UND',
                'cantidad_programada' => $sugerido,
                'cantidad_recibida' => $sugerido,
                'cantidad_fabricada' => $sugerido,
            ];
        }

        // Si la orden ya tenía un total fabricado registrado previamente y no tiene desglose variable:
        if ($order->total_producto_terminado_fabricado > 0 && count($itemsData) === 1 && $itemsData[0]['cantidad_fabricada'] <= 0) {
            $itemsData[0]['cantidad_fabricada'] = (float) $order->total_producto_terminado_fabricado;
            $totalFabricadoSum = (float) $order->total_producto_terminado_fabricado;
        }

        return view('maquila.llegada-br', compact('order', 'itemsData', 'totalFabricadoSum'));
    }

    /**
     * Paso 4: Llegada del Batch Record & Archivo Físico -> cambia a BR REVISION DT
     */
    public function registrarLlegadaBr(Request $request, $id)
    {
        $this->checkQaNotAllowed();
        $validated = $request->validate([
            'fecha_llegada_br' => 'required|date',
            'total_producto_terminado_fabricado' => 'required|numeric|min:0.001',
            'posicion_archivo_fisico' => 'required|string|max:255',
            'cantidades_fabricadas' => 'nullable|array',
        ]);

        $order = MaquilaProductionOrder::with('items')->findOrFail($id);

        DB::beginTransaction();
        try {
            // Asegurar que el total fabricado se arrastre de la suma de cada presentación
            if (!empty($request->cantidades_fabricadas) && is_array($request->cantidades_fabricadas)) {
                $sumFabricado = 0;
                foreach ($request->cantidades_fabricadas as $qty) {
                    $sumFabricado += (float) $qty;
                }
                if ($sumFabricado > 0) {
                    $validated['total_producto_terminado_fabricado'] = $sumFabricado;
                }
            }

            $base = $order->total_programado > 0 ? $order->total_programado : $order->tamano_lote;
            $rendimiento = $base > 0
                ? round(($validated['total_producto_terminado_fabricado'] / $base) * 100, 2)
                : 100.0;

            $posicionInput = strtoupper(trim($validated['posicion_archivo_fisico']));
            $numArch = null;
            $slot = 1;

            if (preg_match('/(?:ARCHIVADOR|A)\s*#?\s*(\d+)/i', $posicionInput, $matches)) {
                $numArch = (int)$matches[1];
            }
            if (preg_match('/(?:SLOT|S)\s*#?\s*([1-4])/i', $posicionInput, $matchesSlot)) {
                $slot = (int)$matchesSlot[1];
            }

            if ($numArch && $numArch >= 1 && $numArch <= 210 && Schema::hasTable('batch_record_archive_locations')) {
                $nivel = (int)ceil($numArch / 42);
                $cara = ($numArch % 2 !== 0) ? 'VISIBLE' : 'POSTERIOR';
                $posicionInput = "R 1 N {$nivel} A {$numArch} S {$slot}";

                // Verificar si el slot físico está ocupado por otra orden distinta
                $conflict = DB::table('batch_record_archive_locations')
                    ->where('rack', 'RACK 1')
                    ->where('archivador_numero', $numArch)
                    ->where('slot', $slot)
                    ->where(function($q) use ($order) {
                        $q->where('maquila_production_order_id', '!=', $order->id)
                          ->orWhereNull('maquila_production_order_id');
                    })
                    ->first();

                if ($conflict && strtoupper(trim($conflict->lote)) !== strtoupper(trim($order->lote))) {
                    DB::rollBack();
                    return redirect()->back()
                        ->withInput()
                        ->with('error', "El Archivador #{$numArch} Slot {$slot} ya se encuentra ocupado por el Lote '{$conflict->lote}' (OP {$conflict->op_number}). Por favor seleccione un slot disponible.");
                }

                DB::table('batch_record_archive_locations')
                    ->where('maquila_production_order_id', $order->id)
                    ->orWhere('lote', $order->lote)
                    ->delete();

                DB::table('batch_record_archive_locations')->updateOrInsert(
                    [
                        'rack' => 'RACK 1',
                        'nivel' => $nivel,
                        'archivador_numero' => $numArch,
                        'slot' => $slot,
                    ],
                    [
                        'cara' => $cara,
                        'lote' => strtoupper(trim($order->lote)),
                        'op_number' => $order->op,
                        'producto_nombre' => $order->producto_nombre,
                        'tipo_origen' => 'MAQUILA',
                        'maquila_production_order_id' => $order->id,
                        'fecha_archivo' => $validated['fecha_llegada_br'],
                        'updated_at' => now(),
                    ]
                );
            }

            $order->update([
                'fecha_llegada_br' => $validated['fecha_llegada_br'],
                'total_producto_terminado_fabricado' => $validated['total_producto_terminado_fabricado'],
                'rendimiento_real' => $rendimiento,
                'posicion_archivo_fisico' => $posicionInput,
                'estado' => 'BR REVISION DT'
            ]);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'LLEGADA_BATCH_RECORD',
                'model_type' => 'App\Models\MaquilaProductionOrder',
                'model_id' => $order->id,
                'reason' => "Llegada del Batch Record físico para OP {$order->op} (Lote: {$order->lote}). Total fabricado: {$order->total_producto_terminado_fabricado}, Rendimiento: {$rendimiento}%. Ubicación física: {$order->posicion_archivo_fisico}. Estado: BR REVISION DT.",
                'new_values' => json_encode($order->only(['fecha_llegada_br', 'total_producto_terminado_fabricado', 'rendimiento_real', 'posicion_archivo_fisico', 'estado'])),
                'ip_address' => $request->ip()
            ]);

            DB::commit();

            return redirect()->route('maquila.show', $order->id)
                ->with('success', "Batch Record ingresado exitosamente al archivo físico en '{$order->posicion_archivo_fisico}'. Total Fabricado: " . number_format($order->total_producto_terminado_fabricado, 2) . " unidades. Rendimiento Operativo: {$rendimiento}%. Estado: BR REVISION DT.");

        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error al registrar llegada del BR: ' . $e->getMessage());
        }
    }

    /**
     * Paso 5: Revisión Director Técnico & Producción -> pasa a BR REVISION CALIDAD
     */
    public function revisionDt(Request $request, $id)
    {
        $this->checkQaNotAllowed();
        $validated = $request->validate([
            'estado_br_dt' => 'required|in:ABIERTO,CERRADO',
            'comentario_dt' => 'required|string|min:3'
        ]);

        $order = MaquilaProductionOrder::findOrFail($id);

        DB::beginTransaction();
        try {
            $order->update([
                'estado_br_dt' => $validated['estado_br_dt'],
                'comentario_dt' => $validated['comentario_dt'],
                'fecha_revision_dt' => now(),
                'usuario_dt_id' => Auth::id(),
                'estado' => 'BR REVISION CALIDAD'
            ]);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'REVISION_DT_BATCH_RECORD',
                'model_type' => 'App\Models\MaquilaProductionOrder',
                'model_id' => $order->id,
                'reason' => "Revisión DT y Producción para OP {$order->op}: Decisión = {$validated['estado_br_dt']}. Comentario: {$validated['comentario_dt']}. Avanza a BR REVISION CALIDAD.",
                'new_values' => json_encode(['estado_br_dt' => $validated['estado_br_dt'], 'comentario_dt' => $validated['comentario_dt'], 'estado' => 'BR REVISION CALIDAD']),
                'ip_address' => $request->ip()
            ]);

            DB::commit();

            return redirect()->back()
                ->with('success', "Revisión DT y Producción completada ({$validated['estado_br_dt']}). El Batch Record avanza a BR REVISION CALIDAD.");

        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error al registrar revisión DT: ' . $e->getMessage());
        }
    }

    /**
     * Paso 6: Revisión Aseguramiento de Calidad (QA) & Liberación Final
     */
    public function revisionCalidad(Request $request, $id)
    {
        $validated = $request->validate([
            'certificado_fisicoquimico' => 'required|in:SI,NO,NO_APLICA',
            'certificado_microbiologico' => 'required|in:SI,NO,NO_APLICA',
            'certificado_endotoxinas' => 'required|in:SI,NO,NO_APLICA',
            'liberar_br' => 'nullable|boolean',
            'fecha_liberacion_br' => 'nullable|date',
            'estado_br_calidad' => 'required|in:ABIERTO,CERRADO',
            'observaciones_calidad' => 'nullable|string'
        ]);

        $order = MaquilaProductionOrder::findOrFail($id);

        DB::beginTransaction();
        try {
            // Regla de resolución de cierre:
            // Si DT = CERRADO Y Calidad = CERRADO -> BR CERRADO
            // Si cualquiera es ABIERTO -> BR ABIERTO
            $estadoFinal = ($order->estado_br_dt === 'CERRADO' && $validated['estado_br_calidad'] === 'CERRADO')
                ? 'BR CERRADO'
                : 'BR ABIERTO';

            $isLiberar = !empty($validated['liberar_br']) || $request->input('liberar_br') == '1' || $request->input('liberar_br') === 'on' || $request->input('liberar_br') === true;

            $order->update([
                'certificado_fisicoquimico' => $validated['certificado_fisicoquimico'],
                'certificado_microbiologico' => $validated['certificado_microbiologico'],
                'certificado_endotoxinas' => $validated['certificado_endotoxinas'],
                'liberar_br' => $isLiberar ? DB::raw('true') : DB::raw('false'),
                'fecha_liberacion_br' => $isLiberar ? ($validated['fecha_liberacion_br'] ?? Carbon::today()) : null,
                'estado_br_calidad' => $validated['estado_br_calidad'],
                'observaciones_calidad' => $validated['observaciones_calidad'] ?? null,
                'usuario_calidad_id' => Auth::id(),
                'estado' => $estadoFinal
            ]);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'REVISION_QA_LIBERACION_BATCH_RECORD',
                'model_type' => 'App\Models\MaquilaProductionOrder',
                'model_id' => $order->id,
                'reason' => "Revisión Aseguramiento de Calidad (QA) para OP {$order->op}: Decisión = {$validated['estado_br_calidad']}. Liberado: " . ($isLiberar ? 'SÍ' : 'NO') . ". Resolución Final: {$estadoFinal}.",
                'new_values' => json_encode([
                    'cert_fq' => $order->certificado_fisicoquimico,
                    'cert_micro' => $order->certificado_microbiologico,
                    'cert_endo' => $order->certificado_endotoxinas,
                    'estado_qa' => $order->estado_br_calidad,
                    'estado_final' => $estadoFinal
                ]),
                'ip_address' => $request->ip()
            ]);

            DB::commit();

            $resolucionMsg = $estadoFinal === 'BR CERRADO'
                ? "¡Batch Record y Orden CERRADOS y Liberados formalmente bajo norma 21 CFR Part 11!"
                : "Revisión guardada. El Batch Record permanece ABIERTO debido a observaciones pendientes de resolución.";

            return redirect()->back()->with('success', $resolucionMsg);

        } catch (\Throwable $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error al registrar revisión de calidad: ' . $e->getMessage());
        }
    }

    /**
     * Vista Detallada 360° y Radar de Trazabilidad del Lote
     */
    public function show($id)
    {
        $this->ensureSchema();

        $order = MaquilaProductionOrder::with([
            'maquilador',
            'creator',
            'dtUser',
            'qaUser',
            'product',
            'items.deliveries.user',
        ])->findOrFail($id);

        return view('maquila.radar', compact('order'));
    }

    /**
     * Catálogo Corporativo Nativo de Aurofarma (170 productos oficiales con código AXXXXX)
     */
    public static function getMasterCatalog(): array
    {
        return [
            'A11000' => ['nombre' => 'AUROMECK INYECTABLE', 'presentacion' => 'Frasco x 50 mL', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '5304-DB'],
            'A11001' => ['nombre' => 'AUROMECK INYECTABLE', 'presentacion' => 'Frasco x 500 mL', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '5304-DB'],
            'A11002' => ['nombre' => 'AUROMECK INYECTABLE', 'presentacion' => 'Frasco x 200 mL', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '5304-DB'],
            'A11003' => ['nombre' => 'ANAPIRAN', 'presentacion' => 'Frasco x 50 mL', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '5906-DB'],
            'A11004' => ['nombre' => 'BOLDEBIG 50', 'presentacion' => 'Frasco x 50 mL', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '6009-MV'],
            'A11005' => ['nombre' => 'BOLDEBIG 50', 'presentacion' => 'Frasco x 250 mL', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '6009-MV'],
            'A11006' => ['nombre' => 'BOLDEBIG 50', 'presentacion' => 'Frasco x 500 mL', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '6009-MV'],
            'A11007' => ['nombre' => 'CABATEL', 'presentacion' => 'Frasco x 20 mL', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '2332-DB'],
            'A11008' => ['nombre' => 'CABATEL', 'presentacion' => 'Frasco x 500 mL', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '2332-DB'],
            'A11009' => ['nombre' => 'AURO DIARREGAN', 'presentacion' => 'Caja x 10 Sobres', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '3494-MV'],
            'A11010' => ['nombre' => 'AURO DIARREGAN', 'presentacion' => 'Caja x 50 Sobres', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '3494-MV'],
            'A11011' => ['nombre' => 'ERIPANTO INYECTABLE', 'presentacion' => 'Frasco x 50 mL', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '4797-DB'],
            'A11012' => ['nombre' => 'ERIPANTO MASTITIS', 'presentacion' => 'Caja 4 x 12 mL', 'forma' => 'SUSPENSIÓN INTRAMAMARIA', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '2347-DB'],
            'A11013' => ['nombre' => 'ERIPANTO', 'presentacion' => 'Sobre x 24 G', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '2347-DB'],
            'A11014' => ['nombre' => 'Q FOS 25', 'presentacion' => 'Sobre x 250 GR', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '8135-MV'],
            'A11015' => ['nombre' => 'Q FOS 25', 'presentacion' => 'Sobre x 1 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '8135-MV'],
            'A11016' => ['nombre' => 'Q NORFLOXAN', 'presentacion' => 'Frasco x 20 mL', 'forma' => 'SOLUCIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 30, 'ica' => '7933-MV'],
            'A11017' => ['nombre' => 'Q NORFLOXAN', 'presentacion' => 'Frasco x 100 mL', 'forma' => 'SOLUCIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 30, 'ica' => '7933-MV'],
            'A11018' => ['nombre' => 'Q NORFLOXAN', 'presentacion' => 'Frasco x 1000 mL', 'forma' => 'SOLUCIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 30, 'ica' => '7933-MV'],
            'A11019' => ['nombre' => 'Q OXY 200 LA', 'presentacion' => 'Frasco x 50 mL', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '8107-MV'],
            'A11020' => ['nombre' => 'Q OXY 200 LA', 'presentacion' => 'Frasco x 500 mL', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '8107-MV'],
            'A11021' => ['nombre' => 'Q TARTILO 100', 'presentacion' => 'Sobre x 250 G', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 18, 'ica' => '7934-MV'],
            'A11022' => ['nombre' => 'Q TARTILO 100', 'presentacion' => 'Sobre x 1 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 18, 'ica' => '7934-MV'],
            'A11023' => ['nombre' => 'QTYCON', 'presentacion' => 'Tubo x 30 G', 'forma' => 'GEL ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '5554-MV'],
            'A11024' => ['nombre' => 'SULFATROPHIN', 'presentacion' => 'Frasco x 10 mL', 'forma' => 'SUSPENSIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '5320-DB'],
            'A11025' => ['nombre' => 'SULFATROPHIN', 'presentacion' => 'Frasco x 50 mL', 'forma' => 'SUSPENSIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '5320-DB'],
            'A11026' => ['nombre' => 'SULFATROPHIN', 'presentacion' => 'Frasco x 100 mL', 'forma' => 'SUSPENSIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '5320-DB'],
            'A11027' => ['nombre' => 'SULFATROPHIN', 'presentacion' => 'Frasco x 50 mL', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '5630-DB'],
            'A11028' => ['nombre' => 'SULFATROPHIN', 'presentacion' => 'Frasco x 10 mL', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '5630-DB'],
            'A11029' => ['nombre' => 'SULFATROPHIN', 'presentacion' => 'Frasco x 100 mL', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '5630-DB'],
            'A11030' => ['nombre' => 'SULFATROPHIN', 'presentacion' => 'Frasco x 1000 mL', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '5630-DB'],
            'A11031' => ['nombre' => 'AURO UNGUENTO', 'presentacion' => 'Tarro x 100 G', 'forma' => 'UNGÜENTO', 'unidad' => 'UND', 'vigencia' => 48, 'ica' => '3439-BD'],
            'A11032' => ['nombre' => 'AURO UNGUENTO', 'presentacion' => 'Tarro x 500 G', 'forma' => 'UNGÜENTO', 'unidad' => 'UND', 'vigencia' => 48, 'ica' => '3439-BD'],
            'A11033' => ['nombre' => 'AUROTEL', 'presentacion' => 'Jeringa x 2.5 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4474-DB'],
            'A11034' => ['nombre' => 'AUROTEL', 'presentacion' => 'Jeringa x 5.0 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4474-DB'],
            'A11035' => ['nombre' => 'AUROZOLE 25 CO', 'presentacion' => 'Frasco x 120 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '6631-MV'],
            'A11036' => ['nombre' => 'AUROZOLE 25 CO', 'presentacion' => 'Frasco x 500 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '6631-MV'],
            'A11037' => ['nombre' => 'AUROZOLE 25 CO', 'presentacion' => 'Frasco x 1000 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '6631-MV'],
            'A11038' => ['nombre' => 'AUROZOLE 25 CO', 'presentacion' => 'Frasco x 2000 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '6631-MV'],
            'A11039' => ['nombre' => 'AVICUR POLVO', 'presentacion' => 'Sobre x 20 G', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '4638-DB'],
            'A11040' => ['nombre' => 'AVICUR POLVO', 'presentacion' => 'Sobre x 1 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '4638-DB'],
            'A11041' => ['nombre' => 'AVICUR POLVO', 'presentacion' => 'Bolsa x 12.5 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '4638-DB'],
            'A11042' => ['nombre' => 'PORCIX', 'presentacion' => 'Sobre x 20 GR', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 48, 'ica' => '2539-DB'],
            'A11043' => ['nombre' => 'Q IVERMEC 3.5', 'presentacion' => 'Frasco x 50 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '8008-MV'],
            'A11044' => ['nombre' => 'Q IVERMEC 3.5', 'presentacion' => 'Frasco x 250 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '8008-MV'],
            'A11045' => ['nombre' => 'Q IVERMEC 3.5', 'presentacion' => 'Frasco x 500 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '8008-MV'],
            'A11046' => ['nombre' => 'RAFOXANIDE', 'presentacion' => 'Jeringa x 30 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '3678-DB'],
            'A11047' => ['nombre' => 'RAFOXANIDE', 'presentacion' => 'Frasco x 120 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '3678-DB'],
            'A11048' => ['nombre' => 'RAFOXANIDE', 'presentacion' => 'Frasco x 1000 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '3678-DB'],
            'A11049' => ['nombre' => 'Q B COMPLEX', 'presentacion' => 'Frasco x 10 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => null],
            'A11050' => ['nombre' => 'Q TARTILO 100', 'presentacion' => 'Sobre x 50 GR', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 18, 'ica' => '7934-MV'],
            'A11051' => ['nombre' => 'COCCIDIOL', 'presentacion' => 'Sobre x 25 GR', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 48, 'ica' => '2645-DB'],
            'A11052' => ['nombre' => 'COCCIDIOL', 'presentacion' => 'Sobre x 1 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 48, 'ica' => '2645-DB'],
            'A11053' => ['nombre' => 'SULFACOCCIDIOL', 'presentacion' => 'Sobre x 25 G', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 48, 'ica' => '3106-DB'],
            'A11054' => ['nombre' => 'AUROCHAMPU P', 'presentacion' => 'Frasco x 120 ML', 'forma' => 'SHAMPOO TÓPICO', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '6343-MV'],
            'A11055' => ['nombre' => 'CIPERMETRINA 15 EC', 'presentacion' => 'Frasco x 20 ML', 'forma' => 'CONCENTRADO EMULSIONABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '6671-MV'],
            'A11056' => ['nombre' => 'CIPERMETRINA 15 EC', 'presentacion' => 'Frasco x 100 ML', 'forma' => 'CONCENTRADO EMULSIONABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '6671-MV'],
            'A11057' => ['nombre' => 'CIPERMETRINA 15 EC', 'presentacion' => 'Frasco x 500 ML', 'forma' => 'CONCENTRADO EMULSIONABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '6671-MV'],
            'A11058' => ['nombre' => 'CIPERMETRINA 15 EC', 'presentacion' => 'Frasco x 1000 ML', 'forma' => 'CONCENTRADO EMULSIONABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '6671-MV'],
            'A11059' => ['nombre' => 'PULPHOX', 'presentacion' => 'Tarro x 100 G', 'forma' => 'POLVO TÓPICO', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '6199-MV'],
            'A11060' => ['nombre' => 'AUROFARVIT INYECTABLE', 'presentacion' => 'Frasco x 10 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4946-DB'],
            'A11061' => ['nombre' => 'AUROFARVIT INYECTABLE', 'presentacion' => 'Frasco x 50 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4946-DB'],
            'A11062' => ['nombre' => 'AUROFARVIT INYECTABLE', 'presentacion' => 'Frasco x 250 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4946-DB'],
            'A11063' => ['nombre' => 'AUROFARVIT INYECTABLE', 'presentacion' => 'Frasco x 500 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4946-DB'],
            'A11064' => ['nombre' => 'AUROFARVIT ORAL', 'presentacion' => 'Frasco x 120 ML', 'forma' => 'SOLUCIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4919-DB'],
            'A11065' => ['nombre' => 'AUROFARVIT ORAL', 'presentacion' => 'Frasco x 1000 ML', 'forma' => 'SOLUCIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4919-DB'],
            'A11066' => ['nombre' => 'AUROFARVIT ORAL', 'presentacion' => 'Garrafa x 4000 ML', 'forma' => 'SOLUCIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4919-DB'],
            'A11067' => ['nombre' => 'AUROVITEL', 'presentacion' => 'Sobre x 20 G', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4551-DB'],
            'A11068' => ['nombre' => 'AUROVITEL', 'presentacion' => 'Sobre x 1 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4551-DB'],
            'A11069' => ['nombre' => 'BRILLA PEL', 'presentacion' => 'Sobre x 150 G', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '5701-SL'],
            'A11070' => ['nombre' => 'BRILLA PEL', 'presentacion' => 'Sobre x 1 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '5701-SL'],
            'A11071' => ['nombre' => 'ERIPANTO', 'presentacion' => 'Sobre x 1 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '2347-DB'],
            'A11072' => ['nombre' => 'Q B COMPLEX', 'presentacion' => 'Frasco x 500 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => null],
            'A11073' => ['nombre' => 'Q OXY 200 LA', 'presentacion' => 'Frasco x 100 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '8107-MV'],
            'A11074' => ['nombre' => 'AUROFARVIT INYECTABLE', 'presentacion' => 'Frasco x 100 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4946-DB'],
            'A11075' => ['nombre' => 'AUROTEL', 'presentacion' => 'Frasco x 10 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4474-DB'],
            'A11076' => ['nombre' => 'Q OXY 200 LA', 'presentacion' => 'Frasco x 250 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '8107-MV'],
            'A11077' => ['nombre' => 'SULFACOCCIDIOL', 'presentacion' => 'Sobre x 1 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 48, 'ica' => '3106-DB'],
            'A11078' => ['nombre' => 'MELOXIDOL', 'presentacion' => 'Frasco x 10 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '7872-MV'],
            'A11079' => ['nombre' => 'MELOXIDOL', 'presentacion' => 'Frasco x 50 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '7872-MV'],
            'A11080' => ['nombre' => 'MELOXIDOL', 'presentacion' => 'Frasco x 100 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '7872-MV'],
            'A11081' => ['nombre' => 'AUROCEF', 'presentacion' => 'Frasco x 1 G', 'forma' => 'POLVO ESTÉRIL INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '7849-MV'],
            'A11082' => ['nombre' => 'AUROCEF', 'presentacion' => 'Frasco x 4 G', 'forma' => 'POLVO ESTÉRIL INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '7849-MV'],
            'A11083' => ['nombre' => 'ANAPIRAN INYECTABLE', 'presentacion' => 'Frasco x 250 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '5906-DB'],
            'A11084' => ['nombre' => 'AUROLITOS SOBRE', 'presentacion' => 'Sobre x 1 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'KG', 'vigencia' => 24, 'ica' => '16582-SL'],
            'A11085' => ['nombre' => 'PENIDEXINA', 'presentacion' => 'Frasco x 4 MILLONES', 'forma' => 'POLVO ESTÉRIL INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '6292-MV'],
            'A11086' => ['nombre' => 'PENIDEXINA', 'presentacion' => 'Frasco x 8 MILLONES', 'forma' => 'POLVO ESTÉRIL INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '6292-MV'],
            'A11087' => ['nombre' => 'AUROTEL', 'presentacion' => 'Frasco x 250 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4474-DB'],
            'A11088' => ['nombre' => 'AUROPUPPY', 'presentacion' => 'Jeringa x 5 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '2538-DB'],
            'A11089' => ['nombre' => 'AUROPUPPY', 'presentacion' => 'Jeringa x 2.5 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '2538-DB'],
            'A11090' => ['nombre' => 'ERIPANTO INYECTABLE', 'presentacion' => 'Frasco x 100 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '4797-DB'],
            'A11091' => ['nombre' => 'DILUYENTE AUROCEF', 'presentacion' => 'Frasco x 20 ML', 'forma' => 'SOLUCIÓN DILUYENTE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '7849-MV'],
            'A11092' => ['nombre' => 'DILUYENTE AUROCEF', 'presentacion' => 'Frasco x 80 ML', 'forma' => 'SOLUCIÓN DILUYENTE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '7849-MV'],
            'A11093' => ['nombre' => 'BRIO PERFORMANCE', 'presentacion' => 'Tarro x 2 KG', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11094' => ['nombre' => 'BRIO INCREASE', 'presentacion' => 'Tarro x 2 KG', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11095' => ['nombre' => 'BRIO JOINTS', 'presentacion' => 'Tarro x 2 KG', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11096' => ['nombre' => 'EQUINOLISINA', 'presentacion' => 'Tarro x 1 KG', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11097' => ['nombre' => 'BRILLA PEL', 'presentacion' => 'Tarro x 2 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '5701-SL'],
            'A11098' => ['nombre' => 'BRIO PERFORMANCE', 'presentacion' => 'Sobre x 300 G', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11099' => ['nombre' => 'AUROPETS INCREASE', 'presentacion' => 'Tarro x 200 G', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '15874-SL'],
            'A11100' => ['nombre' => 'AUROPETS PERFORMANCE', 'presentacion' => 'Tarro x 200 G', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '25873-SL'],
            'A11101' => ['nombre' => 'AUROPETS SENIOR', 'presentacion' => 'Tarro x 200 G', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '15977-SL'],
            'A11102' => ['nombre' => 'BRILLAPEL EMULSION', 'presentacion' => 'Frasco x 130 ML', 'forma' => 'EMULSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '16010-SL'],
            'A11103' => ['nombre' => 'BRILLAPEL EMULSION', 'presentacion' => 'Frasco x 270 ML', 'forma' => 'EMULSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '16010-SL'],
            'A11104' => ['nombre' => 'BRILLAPEL EMULSION', 'presentacion' => 'Frasco x 550 ML', 'forma' => 'EMULSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '16010-SL'],
            'A11105' => ['nombre' => 'BRILLA PEL', 'presentacion' => 'Tarro x 250 G', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '5701-SL'],
            'A11106' => ['nombre' => 'AUROTILMICOSIN', 'presentacion' => 'Frasco x 240 ML', 'forma' => 'SOLUCIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '10424-MV'],
            'A11107' => ['nombre' => 'AUROTILMICOSIN', 'presentacion' => 'Frasco x 1000 ML', 'forma' => 'SOLUCIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '10424-MV'],
            'A11108' => ['nombre' => 'BRIO EQBALANCE', 'presentacion' => 'Sobre x 40 G', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11109' => ['nombre' => 'BRIO EQBALANCE', 'presentacion' => 'Tarro x 1 KG', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11110' => ['nombre' => 'BRIO EQBALANCE', 'presentacion' => 'Balde x 5 KG', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11111' => ['nombre' => 'BRIO ENERGY', 'presentacion' => 'Jeringa x 30 ML', 'forma' => 'GEL ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11112' => ['nombre' => 'BRIO ENERGY', 'presentacion' => 'Frasco x 1000 ML', 'forma' => 'SOLUCIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11113' => ['nombre' => 'EQUINOLISINA', 'presentacion' => 'Sobre x 50 G', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11114' => ['nombre' => 'FLORMIX', 'presentacion' => 'Frasco x 1000 ML', 'forma' => 'SOLUCIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '10453-MV'],
            'A11115' => ['nombre' => 'FLORMIX', 'presentacion' => 'Garrafa x 4000 ML', 'forma' => 'SOLUCIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '10453-MV'],
            'A11116' => ['nombre' => 'FLORMIX', 'presentacion' => 'Garrafa x 2000 ML', 'forma' => 'SOLUCIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '10453-MV'],
            'A11117' => ['nombre' => 'AURODIARREGAN NF', 'presentacion' => 'Caja 10 Sobres x 10 G', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '3494-MV'],
            'A11118' => ['nombre' => 'AURODIARREGAN NF', 'presentacion' => 'Caja 50 Sobres x 10 G', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '3494-MV'],
            'A11119' => ['nombre' => 'CABATEL NF', 'presentacion' => 'Jeringa x 20 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '10488-MV'],
            'A11120' => ['nombre' => 'CABATEL NF', 'presentacion' => 'Frasco x 100 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '10488-MV'],
            'A11121' => ['nombre' => 'CABATEL NF', 'presentacion' => 'Frasco x 500 ML', 'forma' => 'SUSPENSIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '10488-MV'],
            'A11122' => ['nombre' => 'AUROFRESH CHAMPU', 'presentacion' => 'Frasco x 120 ML', 'forma' => 'SHAMPOO TÓPICO', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '10506-MV'],
            'A11123' => ['nombre' => 'AUROFRESH CHAMPU', 'presentacion' => 'Frasco x 250 ML', 'forma' => 'SHAMPOO TÓPICO', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '10506-MV'],
            'A11124' => ['nombre' => 'AUROFRESH CHAMPU', 'presentacion' => 'Frasco x 1000 ML', 'forma' => 'SHAMPOO TÓPICO', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '10506-MV'],
            'A11125' => ['nombre' => 'AUROFRESH CHAMPU', 'presentacion' => 'Garrafa x 2000 ML', 'forma' => 'SHAMPOO TÓPICO', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '10506-MV'],
            'A11126' => ['nombre' => 'AUROPETS JABON', 'presentacion' => 'Barra x 100 GR', 'forma' => 'JABÓN SÓLIDO', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '10524-MV'],
            'A11127' => ['nombre' => 'AUROPETS JABON', 'presentacion' => 'Barra x 30 G', 'forma' => 'JABÓN SÓLIDO', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '10524-MV'],
            'A11128' => ['nombre' => 'CIPROFARM 20%', 'presentacion' => 'Sobre x 1 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '10661-MV'],
            'A11130' => ['nombre' => 'ERIPANTO INYECTABLE', 'presentacion' => 'Frasco x 250 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '4797-DB'],
            'A11131' => ['nombre' => 'AUROTILMICOSIN', 'presentacion' => 'Gotero x 10 ML', 'forma' => 'SOLUCIÓN ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '10424-MV'],
            'A11132' => ['nombre' => 'AURODIARREGAN NF', 'presentacion' => 'Caja 10 Sobres x 20 G', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '3494-MV'],
            'A11133' => ['nombre' => 'AURODIARREGAN NF', 'presentacion' => 'Caja 50 Sobres x 20 G', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '3494-MV'],
            'A11134' => ['nombre' => 'DOXYCOL', 'presentacion' => 'Sobre x 1 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'KG', 'vigencia' => 24, 'ica' => '10756-MV'],
            'A11135' => ['nombre' => 'FERRYDECK', 'presentacion' => 'Frasco x 50 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '11013-MV'],
            'A11136' => ['nombre' => 'FERRYDECK', 'presentacion' => 'Frasco x 100 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '11013-MV'],
            'A11137' => ['nombre' => 'CREO TAY', 'presentacion' => 'Frasco x 120 ML', 'forma' => 'SOLUCIÓN DESINFECTANTE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '2262-DB'],
            'A11138' => ['nombre' => 'CREO TAY', 'presentacion' => 'Frasco x 250 ML', 'forma' => 'SOLUCIÓN DESINFECTANTE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '2262-DB'],
            'A11139' => ['nombre' => 'CREO TAY', 'presentacion' => 'Frasco x 500 ML', 'forma' => 'SOLUCIÓN DESINFECTANTE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '2262-DB'],
            'A11140' => ['nombre' => 'CREO TAY', 'presentacion' => 'Frasco x 1000 ML', 'forma' => 'SOLUCIÓN DESINFECTANTE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '2262-DB'],
            'A11141' => ['nombre' => 'CREO TAY', 'presentacion' => 'Garrafa x 3800 ML', 'forma' => 'SOLUCIÓN DESINFECTANTE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '2262-DB'],
            'A11142' => ['nombre' => 'CREO TAY', 'presentacion' => 'Garrafa x 20 L', 'forma' => 'SOLUCIÓN DESINFECTANTE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '2262-DB'],
            'A11143' => ['nombre' => 'VANOVET', 'presentacion' => 'Frasco x 120 ML', 'forma' => 'SOLUCIÓN DESINFECTANTE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '2497-DB'],
            'A11144' => ['nombre' => 'VANOVET', 'presentacion' => 'Frasco x 1000 ML', 'forma' => 'SOLUCIÓN DESINFECTANTE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '2497-DB'],
            'A11145' => ['nombre' => 'VANOVET', 'presentacion' => 'Garrafa x 18.75 L', 'forma' => 'SOLUCIÓN DESINFECTANTE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '2497-DB'],
            'A11146' => ['nombre' => 'VANOVET', 'presentacion' => 'Garrafa x 3750 ML', 'forma' => 'SOLUCIÓN DESINFECTANTE', 'unidad' => 'UND', 'vigencia' => 36, 'ica' => '2497-DB'],
            'A11147' => ['nombre' => 'GLH 20', 'presentacion' => 'Garrafa x 20 L', 'forma' => 'SOLUCIÓN DESINFECTANTE', 'unidad' => 'UND', 'vigencia' => 12, 'ica' => '10423-MV'],
            'A11148' => ['nombre' => 'GLH 20', 'presentacion' => 'Garrafa x 3800 ML', 'forma' => 'SOLUCIÓN DESINFECTANTE', 'unidad' => 'UND', 'vigencia' => 12, 'ica' => '10423-MV'],
            'A11149' => ['nombre' => 'SULFACOCCIDIOL', 'presentacion' => 'Bolsa x 3 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 48, 'ica' => '3106-DB'],
            'A11150' => ['nombre' => 'DOXYCOL', 'presentacion' => 'Bolsa x 5 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '10756-MV'],
            'A11151' => ['nombre' => 'Q FOS 25', 'presentacion' => 'Bolsa x 25 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '8135-MV'],
            'A11152' => ['nombre' => 'GLH 20', 'presentacion' => 'Frasco x 1000 ML', 'forma' => 'SOLUCIÓN DESINFECTANTE', 'unidad' => 'UND', 'vigencia' => 12, 'ica' => '10423-MV'],
            'A11153' => ['nombre' => 'BRIO JOINTS', 'presentacion' => 'Tarro x 600 GR', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11156' => ['nombre' => 'ANAPIRAN INYECTABLE', 'presentacion' => 'Frasco x 500 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '5906-DB'],
            'A11157' => ['nombre' => 'FORTICAT', 'presentacion' => 'Frasco x 100 ML', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11158' => ['nombre' => 'FORTICAT RENAL', 'presentacion' => 'Frasco x 100 ML', 'forma' => 'SUPLEMENTO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11159' => ['nombre' => 'AUROVITEL', 'presentacion' => 'Sobre x 10 G', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '4551-DB'],
            'A11160' => ['nombre' => 'PHYTO FISH', 'presentacion' => 'Bolsa x 1 KG', 'forma' => 'PREMEZCLA NUTRICIONAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11162' => ['nombre' => 'NEOMIXIN', 'presentacion' => 'Sobre x 20 G', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11163' => ['nombre' => 'NEOMIXIN', 'presentacion' => 'Bolsa x 1 KG', 'forma' => 'POLVO ORAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11165' => ['nombre' => 'VITA MIRABILIS', 'presentacion' => 'Bolsa x 1 KG', 'forma' => 'PREMEZCLA NUTRICIONAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11166' => ['nombre' => 'VITA MIRABILIS', 'presentacion' => 'Bolsa x 5 KG', 'forma' => 'PREMEZCLA NUTRICIONAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11167' => ['nombre' => 'VITA MIRABILIS', 'presentacion' => 'Saco x 10 KG', 'forma' => 'PREMEZCLA NUTRICIONAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11168' => ['nombre' => 'VITA MIRABILIS', 'presentacion' => 'Saco x 25 KG', 'forma' => 'PREMEZCLA NUTRICIONAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11169' => ['nombre' => 'HEPAXYN', 'presentacion' => 'Bolsa x 1 KG', 'forma' => 'PREMEZCLA NUTRICIONAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11170' => ['nombre' => 'POWERQUIN BARRA', 'presentacion' => 'Barra x 100 GR', 'forma' => 'SUPLEMENTO EN BARRA', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11171' => ['nombre' => 'FLY NO MORE', 'presentacion' => 'Frasco x 1500 ML', 'forma' => 'CEBO LÍQUIDO', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A11172' => ['nombre' => 'FERRYDECK', 'presentacion' => 'Frasco x 10 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '11013-MV'],
            'A11173' => ['nombre' => 'ACTIV GEL', 'presentacion' => 'Tubo x 35 G', 'forma' => 'GEL TÓPICO', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '22806-SL'],
            'A11174' => ['nombre' => 'MELOXIDOL AFRICA', 'presentacion' => 'Frasco x 100 ML', 'forma' => 'SOLUCIÓN INYECTABLE', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '7872-MV'],
            'A31000' => ['nombre' => 'Q CLORMUTIN', 'presentacion' => 'Granel x KG', 'forma' => 'POLVO ORAL', 'unidad' => 'KG', 'vigencia' => 24, 'ica' => '8048-MV'],
            'A31003' => ['nombre' => 'Q SULFATYL', 'presentacion' => 'Granel x KG', 'forma' => 'POLVO ORAL', 'unidad' => 'KG', 'vigencia' => 24, 'ica' => '8188-MV'],
            'A31004' => ['nombre' => 'Q TILMICOX', 'presentacion' => 'Granel x KG', 'forma' => 'POLVO ORAL', 'unidad' => 'KG', 'vigencia' => 24, 'ica' => '8131-MV'],
            'A31009' => ['nombre' => 'HEPAXYN', 'presentacion' => 'Bolsa x 5 KG', 'forma' => 'PREMEZCLA NUTRICIONAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A31010' => ['nombre' => 'HEPAXYN', 'presentacion' => 'Bolsa x 10 KG', 'forma' => 'PREMEZCLA NUTRICIONAL', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => null],
            'A31012' => ['nombre' => 'Q FLORFEN', 'presentacion' => 'Bolsa x 1 KG', 'forma' => 'PREMEZCLA', 'unidad' => 'KG', 'vigencia' => 33, 'ica' => '8132-MV'],
            'A31013' => ['nombre' => 'Q FLORFEN', 'presentacion' => 'Bolsa x 5 KG', 'forma' => 'PREMEZCLA', 'unidad' => 'KG', 'vigencia' => 33, 'ica' => '8132-MV'],
            'A31019' => ['nombre' => 'AUROLISTINA 10%', 'presentacion' => 'Granel x KG', 'forma' => 'POLVO ORAL', 'unidad' => 'KG', 'vigencia' => 24, 'ica' => null],
            'A31021' => ['nombre' => 'Q MICOSPECTIN L', 'presentacion' => 'Granel x KG', 'forma' => 'PREMEZCLA', 'unidad' => 'KG', 'vigencia' => 36, 'ica' => '8134-MV'],
            'A31025' => ['nombre' => 'ACTIV GEL', 'presentacion' => 'Pote x KG', 'forma' => 'GEL TÓPICO', 'unidad' => 'UND', 'vigencia' => 24, 'ica' => '22806-SL'],
            'A31026' => ['nombre' => 'GRANEL AUROESENCIAL', 'presentacion' => 'Granel x KG', 'forma' => 'PREMEZCLA', 'unidad' => 'KG', 'vigencia' => 24, 'ica' => '21403AL'],
        ];
    }

    /**
     * API Fetch Autocompletado de ítems por código (Autocompleta producto, forma farmacéutica, presentación y vigencia)
     */
    public function apiGetItem($codigo)
    {
        $code = strtoupper(trim((string)$codigo));
        if (empty($code)) {
            return response()->json(['found' => false, 'message' => 'Código no proporcionado']);
        }

        // 0. PRIORIDAD ABSOLUTA: Catálogo Oficial Literal de 1.954 Ítems (Descripciones exactas suministradas por el usuario)
        $exactDesc = \App\Data\MasterItemsCatalog::find($code);
        if ($exactDesc !== null) {
            $master = self::getMasterCatalog();
            $prodNombre = $exactDesc;
            $forma = 'POLVO ORAL';
            $vigencia = 24;
            $unidad = 'UND';
            $ica = null;

            if (isset($master[$code])) {
                $m = $master[$code];
                $prodNombre = $m['nombre'];
                $forma = $m['forma'];
                $vigencia = $m['vigencia'];
                $unidad = $m['unidad'];
                $ica = $m['ica'] ?? null;
            } else {
                if (preg_match('/^(.*?)\s+(FRASCO|CAJA|SOBRE|BOLSA|JERINGA|TUBO|GARRAFA|TARRO|SACO|BOTELLA|POTE|BALDE|ENVASE|AMPOLLETA)\b/i', $exactDesc, $mMatch)) {
                    $prodNombre = trim($mMatch[1]);
                }
                $upper = strtoupper($exactDesc);
                if (str_contains($upper, 'INYECT') || str_contains($upper, 'AMPOLLETA')) {
                    $forma = 'SOLUCIÓN INYECTABLE';
                } elseif (str_contains($upper, 'SUSPENSI') || str_contains($upper, 'ORAL LIQ') || str_contains($upper, 'GOTERO')) {
                    $forma = 'SUSPENSIÓN ORAL';
                } elseif (str_contains($upper, 'GEL') || str_contains($upper, 'UNG') || str_contains($upper, 'POMADA') || str_contains($upper, 'JABON') || str_contains($upper, 'CHAMPU')) {
                    $forma = 'USO TÓPICO / DERMATOLÓGICO';
                }
                if (str_contains($upper, ' X KG') || str_ends_with($upper, ' KG') || str_contains($upper, ' BULTO') || str_contains($upper, ' SACO')) {
                    $unidad = 'KG';
                } elseif (str_contains($upper, ' X L') || str_ends_with($upper, ' L') || str_contains($upper, ' LITRO') || str_contains($upper, ' LITROS')) {
                    $unidad = 'L';
                }
            }

            return response()->json([
                'found' => true,
                'codigo' => $code,
                'descripcion' => $exactDesc,
                'presentacion' => $exactDesc,
                'presentacion_corta' => $exactDesc,
                'referencia_completa' => $exactDesc,
                'unidad' => $unidad,
                'producto_id' => null,
                'producto_nombre' => $prodNombre,
                'forma_farmaceutica' => $forma,
                'vigencia_meses' => $vigencia,
                'registro_ica' => $ica,
            ]);
        }

        // 1. PRIORIDAD 1: Catálogo Maestro Nativo Aurofarma en tiempo O(1) (exacto o flexible)
        $master = self::getMasterCatalog();
        $corpHit = \App\Data\MasterItemsCatalog::findInCorporateCatalog($code, $master);
        if ($corpHit !== null) {
            $mCode = $corpHit['codigo'];
            $m = $corpHit['data'];
            $nombre = trim($m['nombre']);
            $presCorta = trim($m['presentacion']);
            $referencia = (stripos($presCorta, $nombre) !== false) ? $presCorta : trim($nombre . ' ' . $presCorta);

            return response()->json([
                'found' => true,
                'codigo' => $mCode,
                'descripcion' => $nombre,
                'presentacion' => strtoupper($referencia),
                'presentacion_corta' => $presCorta,
                'referencia_completa' => strtoupper($referencia),
                'unidad' => $m['unidad'],
                'producto_id' => null,
                'producto_nombre' => $nombre,
                'forma_farmaceutica' => $m['forma'],
                'vigencia_meses' => $m['vigencia'],
                'registro_ica' => $m['ica'] ?? null,
            ]);
        }

        // Flags de tablas/columnas cacheados 24h (elimina 7 queries a information_schema en cada autocompletado)
        $lookupSchema = Cache::remember('aurotrace_item_lookup_schema_v2', 86400, function () {
            $hasItems = Schema::hasTable('items');
            $hasProducts = Schema::hasTable('products');
            return [
                'has_maquila_catalog' => Schema::hasTable('maquila_catalog_items'),
                'has_pres'            => Schema::hasTable('product_presentations'),
                'has_items'           => $hasItems,
                'items_has_ref'       => $hasItems && Schema::hasColumn('items', 'reference'),
                'items_has_ext'       => $hasItems && Schema::hasColumn('items', 'ext_1_detail'),
                'items_has_uom'       => $hasItems && Schema::hasColumn('items', 'inventory_uom'),
                'has_products_code'   => $hasProducts && Schema::hasColumn('products', 'code'),
            ];
        });

        // 2. PRIORIDAD 2: Catálogo Especializado de Maquilas en Base de Datos
        if ($lookupSchema['has_maquila_catalog']) {
            $catItem = DB::table('maquila_catalog_items')
                ->where('codigo_item', $code)
                ->first()
                ?? DB::table('maquila_catalog_items')
                    ->whereRaw('UPPER(TRIM(codigo_item)) = ?', [$code])
                    ->first();

            if ($catItem) {
                $nombre = trim($catItem->producto_nombre);
                $presCorta = trim($catItem->presentacion);
                $referencia = (stripos($presCorta, $nombre) !== false) ? $presCorta : trim($nombre . ' ' . $presCorta);

                return response()->json([
                    'found' => true,
                    'codigo' => $catItem->codigo_item,
                    'descripcion' => $nombre,
                    'presentacion' => strtoupper($referencia),
                    'presentacion_corta' => $presCorta,
                    'referencia_completa' => strtoupper($referencia),
                    'unidad' => $catItem->unidad_medida,
                    'producto_id' => null,
                    'producto_nombre' => $nombre,
                    'forma_farmaceutica' => $catItem->forma_farmaceutica,
                    'vigencia_meses' => $catItem->vigencia_meses ?? 24,
                    'registro_ica' => $catItem->registro_ica ?? null,
                ]);
            }
        }

        // 3. PRIORIDAD 3: Base de Datos Macro de Productos (product_presentations + products)
        if ($lookupSchema['has_pres']) {
            $presCols = [
                'product_presentations.presentation_code',
                'product_presentations.name as presentation_name',
                'products.id as product_id',
                'products.name as product_name',
                'products.pharmaceutical_form',
                'products.base_unit',
                'products.vigencia_meses',
                'products.ica_license',
            ];

            $pres = DB::table('product_presentations')
                ->join('products', 'products.id', '=', 'product_presentations.product_id')
                ->where('product_presentations.presentation_code', $code)
                ->select($presCols)
                ->first()
                ?? DB::table('product_presentations')
                    ->join('products', 'products.id', '=', 'product_presentations.product_id')
                    ->whereRaw('UPPER(product_presentations.presentation_code) = ?', [$code])
                    ->select($presCols)
                    ->first();

            if ($pres) {
                $nombre = trim($pres->product_name);
                $presCorta = trim($pres->presentation_name);
                $referencia = (stripos($presCorta, $nombre) !== false) ? $presCorta : trim($nombre . ' ' . $presCorta);

                return response()->json([
                    'found' => true,
                    'codigo' => $pres->presentation_code,
                    'descripcion' => $nombre,
                    'presentacion' => strtoupper($referencia),
                    'presentacion_corta' => $presCorta,
                    'referencia_completa' => strtoupper($referencia),
                    'unidad' => $pres->base_unit ?? 'UND',
                    'producto_id' => $pres->product_id,
                    'producto_nombre' => $nombre,
                    'forma_farmaceutica' => $pres->pharmaceutical_form ?? 'POLVO ORAL',
                    'vigencia_meses' => $pres->vigencia_meses ?? 24,
                    'registro_ica' => $pres->ica_license ?? null,
                ]);
            }
        }

        // 4. PRIORIDAD 4: Buscar en tabla items general (DMS / ERP) aprovechando índice UNIQUE de `item_code`
        if ($lookupSchema['has_items']) {
            $hasRef = $lookupSchema['items_has_ref'];
            $hasExt = $lookupSchema['items_has_ext'];
            $hasUom = $lookupSchema['items_has_uom'];

            $codePadded = str_pad($code, 7, '0', STR_PAD_LEFT);
            $item = DB::table('items')
                ->whereIn('item_code', array_values(array_unique([$code, $codePadded])))
                ->first();

            if (!$item) {
                $q1 = DB::table('items')->whereRaw('UPPER(TRIM(CAST(item_code AS TEXT))) IN (?, ?)', [$code, $codePadded]);
                if ($hasRef) {
                    $q1->orWhereRaw('UPPER(TRIM(CAST(reference AS TEXT))) IN (?, ?)', [$code, $codePadded]);
                }
                $item = $q1->first();
            }

            if ($item) {
                $desc = trim($item->description);
                $ref = $hasRef ? trim($item->reference ?? '') : '';
                $ext = $hasExt ? trim($item->ext_1_detail ?? '') : '';
                $uom = ($hasUom && in_array(strtoupper($item->inventory_uom ?? ''), ['UND', 'UNIDAD', 'FRASCO', 'CAJA', 'BOLSA', 'JERINGA', 'L', 'KG'])) ? $item->inventory_uom : 'UND';

                $prodNombre = $desc;
                $presentacion = $ext ?: ($ref ?: 'UNIDAD');
                $forma = 'POLVO ORAL';

                if (preg_match('/^(.*?)\s+(FRASCO|CAJA|SOBRE|BOLSA|JERINGA|TUBO|GARRAFA|TARRO|SACO|BOTELLA|POTE|BALDE|ENVASE|AMPOLLETA)\s*(.*)$/i', $desc, $matches)) {
                    $prodNombre = trim($matches[1]);
                    $presentacion = trim($matches[2] . ' ' . $matches[3]);
                }

                $upperDesc = strtoupper($desc . ' ' . $presentacion);
                if (str_contains($upperDesc, 'INYECT') || str_contains($upperDesc, 'FRASCO') || str_contains($upperDesc, 'AMPOLLETA')) {
                    $forma = 'SOLUCIÓN INYECTABLE';
                } elseif (str_contains($upperDesc, 'SUSPENSI') || str_contains($upperDesc, 'ORAL LIQ')) {
                    $forma = 'SUSPENSIÓN ORAL';
                } elseif (str_contains($upperDesc, 'GEL') || str_contains($upperDesc, 'UNG') || str_contains($upperDesc, 'POMADA')) {
                    $forma = 'GEL / TÓPICO';
                } elseif (str_contains($upperDesc, 'CHAMPU') || str_contains($upperDesc, 'JABON')) {
                    $forma = 'USO TÓPICO / DERMATOLÓGICO';
                } elseif (str_contains($upperDesc, 'DESINFECT') || str_contains($upperDesc, 'GARRAFA')) {
                    $forma = 'SOLUCIÓN DESINFECTANTE';
                } elseif (str_contains($upperDesc, 'POLVO') || str_contains($upperDesc, 'SOBRE') || str_contains($upperDesc, 'PREMEZCLA')) {
                    $forma = 'POLVO ORAL';
                }

                $referencia = !empty($desc) ? $desc : trim($prodNombre . ' ' . $presentacion);

                return response()->json([
                    'found' => true,
                    'codigo' => $item->item_code,
                    'descripcion' => $desc,
                    'presentacion' => strtoupper($referencia),
                    'presentacion_corta' => $presentacion,
                    'referencia_completa' => strtoupper($referencia),
                    'unidad' => $uom,
                    'producto_id' => null,
                    'producto_nombre' => $prodNombre,
                    'forma_farmaceutica' => $forma,
                    'vigencia_meses' => 24,
                ]);
            }
        }

        // 5. PRIORIDAD 5: Buscar en tabla products por code exacto (solo si la columna existe)
        if (!empty($lookupSchema['has_products_code'])) {
            $product = DB::table('products')->where('code', $code)->first()
                ?? DB::table('products')->whereRaw('UPPER(TRIM(code)) = ?', [$code])->first();
            if ($product) {
                return response()->json([
                    'found' => true,
                    'codigo' => $product->code ?? $code,
                    'descripcion' => $product->name,
                    'presentacion' => $product->presentation ?? 'FRASCO',
                    'unidad' => $product->base_unit ?? 'KG',
                    'producto_id' => $product->id,
                    'producto_nombre' => $product->name,
                    'forma_farmaceutica' => $product->pharmaceutical_form ?? 'SOLUCIÓN INYECTABLE',
                    'vigencia_meses' => $product->vigencia_meses ?? 24,
                ]);
            }
        }

        return response()->json([
            'found' => false,
            'message' => 'Código de ítem no encontrado en el catálogo maestro.'
        ]);
    }

    /**
     * Formulario de Edición de Expediente / API JSON
     */
    public function edit(Request $request, $id)
    {
        $this->checkQaNotAllowed();
        $this->ensureSchema();
        $order = MaquilaProductionOrder::with(['maquilador', 'items'])->findOrFail($id);

        if ($request->wantsJson() || $request->ajax()) {
            $maquiladores = Maquilador::select('id', 'nombre')->orderBy('nombre')->get();
            $archiveLocation = Schema::hasTable('batch_record_archive_locations') 
                ? DB::table('batch_record_archive_locations')->where('lote', $order->lote)->first() 
                : null;

            return response()->json([
                'success' => true,
                'order' => $order,
                'maquiladores' => $maquiladores,
                'archive_location' => $archiveLocation
            ]);
        }

        $maquiladores = Maquilador::whereRaw('"activo" IS NOT FALSE')->orderBy('nombre')->get();
        $productos = Product::where('status', 'ACTIVO')->orderBy('name')->get();

        return view('maquila.edit', compact('order', 'maquiladores', 'productos'));
    }

    /**
     * Actualizar datos de la Orden de Maquila y Expediente (21 CFR Part 11 Audit Trail)
     */
    public function update(Request $request, $id)
    {
        $this->checkQaNotAllowed();
        $this->ensureSchema();
        $order = MaquilaProductionOrder::with('items')->findOrFail($id);

        $validated = $request->validate([
            'op' => 'required|string|max:100',
            'lote' => 'required|string|max:100',
            'numero_odm' => 'nullable|string|max:100',
            'producto_nombre' => 'required|string|max:255',
            'producto_id' => 'nullable',
            'forma_farmaceutica' => 'nullable|string|max:100',
            'maquilador_id' => 'required|exists:maquiladores,id',
            'tamano_lote' => 'nullable|numeric|min:0',
            'unidad_medida' => 'nullable|string|max:20',
            'fecha_creacion' => 'nullable|date',
            'fecha_fabricacion' => 'nullable|string',
            'fecha_vencimiento' => 'nullable|string',
            'fecha_envio_maquila' => 'nullable|date',
            'fecha_llegada_br' => 'nullable|date',
            'total_producto_terminado_fabricado' => 'nullable|numeric|min:0',
            'rendimiento_real' => 'nullable|numeric|min:0',
            'estado' => 'nullable|string|max:100',
            'observaciones' => 'nullable|string',
            'posicion_archivo_fisico' => 'nullable|string|max:255',
            'archivador_numero' => 'nullable|integer|min:1|max:210',
        ]);

        DB::beginTransaction();
        try {
            $oldValues = $order->toArray();

            // 1. Limpiar ODM si viene
            if (!empty($validated['numero_odm'])) {
                $odmRaw = strtoupper(trim($validated['numero_odm']));
                if (!str_starts_with($odmRaw, 'ODM-')) {
                    $odmRaw = 'ODM-' . $odmRaw;
                }
                $validated['numero_odm'] = $odmRaw;
            }

            // 3. Formatear posición física abreviada si viene
            if (!empty($validated['posicion_archivo_fisico'])) {
                $posStr = preg_replace(
                    ['/RACK\s*/i', '/NIVEL\s*0?/i', '/ARCHIVADOR\s*#?/i', '/SLOT\s*/i', '/\s*·\s*/'],
                    ['R ', 'N ', 'A ', 'S ', ' '],
                    strtoupper(trim($validated['posicion_archivo_fisico']))
                );
                $validated['posicion_archivo_fisico'] = trim(preg_replace('/\s+/', ' ', $posStr));
            }

            // 4. Actualizar orden principal
            $order->update([
                'op' => strtoupper(trim($validated['op'])),
                'lote' => strtoupper(trim($validated['lote'])),
                'numero_odm' => $validated['numero_odm'] ?? $order->numero_odm,
                'producto_nombre' => strtoupper(trim($validated['producto_nombre'])),
                'producto_id' => $validated['producto_id'] ?? $order->producto_id,
                'forma_farmaceutica' => !empty($validated['forma_farmaceutica']) ? strtoupper(trim($validated['forma_farmaceutica'])) : $order->forma_farmaceutica,
                'maquilador_id' => $validated['maquilador_id'],
                'tamano_lote' => isset($validated['tamano_lote']) ? (float)$validated['tamano_lote'] : $order->tamano_lote,
                'unidad_medida' => $validated['unidad_medida'] ?? $order->unidad_medida,
                'fecha_creacion' => $validated['fecha_creacion'] ?? $order->fecha_creacion,
                'fecha_fabricacion' => $validated['fecha_fabricacion'] ?? $order->fecha_fabricacion,
                'fecha_vencimiento' => $validated['fecha_vencimiento'] ?? $order->fecha_vencimiento,
                'fecha_envio_maquila' => $validated['fecha_envio_maquila'] ?? $order->fecha_envio_maquila,
                'fecha_llegada_br' => $validated['fecha_llegada_br'] ?? $order->fecha_llegada_br,
                'total_producto_terminado_fabricado' => isset($validated['total_producto_terminado_fabricado']) ? (float)$validated['total_producto_terminado_fabricado'] : $order->total_producto_terminado_fabricado,
                'rendimiento_real' => isset($validated['rendimiento_real']) ? (float)$validated['rendimiento_real'] : $order->rendimiento_real,
                'posicion_archivo_fisico' => $validated['posicion_archivo_fisico'] ?? $order->posicion_archivo_fisico,
                'estado' => $validated['estado'] ?? $order->estado,
                'observaciones' => $validated['observaciones'] ?? $order->observaciones,
            ]);

            // Sincronizar ubicación física en Archivo 3D (batch_record_archive_locations)
            if (!empty($order->posicion_archivo_fisico) && Schema::hasTable('batch_record_archive_locations')) {
                if (preg_match('/(?:ARCHIVADOR|A)\s*#?\s*(\d+)/i', $order->posicion_archivo_fisico, $mArch)) {
                    $numArch = (int) $mArch[1];
                    if ($numArch >= 1 && $numArch <= 210) {
                        $slot = 1;
                        if (preg_match('/(?:SLOT|S)\s*#?\s*([1-4])/i', $order->posicion_archivo_fisico, $mSlot)) {
                            $slot = (int) $mSlot[1];
                        }
                        $nivel = (int) ceil($numArch / 42);
                        $cara = ($numArch % 2 !== 0) ? 'VISIBLE' : 'POSTERIOR';

                        DB::table('batch_record_archive_locations')
                            ->where('maquila_production_order_id', $order->id)
                            ->delete();

                        DB::table('batch_record_archive_locations')->updateOrInsert(
                            [
                                'rack' => 'RACK 1',
                                'nivel' => $nivel,
                                'archivador_numero' => $numArch,
                                'slot' => $slot,
                            ],
                            [
                                'cara' => $cara,
                                'lote' => strtoupper(trim($order->lote)),
                                'op_number' => $order->op,
                                'producto_nombre' => $order->producto_nombre,
                                'tipo_origen' => 'MAQUILA',
                                'maquila_production_order_id' => $order->id,
                                'fecha_archivo' => $order->fecha_llegada_br ?? now()->toDateString(),
                                'updated_at' => now(),
                            ]
                        );
                    }
                }
            }
            Cache::forget('aurotrace_archive_sync_v1');

            // 5. Actualizar Ítems / Presentaciones asociadas preservando el historial de entregas (MaquilaDelivery)
            if ($request->has('items') && is_array($request->input('items'))) {
                $existingItems = MaquilaItem::where('maquila_production_order_id', $order->id)->get()->values();
                $keptIds = [];

                foreach (array_values($request->input('items')) as $idx => $it) {
                    $code = trim($it['codigo_item'] ?? '');
                    $pres = trim($it['presentacion'] ?? '');
                    if (!empty($code) || !empty($pres)) {
                        $itemAttrs = [
                            'codigo_item' => strtoupper($code ?: 'GEN-ITEM'),
                            'presentacion' => strtoupper($pres ?: $order->producto_nombre),
                            'cantidad_programada' => isset($it['cantidad_programada']) && is_numeric($it['cantidad_programada']) ? (float)$it['cantidad_programada'] : 1.0,
                            'unidad_medida' => !empty($it['unidad_medida']) ? strtoupper(trim($it['unidad_medida'])) : 'UND',
                            'sdm' => !empty($it['sdm']) ? strtoupper(trim($it['sdm'])) : null,
                            'descripcion_producto' => $order->producto_nombre,
                            'lote_fisico' => $order->lote,
                        ];

                        $targetItem = null;
                        if (!empty($it['id'])) {
                            $targetItem = $existingItems->firstWhere('id', $it['id']);
                        }
                        if (!$targetItem && !empty($code)) {
                            $targetItem = $existingItems->whereNotIn('id', $keptIds)->firstWhere('codigo_item', strtoupper($code));
                        }
                        if (!$targetItem && isset($existingItems[$idx]) && !in_array($existingItems[$idx]->id, $keptIds)) {
                            $targetItem = $existingItems[$idx];
                        }

                        if ($targetItem) {
                            $targetItem->update($itemAttrs);
                            $keptIds[] = $targetItem->id;
                        } else {
                            $created = MaquilaItem::create(array_merge(['maquila_production_order_id' => $order->id], $itemAttrs));
                            $keptIds[] = $created->id;
                        }
                    }
                }

                // Eliminar solo los ítems removidos que no tengan entregas registradas
                MaquilaItem::where('maquila_production_order_id', $order->id)
                    ->whereNotIn('id', $keptIds)
                    ->whereDoesntHave('deliveries')
                    ->delete();
            }

            // Actualizar Ubicación en Archivo Físico si aplica
            $posicionInput = $order->posicion_archivo_fisico;
            $numArch = $validated['archivador_numero'] ?? null;
            $slot = 1;

            if ($posicionInput) {
                if (preg_match('/(?:ARCHIVADOR|A)\s*#?\s*(\d+)/i', $posicionInput, $matches)) {
                    $numArch = (int)$matches[1];
                }
                if (preg_match('/(?:SLOT|S)\s*#?\s*([1-4])/i', $posicionInput, $matchesSlot)) {
                    $slot = (int)$matchesSlot[1];
                }
            }

            if (!empty($numArch) && $numArch >= 1 && $numArch <= 210 && Schema::hasTable('batch_record_archive_locations')) {
                $nivel = (int)ceil($numArch / 42);
                $cara = ($numArch % 2 !== 0) ? 'VISIBLE' : 'POSTERIOR';
                $posicionStr = "R 1 N {$nivel} A {$numArch} S {$slot}";

                DB::table('batch_record_archive_locations')
                    ->where('maquila_production_order_id', $order->id)
                    ->orWhere('lote', $order->lote)
                    ->delete();

                DB::table('batch_record_archive_locations')->updateOrInsert(
                    [
                        'rack' => 'RACK 1',
                        'nivel' => $nivel,
                        'archivador_numero' => $numArch,
                        'slot' => $slot,
                    ],
                    [
                        'lote' => $order->lote,
                        'cara' => $cara,
                        'op_number' => $order->op,
                        'producto_nombre' => $order->producto_nombre,
                        'tipo_origen' => 'MAQUILA',
                        'maquila_production_order_id' => $order->id,
                        'fecha_archivo' => now(),
                        'updated_at' => now(),
                    ]
                );

                $order->update([
                    'posicion_archivo_fisico' => $posicionStr
                ]);
            }

            // Audit Trail (CFR 21 Part 11)
            AuditLog::create([
                'user_id' => Auth::id() ?? 1,
                'action' => 'EDICION_COMPLETA_EXPEDIENTE_MAQUILA',
                'model_type' => 'App\Models\MaquilaProductionOrder',
                'model_id' => $order->id,
                'reason' => "Edición completa de expediente de maquila OP {$order->op} / Lote {$order->lote} por " . (Auth::user()->name ?? 'Administrador'),
                'old_values' => json_encode($oldValues),
                'new_values' => json_encode($order->fresh()->toArray()),
                'ip_address' => $request->ip()
            ]);

            DB::commit();

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => "Expediente OP {$order->op} (Lote {$order->lote}) actualizado exitosamente.",
                    'order' => $order
                ]);
            }

            return redirect()->route('maquila.index')->with('success', "Expediente OP {$order->op} (Lote {$order->lote}) actualizado exitosamente con Audit Trail registrado.");

        } catch (\Throwable $e) {
            DB::rollBack();
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Error al actualizar expediente: ' . $e->getMessage()
                ], 500);
            }
            return redirect()->back()->withInput()->with('error', 'Error al actualizar expediente: ' . $e->getMessage());
        }
    }

    /**
     * Endpoint directo para actualizar la ubicación 3D del expediente
     */
    public function updateLocation(Request $request, $id)
    {
        $this->checkQaNotAllowed();
        $this->ensureSchema();
        $validated = $request->validate([
            'posicion_archivo_fisico' => 'required|string|max:255',
        ]);

        $order = MaquilaProductionOrder::findOrFail($id);
        $posicionInput = strtoupper(trim($validated['posicion_archivo_fisico']));
        $numArch = null;
        $slot = 1;

        if (preg_match('/(?:ARCHIVADOR|A)\s*#?\s*(\d+)/i', $posicionInput, $matches)) {
            $numArch = (int)$matches[1];
        }
        if (preg_match('/(?:SLOT|S)\s*#?\s*([1-4])/i', $posicionInput, $matchesSlot)) {
            $slot = (int)$matchesSlot[1];
        }

        if (!$numArch || $numArch < 1 || $numArch > 210) {
            return response()->json(['success' => false, 'message' => 'Número de archivador no válido (debe ser 1 a 210).'], 422);
        }

        $nivel = (int)ceil($numArch / 42);
        $cara = ($numArch % 2 !== 0) ? 'VISIBLE' : 'POSTERIOR';
        $posicionStr = "R 1 N {$nivel} A {$numArch} S {$slot}";

        // Verificar conflicto de slot con otra orden diferente
        $occupiedByOther = DB::table('batch_record_archive_locations')
            ->where('rack', 'RACK 1')
            ->where('archivador_numero', $numArch)
            ->where('slot', $slot)
            ->where('lote', '!=', $order->lote)
            ->where(function($q) use ($order) {
                $q->whereNull('maquila_production_order_id')
                  ->orWhere('maquila_production_order_id', '!=', $order->id);
            })
            ->first();

        if ($occupiedByOther) {
            return response()->json([
                'success' => false,
                'message' => "El Slot {$slot} del Archivador #{$numArch} ya está ocupado por el Lote {$occupiedByOther->lote} (OP: {$occupiedByOther->op_number}). Seleccione un slot libre."
            ], 422);
        }

        DB::beginTransaction();
        try {
            DB::table('batch_record_archive_locations')
                ->where('maquila_production_order_id', $order->id)
                ->orWhere('lote', $order->lote)
                ->delete();

            DB::table('batch_record_archive_locations')->insert([
                'lote' => $order->lote,
                'rack' => 'RACK 1',
                'nivel' => $nivel,
                'archivador_numero' => $numArch,
                'slot' => $slot,
                'cara' => $cara,
                'op_number' => $order->op ?? 'OP-EXT',
                'producto_nombre' => $order->producto_nombre ?? 'PRODUCTO MAQUILA',
                'tipo_origen' => 'MAQUILA',
                'maquila_production_order_id' => $order->id,
                'fecha_archivo' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $order->update([
                'posicion_archivo_fisico' => $posicionStr
            ]);

            AuditLog::create([
                'user_id' => Auth::id() ?? 1,
                'action' => 'CAMBIO_UBICACION_EXPEDIENTE_3D',
                'model_type' => 'App\Models\MaquilaProductionOrder',
                'model_id' => $order->id,
                'reason' => "Reubicación espacial 3D del expediente OP {$order->op} / Lote {$order->lote} a {$posicionStr}",
                'new_values' => json_encode(['posicion_archivo_fisico' => $posicionStr]),
                'ip_address' => $request->ip()
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Ubicación 3D actualizada exitosamente a {$posicionStr}.",
                'posicion_archivo_fisico' => $posicionStr
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Error al actualizar ubicación: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Eliminar una orden de producción de maquila (Solo Admin)
     */
    public function destroy($id)
    {
        $user = auth()->user();
        if (!$user || !$user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Acceso denegado: Solo el perfil Administrador tiene permisos para eliminar órdenes de producción.'
            ], 403);
        }

        try {
            DB::beginTransaction();

            $order = MaquilaProductionOrder::findOrFail($id);
            $opNumber = $order->op;
            $lote = $order->lote;

            // Liberar/eliminar ubicación asociada en el archivo físico
            if (Schema::hasTable('batch_record_archive_locations')) {
                DB::table('batch_record_archive_locations')
                    ->where('maquila_production_order_id', $order->id)
                    ->orWhere('lote', $lote)
                    ->delete();
            }

            // Eliminar entregas o ítems vinculados si aplican
            if (Schema::hasTable('maquila_order_items')) {
                DB::table('maquila_order_items')->where('maquila_production_order_id', $order->id)->delete();
            }

            // Registrar log de auditoría
            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'ELIMINAR_ORDEN_MAQUILA',
                'model_type' => 'App\Models\MaquilaProductionOrder',
                'model_id' => $id,
                'reason' => "Eliminación de la orden de maquila OP #{$opNumber} / Lote {$lote}",
                'old_values' => json_encode($order->toArray()),
                'ip_address' => request()->ip()
            ]);

            // Eliminar físicamente entregas e ítems vinculados
            $itemIds = MaquilaItem::withTrashed()->where('maquila_production_order_id', $order->id)->pluck('id');
            if ($itemIds->isNotEmpty()) {
                MaquilaDelivery::whereIn('maquila_item_id', $itemIds)->delete();
            }
            MaquilaItem::withTrashed()->where('maquila_production_order_id', $order->id)->forceDelete();
            $order->forceDelete();

            Cache::forget('maquila_dashboard_kpis_v1');
            Cache::forget('aurotrace_archive_sync_v1');

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "La Orden de Producción OP #{$opNumber} (Lote: {$lote}) fue eliminada correctamente."
            ]);

        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar la orden de producción: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Registra una entrega individual asociada a un MaquilaItem específico (Ruta legacy `maquila.delivery`).
     */
    public function registerDelivery(Request $request, $itemId)
    {
        $this->checkQaNotAllowed();
        $item = MaquilaItem::with('order')->findOrFail($itemId);

        $validated = $request->validate([
            'fecha_recepcion'         => 'nullable|date',
            'numero_remision_factura' => 'required|string|max:100',
            'esm'                     => 'nullable|string|max:100',
            'tipo_entrega'            => 'nullable|in:PARCIAL,TOTAL',
            'cantidad_recibida'       => 'required|numeric|min:0.001',
            'observaciones'           => 'nullable|string',
        ]);

        $delivery = MaquilaDelivery::create([
            'maquila_item_id'         => $item->id,
            'fecha_recepcion'         => $validated['fecha_recepcion'] ?? now()->toDateString(),
            'numero_remision_factura' => strtoupper(trim($validated['numero_remision_factura'])),
            'numero_factura'          => strtoupper(trim($validated['numero_remision_factura'])),
            'esm'                     => !empty($validated['esm']) ? strtoupper(trim($validated['esm'])) : ($item->esm ?? 'N/A'),
            'tipo_entrega'            => $validated['tipo_entrega'] ?? 'PARCIAL',
            'cantidad_recibida'       => (float) $validated['cantidad_recibida'],
            'usuario_registro_id'     => Auth::id(),
            'hash_integridad'         => hash('sha256', json_encode($validated) . now()->timestamp),
            'observaciones'           => $validated['observaciones'] ?? null,
        ]);

        return redirect()->back()->with('success', "Entrega registrada exitosamente ({$delivery->cantidad_recibida} {$item->unidad_medida}).");
    }

    /**
     * Cierra técnicamente una Orden de Maquila (Ruta legacy `maquila.close`).
     */
    public function closeOrder(Request $request, $id)
    {
        $order = MaquilaProductionOrder::findOrFail($id);

        $order->update([
            'estado' => 'BR CERRADO',
        ]);

        Cache::forget('maquila_dashboard_kpis_v1');

        AuditLog::create([
            'user_id'    => Auth::id() ?? 1,
            'action'     => 'CIERRE_TECNICO_MAQUILA',
            'model_type' => 'App\Models\MaquilaProductionOrder',
            'model_id'   => $order->id,
            'reason'     => "Cierre técnico de Orden de Maquila OP {$order->op} / Lote {$order->lote}.",
            'new_values' => json_encode(['estado' => 'BR CERRADO']),
            'ip_address' => $request->ip(),
        ]);

        return redirect()->back()->with('success', "Orden de Maquila {$order->op} cerrada exitosamente.");
    }

    /**
     * Destrucción física (individual o masiva) de Batch Records:
     * - Libera las ubicaciones físicas en `batch_record_archive_locations` y limpia `posicion_archivo_fisico`.
     * - Mantiene intacto el registro del lote en `maquila_production_orders` con estado `BR DESTRUIDO`.
     * - Genera un Acta de Destrucción formal en `batch_record_destructions`.
     * - Registra la trazabilidad inmutable en `audit_logs` (21 CFR Part 11).
     */
    public function destruirBatchRecords(Request $request)
    {
        $this->checkQaNotAllowed();
        $this->ensureSchema();

        $validated = $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'integer|exists:maquila_production_orders,id',
            'acta_numero' => 'nullable|string|max:100',
            'fecha_destruccion' => 'required|date',
            'metodo_destruccion' => 'nullable|string|max:150',
            'motivo' => 'required|string|max:500',
            'observaciones' => 'nullable|string|max:1000',
        ]);

        $orderIds = array_values(array_unique(array_map('intval', $validated['order_ids'])));
        $orders = MaquilaProductionOrder::with('maquilador')
            ->whereIn('id', $orderIds)
            ->where('estado', '!=', 'BR DESTRUIDO')
            ->get();

        if ($orders->isEmpty()) {
            return redirect()->back()->with('error', 'No hay Batch Records válidos pendientes de destrucción entre los seleccionados.');
        }

        $user = Auth::user();
        $userId = $user?->id ?? DB::table('users')->value('id') ?? 1;
        $userName = $user?->name ?? 'Sistema AUROTRACE';

        DB::beginTransaction();
        try {
            $actaNumero = !empty($validated['acta_numero'])
                ? strtoupper(trim($validated['acta_numero']))
                : ('ACTA-DEST-' . date('Y') . '-' . str_pad((string) (BatchRecordDestruction::count() + 1), 4, '0', STR_PAD_LEFT));

            // Garantizar unicidad si el consecutivo ya existe
            if (BatchRecordDestruction::where('acta_numero', $actaNumero)->exists()) {
                $actaNumero .= '-' . strtoupper(substr(uniqid(), -4));
            }

            $lotesDetalle = [];

            foreach ($orders as $order) {
                $archiveLocs = BatchRecordArchiveLocation::where('maquila_production_order_id', $order->id)->get();
                $ubicacionAnterior = $order->posicion_archivo_fisico;
                if (empty($ubicacionAnterior) && $archiveLocs->isNotEmpty()) {
                    $ubicacionAnterior = $archiveLocs->map->ubicacion_completa->implode(', ');
                }

                $lotesDetalle[] = [
                    'order_id' => $order->id,
                    'op' => $order->op,
                    'numero_odm' => $order->numero_odm,
                    'lote' => $order->lote,
                    'producto_nombre' => $order->producto_nombre,
                    'forma_farmaceutica' => $order->forma_farmaceutica,
                    'maquilador' => $order->maquilador->nombre ?? 'Sin Maquilador',
                    'fecha_vencimiento' => $order->fecha_vencimiento,
                    'fecha_destruccion_br' => $order->fecha_destruccion_br,
                    'ubicacion_anterior' => $ubicacionAnterior ?: 'Sin ubicación física asignada',
                ];
            }

            $acta = BatchRecordDestruction::create([
                'acta_numero' => $actaNumero,
                'fecha_destruccion' => $validated['fecha_destruccion'],
                'metodo_destruccion' => strtoupper(trim($validated['metodo_destruccion'] ?? 'INCINERACIÓN / TRITURACIÓN CERTIFICADA')),
                'motivo' => trim($validated['motivo']),
                'observaciones' => $validated['observaciones'] ?? null,
                'cantidad_lotes' => count($lotesDetalle),
                'lotes_detalle' => $lotesDetalle,
                'usuario_id' => $userId,
                'usuario_nombre' => $userName,
                'ip_address' => $request->ip(),
            ]);

            foreach ($orders as $index => $order) {
                $estadoAnterior = $order->estado;
                $ubicacionAnterior = $lotesDetalle[$index]['ubicacion_anterior'];

                // 1. Liberar espacio físico en el Archivo 3D
                BatchRecordArchiveLocation::where('maquila_production_order_id', $order->id)->delete();

                // 2. Actualizar estado del lote manteniendo el registro histórico en BD
                $order->update([
                    'posicion_archivo_fisico' => null,
                    'estado' => 'BR DESTRUIDO',
                    'acta_destruccion_id' => $acta->id,
                    'acta_destruccion_numero' => $acta->acta_numero,
                    'fecha_destruccion_ejecutada' => $validated['fecha_destruccion'],
                ]);

                // 3. Registrar en Audit Trail inmutable (21 CFR Part 11)
                try {
                    AuditLog::create([
                        'user_id' => $userId,
                        'action' => 'DESTRUCCION_BATCH_RECORD',
                        'model_type' => MaquilaProductionOrder::class,
                        'model_id' => $order->id,
                        'reason' => substr("Destrucción física de BR Lote {$order->lote} (OP: {$order->op}) bajo {$acta->acta_numero}. Ubicación liberada: {$ubicacionAnterior}. Motivo: {$validated['motivo']}", 0, 250),
                        'old_values' => json_encode([
                            'estado' => $estadoAnterior,
                            'posicion_archivo_fisico' => $ubicacionAnterior,
                        ]),
                        'new_values' => json_encode([
                            'estado' => 'BR DESTRUIDO',
                            'posicion_archivo_fisico' => null,
                            'acta_destruccion_numero' => $acta->acta_numero,
                            'fecha_destruccion_ejecutada' => $validated['fecha_destruccion'],
                        ]),
                        'ip_address' => $request->ip(),
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('AuditLog warning al destruir BR: ' . $e->getMessage());
                }
            }

            Cache::forget('maquila_dashboard_kpis_v1');
            Cache::forget('aurotrace_archive_sync_v1');
            Cache::forget('aurotrace_dashboard_stats_v1');

            DB::commit();

            return redirect()->route('maquila.acta_destruccion.show', $acta->id)
                ->with('success', "Destrucción ejecutada: {$acta->cantidad_lotes} Batch Record(s) retirados del archivo físico y registrados bajo el Acta {$acta->acta_numero}.");
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error ejecutando destrucción de Batch Records: ' . $e->getMessage());
            return redirect()->back()->with('error', 'No se pudo completar la destrucción: ' . $e->getMessage());
        }
    }

    /**
     * Listado histórico de Actas de Destrucción de Batch Records.
     */
    public function actasDestruccionIndex(Request $request)
    {
        $this->ensureSchema();
        $actas = BatchRecordDestruction::latest('fecha_destruccion')->latest('id')->paginate(25);
        return view('maquila.actas-destruccion-index', compact('actas'));
    }

    /**
     * Vista formal e imprimible del Acta de Destrucción de Batch Records.
     */
    public function verActaDestruccion($id)
    {
        $this->ensureSchema();
        $acta = BatchRecordDestruction::with('user')->findOrFail($id);
        return view('maquila.acta-destruccion', compact('acta'));
    }

    /**
     * Extrae año (YYYY) y mes (MM) normalizados desde cualquier formato de fecha o Carbon.
     */
    protected function extractYearMonthFromOrder($order, string $anioBase = 'fabricacion'): array
    {
        $candidates = match ($anioBase) {
            'creacion'    => [$order->fecha_creacion, $order->created_at],
            'vencimiento' => [$order->fecha_vencimiento],
            'destruccion' => [$order->fecha_destruccion_br],
            default       => [$order->fecha_fabricacion, $order->fecha_creacion, $order->created_at],
        };

        foreach ($candidates as $val) {
            if (empty($val)) {
                continue;
            }
            if ($val instanceof \DateTimeInterface) {
                return [$val->format('Y'), $val->format('m')];
            }
            $str = trim((string) $val);
            if (preg_match('/^(\d{4})-(\d{2})(?:-\d{2})?/', $str, $m)) {
                return [$m[1], $m[2]];
            }
            if (preg_match('/^(\d{2})\/(\d{4})$/', $str, $m)) {
                return [$m[2], $m[1]];
            }
            if (preg_match('/^\d{4}$/', $str)) {
                return [$str, null];
            }
            try {
                $parsed = Carbon::parse($str);
                return [$parsed->format('Y'), $parsed->format('m')];
            } catch (\Throwable $e) {
                continue;
            }
        }

        return ['SIN FECHA', null];
    }

    /**
     * Construye el dataset multidimensional y todas las agregaciones del Informe de Batch Records.
     * Compartido entre la vista HTML/PDF y la exportación a Excel/CSV.
     */
    protected function buildInformeBrData(Request $request): array
    {
        $this->ensureSchema();

        $vista = $request->query('vista', 'general');
        $validVistas = ['general', 'maquilador', 'anio', 'producto', 'forma', 'destruccion'];
        if (!in_array($vista, $validVistas, true)) {
            $vista = 'general';
        }

        $anioBase = $request->query('anio_base', 'fabricacion');
        if (!in_array($anioBase, ['fabricacion', 'creacion', 'vencimiento', 'destruccion'], true)) {
            $anioBase = 'fabricacion';
        }

        $anioFiltro = trim((string) $request->query('anio', ''));
        $mesFiltro = trim((string) $request->query('mes', ''));
        $maquiladorId = $request->query('maquilador_id');
        $productoFiltro = trim((string) $request->query('producto', ''));
        $formaFiltro = trim((string) $request->query('forma_farmaceutica', ''));
        $estadoFiltro = trim((string) $request->query('estado', 'todos'));
        $ubicacionFiltro = trim((string) $request->query('ubicacion', 'todos'));
        $buscar = trim((string) $request->query('buscar', ''));

        $cutoffDestruccion = Carbon::now()->format('Y-m') . '-31';

        $allOrders = MaquilaProductionOrder::with(['maquilador', 'items.deliveries', 'product', 'dtUser', 'qaUser'])
            ->enControlOp()
            ->whereNull('deleted_at')
            ->latest('id')
            ->get();

        $mesesNombres = [
            '01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril',
            '05' => 'Mayo', '06' => 'Junio', '07' => 'Julio', '08' => 'Agosto',
            '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre',
        ];

        // Normalizar métricas en memoria (0 consultas SQL adicionales)
        $enrichedAll = $allOrders->map(function ($o) use ($anioBase, $cutoffDestruccion) {
            [$anioRef, $mesRef] = $this->extractYearMonthFromOrder($o, $anioBase);

            $productoNorm = mb_strtoupper(trim($o->producto_nombre ?: 'SIN PRODUCTO'), 'UTF-8');
            $formaRaw = $o->forma_farmaceutica ?: ($o->product->pharmaceutical_form ?? 'SIN ESPECIFICAR');
            $formaNorm = mb_strtoupper(trim($formaRaw ?: 'SIN ESPECIFICAR'), 'UTF-8');
            $maquiladorNombre = trim($o->maquilador->nombre ?? 'Sin Maquilador');
            $maquiladorNit = $o->maquilador->nit ?? null;

            $unidProgramadas = (float) $o->items->sum('cantidad_programada');
            $unidRecibidas = (float) $o->items->sum(function ($item) {
                return $item->deliveries->sum('cantidad_recibida');
            });

            $baseBatch = $unidProgramadas > 0 ? $unidProgramadas : (float) ($o->tamano_lote ?? 0);
            $rendimientoEfectivo = null;
            if (!is_null($o->rendimiento_real) && (float) $o->rendimiento_real > 0) {
                $rendimientoEfectivo = round((float) $o->rendimiento_real, 2);
            } elseif ($baseBatch > 0) {
                $fabricado = (!is_null($o->total_producto_terminado_fabricado) && (float) $o->total_producto_terminado_fabricado > 0)
                    ? (float) $o->total_producto_terminado_fabricado
                    : $unidRecibidas;
                if ($fabricado > 0) {
                    $rendimientoEfectivo = round(($fabricado / $baseBatch) * 100, 2);
                }
            }

            $enRangoBpm = !is_null($rendimientoEfectivo)
                ? ($rendimientoEfectivo >= 90.0 && $rendimientoEfectivo <= 110.0)
                : null;

            $leadTimeEfectivo = null;
            if ($o->fecha_envio_maquila) {
                $lastDelivery = $o->items->flatMap->deliveries->max('fecha_recepcion');
                $endDate = $lastDelivery ?: $o->fecha_llegada_br;
                if ($endDate) {
                    try {
                        $days = (int) Carbon::parse($o->fecha_envio_maquila)->diffInDays(Carbon::parse($endDate), false);
                        $leadTimeEfectivo = max(0, $days);
                    } catch (\Throwable $e) {
                        $leadTimeEfectivo = null;
                    }
                }
            }

            $aptoDestruccion = $o->estado !== 'BR DESTRUIDO'
                && !empty($o->fecha_destruccion_br)
                && $o->fecha_destruccion_br <= $cutoffDestruccion;

            $anioDestruccion = 'SIN FECHA';
            if (!empty($o->fecha_destruccion_br) && preg_match('/^(\d{4})/', (string) $o->fecha_destruccion_br, $dm)) {
                $anioDestruccion = $dm[1];
            }

            $esCerrado = in_array($o->estado, ['BR CERRADO', 'liquidada', 'cerrada_tecnicamente'], true);
            $esAbierto = ($o->estado === 'BR ABIERTO');
            $esRevision = in_array($o->estado, ['BR REVISION DT', 'BR REVISION CALIDAD'], true);
            $esProduccion = in_array($o->estado, [
                'OP CREADA', 'borrador', 'OP EN PRODUCCION', 'enviada_a_maquila',
                'en_proceso', 'entrega_parcial', 'OP TERMINADA - BR PENDIENTE', 'completada_pendiente_liquidacion'
            ], true);
            $esDestruido = ($o->estado === 'BR DESTRUIDO');

            // Adjuntar metadatos calculados sin contaminar atributos persistentes
            $o->report_anio = $anioRef;
            $o->report_mes = $mesRef;
            $o->report_producto = $productoNorm;
            $o->report_forma = $formaNorm;
            $o->report_maquilador = $maquiladorNombre;
            $o->report_maquilador_nit = $maquiladorNit;
            $o->report_unid_programadas = $unidProgramadas;
            $o->report_unid_recibidas = $unidRecibidas;
            $o->report_rendimiento = $rendimientoEfectivo;
            $o->report_en_rango_bpm = $enRangoBpm;
            $o->report_lead_time = $leadTimeEfectivo;
            $o->report_apto_destruccion = $aptoDestruccion;
            $o->report_anio_destruccion = $anioDestruccion;
            $o->report_es_cerrado = $esCerrado;
            $o->report_es_abierto = $esAbierto;
            $o->report_es_revision = $esRevision;
            $o->report_es_produccion = $esProduccion;
            $o->report_es_destruido = $esDestruido;

            return $o;
        });

        // Catálogos dinámicos de filtros a partir del universo completo
        $aniosDisponibles = $enrichedAll->pluck('report_anio')
            ->unique()
            ->sort(function ($a, $b) {
                if ($a === 'SIN FECHA') return 1;
                if ($b === 'SIN FECHA') return -1;
                return strcmp($b, $a);
            })
            ->values();

        $productosDisponibles = $enrichedAll->pluck('report_producto')
            ->filter(fn($p) => $p !== '' && $p !== 'SIN PRODUCTO')
            ->unique()
            ->sort()
            ->values();

        $formasDisponibles = $enrichedAll->pluck('report_forma')
            ->filter(fn($f) => $f !== '')
            ->unique()
            ->sort()
            ->values();

        $maquiladores = Maquilador::orderBy('nombre')->get();

        // Aplicar filtros multidimensionales
        $orders = $enrichedAll->filter(function ($o) use (
            $anioFiltro, $mesFiltro, $maquiladorId, $productoFiltro, $formaFiltro, $estadoFiltro, $ubicacionFiltro, $buscar
        ) {
            if ($anioFiltro !== '' && $anioFiltro !== 'todos' && (string) $o->report_anio !== (string) $anioFiltro) {
                return false;
            }
            if ($mesFiltro !== '' && $mesFiltro !== 'todos' && (string) $o->report_mes !== str_pad($mesFiltro, 2, '0', STR_PAD_LEFT)) {
                return false;
            }
            if ($maquiladorId !== null && $maquiladorId !== '' && (string) $o->maquilador_id !== (string) $maquiladorId) {
                return false;
            }
            if ($productoFiltro !== '' && $productoFiltro !== 'todos' && mb_strtoupper($productoFiltro, 'UTF-8') !== $o->report_producto) {
                return false;
            }
            if ($formaFiltro !== '' && $formaFiltro !== 'todas' && mb_strtoupper($formaFiltro, 'UTF-8') !== $o->report_forma) {
                return false;
            }
            if ($ubicacionFiltro === 'con_ubicacion' && (empty($o->posicion_archivo_fisico) || $o->report_es_destruido)) {
                return false;
            }
            if ($ubicacionFiltro === 'sin_ubicacion' && (!empty($o->posicion_archivo_fisico) || $o->report_es_destruido)) {
                return false;
            }
            if ($estadoFiltro !== '' && $estadoFiltro !== 'todos') {
                $matchEstado = match ($estadoFiltro) {
                    'para_destruccion' => $o->report_apto_destruccion,
                    'cerrado'          => $o->report_es_cerrado,
                    'abierto'          => $o->report_es_abierto,
                    'revision'         => $o->report_es_revision,
                    'revision_dt'      => $o->estado === 'BR REVISION DT',
                    'revision_qa'      => $o->estado === 'BR REVISION CALIDAD',
                    'produccion'       => $o->report_es_produccion,
                    'br_pendiente'     => in_array($o->estado, ['OP TERMINADA - BR PENDIENTE', 'completada_pendiente_liquidacion'], true),
                    'creada'           => in_array($o->estado, ['OP CREADA', 'borrador'], true),
                    'destruido'        => $o->report_es_destruido,
                    default            => $o->estado === $estadoFiltro,
                };
                if (!$matchEstado) {
                    return false;
                }
            }
            if ($buscar !== '') {
                $needle = mb_strtolower($buscar, 'UTF-8');
                $itemsText = $o->items->map(fn($it) => ($it->codigo_item ?? '') . ' ' . ($it->presentacion ?? ''))->implode(' ');
                $haystack = mb_strtolower(implode(' ', [
                    $o->lote ?? '',
                    $o->op ?? '',
                    $o->numero_odm ?? '',
                    $o->report_producto,
                    $o->report_forma,
                    $o->report_maquilador,
                    $o->posicion_archivo_fisico ?? '',
                    $o->acta_destruccion_numero ?? '',
                    $itemsText,
                ]), 'UTF-8');
                if (!str_contains($haystack, $needle)) {
                    return false;
                }
            }

            return true;
        })->values();

        // KPIs globales sobre el universo filtrado
        $totalBr = $orders->count();
        $cerrados = $orders->where('report_es_cerrado', true)->count();
        $abiertos = $orders->where('report_es_abierto', true)->count();
        $enRevision = $orders->where('report_es_revision', true)->count();
        $enProduccion = $orders->where('report_es_produccion', true)->count();
        $destruidos = $orders->where('report_es_destruido', true)->count();

        $paraDestruccionList = $orders->where('report_apto_destruccion', true)->values();
        $paraDestruccionCount = $paraDestruccionList->count();

        $enArchivoFisico = $orders->filter(fn($o) => !empty($o->posicion_archivo_fisico) && !$o->report_es_destruido)->count();
        $sinArchivoFisico = $orders->filter(fn($o) => empty($o->posicion_archivo_fisico) && !$o->report_es_destruido)->count();

        $rendimientos = $orders->pluck('report_rendimiento')->filter(fn($r) => !is_null($r));
        $rendimientoPromedio = $rendimientos->isNotEmpty() ? round($rendimientos->avg(), 2) : 0.0;
        $lotesConYieldBpm = $orders->filter(fn($o) => $o->report_en_rango_bpm === true)->count();
        $cumplimientoYieldPct = $rendimientos->isNotEmpty()
            ? round(($lotesConYieldBpm / $rendimientos->count()) * 100, 1)
            : 0.0;

        $leadTimes = $orders->pluck('report_lead_time')->filter(fn($lt) => !is_null($lt));
        $leadTimePromedio = $leadTimes->isNotEmpty() ? round($leadTimes->avg(), 1) : 0.0;

        $totalTamanoLote = round((float) $orders->sum('tamano_lote'), 2);
        $totalUnidadesProgramadas = round((float) $orders->sum('report_unid_programadas'), 2);
        $totalUnidadesRecibidas = round((float) $orders->sum('report_unid_recibidas'), 2);
        $porcentajeCumplimientoEntregas = $totalUnidadesProgramadas > 0
            ? round(($totalUnidadesRecibidas / $totalUnidadesProgramadas) * 100, 1)
            : 0.0;

        // 1. Resumen por Estado del Ciclo
        $resumenEstados = $orders->groupBy(fn($o) => $o->estado_label)->map(function ($group, $label) use ($totalBr) {
            return [
                'estado' => $label,
                'cantidad' => $group->count(),
                'porcentaje' => $totalBr > 0 ? round(($group->count() / $totalBr) * 100, 1) : 0,
            ];
        })->sortByDesc('cantidad')->values();

        // 2. Resumen por Año (con desglose mensual)
        $resumenAnios = $orders->groupBy('report_anio')->map(function ($group, $anio) use ($totalBr, $mesesNombres) {
            $yields = $group->pluck('report_rendimiento')->filter(fn($r) => !is_null($r));
            $bpmOk = $group->filter(fn($o) => $o->report_en_rango_bpm === true)->count();
            $lts = $group->pluck('report_lead_time')->filter(fn($lt) => !is_null($lt));
            $total = $group->count();

            $mesesDesglose = [];
            foreach ($mesesNombres as $num => $nombre) {
                $mCount = $group->where('report_mes', $num)->count();
                if ($mCount > 0) {
                    $mesesDesglose[] = [
                        'mes_num' => $num,
                        'mes_nombre' => $nombre,
                        'cantidad' => $mCount,
                    ];
                }
            }

            return [
                'anio' => $anio,
                'total' => $total,
                'porcentaje' => $totalBr > 0 ? round(($total / $totalBr) * 100, 1) : 0,
                'cerrados' => $group->where('report_es_cerrado', true)->count(),
                'abiertos' => $group->where('report_es_abierto', true)->count(),
                'en_revision' => $group->where('report_es_revision', true)->count(),
                'en_produccion' => $group->where('report_es_produccion', true)->count(),
                'para_destruccion' => $group->where('report_apto_destruccion', true)->count(),
                'destruidos' => $group->where('report_es_destruido', true)->count(),
                'productos_distintos' => $group->pluck('report_producto')->unique()->count(),
                'maquiladores_distintos' => $group->pluck('report_maquilador')->unique()->count(),
                'tamano_lote_total' => round((float) $group->sum('tamano_lote'), 2),
                'unidades_programadas' => round((float) $group->sum('report_unid_programadas'), 2),
                'unidades_recibidas' => round((float) $group->sum('report_unid_recibidas'), 2),
                'rendimiento_promedio' => $yields->isNotEmpty() ? round($yields->avg(), 2) : null,
                'cumplimiento_bpm_pct' => $yields->isNotEmpty() ? round(($bpmOk / $yields->count()) * 100, 1) : null,
                'lead_time_promedio' => $lts->isNotEmpty() ? round($lts->avg(), 1) : null,
                'meses' => $mesesDesglose,
            ];
        })->sort(function ($a, $b) {
            if ($a['anio'] === 'SIN FECHA') return 1;
            if ($b['anio'] === 'SIN FECHA') return -1;
            return strcmp((string) $b['anio'], (string) $a['anio']);
        })->values();

        // 3. Resumen por Maquilador (Evaluación integral de terceros)
        $resumenMaquiladores = $orders->groupBy('report_maquilador')->map(function ($group, $nombre) use ($totalBr) {
            $first = $group->first();
            $yields = $group->pluck('report_rendimiento')->filter(fn($r) => !is_null($r));
            $bpmOk = $group->filter(fn($o) => $o->report_en_rango_bpm === true)->count();
            $lts = $group->pluck('report_lead_time')->filter(fn($lt) => !is_null($lt));
            $total = $group->count();
            $cerradosM = $group->where('report_es_cerrado', true)->count();
            $abiertosM = $group->where('report_es_abierto', true)->count();
            $enRevM = $group->where('report_es_revision', true)->count();

            $topProductos = $group->groupBy('report_producto')
                ->map(fn($pg, $pn) => ['producto' => $pn, 'cantidad' => $pg->count()])
                ->sortByDesc('cantidad')
                ->take(4)
                ->values()
                ->all();

            return [
                'maquilador_id' => $first->maquilador_id,
                'maquilador' => $nombre,
                'nit' => $first->report_maquilador_nit,
                'total' => $total,
                'porcentaje' => $totalBr > 0 ? round(($total / $totalBr) * 100, 1) : 0,
                'cerrados' => $cerradosM,
                'tasa_cierre_pct' => $total > 0 ? round(($cerradosM / $total) * 100, 1) : 0,
                'abiertos' => $abiertosM,
                'en_revision' => $enRevM,
                'en_produccion' => $group->where('report_es_produccion', true)->count(),
                'para_destruccion' => $group->where('report_apto_destruccion', true)->count(),
                'destruidos' => $group->where('report_es_destruido', true)->count(),
                'productos_distintos' => $group->pluck('report_producto')->unique()->count(),
                'formas_distintas' => $group->pluck('report_forma')->unique()->values()->all(),
                'top_productos' => $topProductos,
                'unidades_programadas' => round((float) $group->sum('report_unid_programadas'), 2),
                'unidades_recibidas' => round((float) $group->sum('report_unid_recibidas'), 2),
                'rendimiento_promedio' => $yields->isNotEmpty() ? round($yields->avg(), 2) : null,
                'cumplimiento_bpm_pct' => $yields->isNotEmpty() ? round(($bpmOk / $yields->count()) * 100, 1) : null,
                'lead_time_promedio' => $lts->isNotEmpty() ? round($lts->avg(), 1) : null,
            ];
        })->sortByDesc('total')->values();

        // 4. Resumen por Forma Farmacéutica
        $resumenFormas = $orders->groupBy('report_forma')->map(function ($group, $forma) use ($totalBr) {
            $yields = $group->pluck('report_rendimiento')->filter(fn($r) => !is_null($r));
            $bpmOk = $group->filter(fn($o) => $o->report_en_rango_bpm === true)->count();
            $total = $group->count();

            return [
                'forma' => $forma,
                'total' => $total,
                'porcentaje' => $totalBr > 0 ? round(($total / $totalBr) * 100, 1) : 0,
                'cerrados' => $group->where('report_es_cerrado', true)->count(),
                'abiertos' => $group->where('report_es_abierto', true)->count(),
                'en_revision' => $group->where('report_es_revision', true)->count(),
                'en_produccion' => $group->where('report_es_produccion', true)->count(),
                'para_destruccion' => $group->where('report_apto_destruccion', true)->count(),
                'destruidos' => $group->where('report_es_destruido', true)->count(),
                'productos_distintos' => $group->pluck('report_producto')->unique()->count(),
                'maquiladores_distintos' => $group->pluck('report_maquilador')->unique()->count(),
                'tamano_lote_total' => round((float) $group->sum('tamano_lote'), 2),
                'unidades_programadas' => round((float) $group->sum('report_unid_programadas'), 2),
                'unidades_recibidas' => round((float) $group->sum('report_unid_recibidas'), 2),
                'rendimiento_promedio' => $yields->isNotEmpty() ? round($yields->avg(), 2) : null,
                'cumplimiento_bpm_pct' => $yields->isNotEmpty() ? round(($bpmOk / $yields->count()) * 100, 1) : null,
            ];
        })->sortByDesc('total')->values();

        // 5. Resumen por Producto
        $resumenProductos = $orders->groupBy('report_producto')->map(function ($group, $producto) use ($totalBr) {
            $yields = $group->pluck('report_rendimiento')->filter(fn($r) => !is_null($r));
            $total = $group->count();
            $formas = $group->pluck('report_forma')->unique()->filter()->values()->all();
            $maqs = $group->pluck('report_maquilador')->unique()->filter()->values()->all();
            $latestOrder = $group->sortByDesc('report_anio')->first();

            return [
                'producto' => $producto,
                'formas' => $formas,
                'forma_principal' => $formas[0] ?? 'SIN ESPECIFICAR',
                'maquiladores' => $maqs,
                'total' => $total,
                'porcentaje' => $totalBr > 0 ? round(($total / $totalBr) * 100, 1) : 0,
                'cerrados' => $group->where('report_es_cerrado', true)->count(),
                'abiertos' => $group->where('report_es_abierto', true)->count(),
                'en_revision' => $group->where('report_es_revision', true)->count(),
                'para_destruccion' => $group->where('report_apto_destruccion', true)->count(),
                'destruidos' => $group->where('report_es_destruido', true)->count(),
                'tamano_lote_total' => round((float) $group->sum('tamano_lote'), 2),
                'unidades_programadas' => round((float) $group->sum('report_unid_programadas'), 2),
                'unidades_recibidas' => round((float) $group->sum('report_unid_recibidas'), 2),
                'rendimiento_min' => $yields->isNotEmpty() ? round($yields->min(), 2) : null,
                'rendimiento_promedio' => $yields->isNotEmpty() ? round($yields->avg(), 2) : null,
                'rendimiento_max' => $yields->isNotEmpty() ? round($yields->max(), 2) : null,
                'ultimo_lote' => $latestOrder->lote ?? '—',
                'ultima_fecha_fab' => $latestOrder->fecha_fabricacion ?? ($latestOrder->report_anio ?? '—'),
            ];
        })->sortByDesc('total')->values();

        // 6. Proyección / Cronograma de Retención y Destrucción ICA por Año
        $resumenDestruccionAnios = $orders->groupBy('report_anio_destruccion')->map(function ($group, $anioDest) {
            return [
                'anio_destruccion' => $anioDest,
                'total' => $group->count(),
                'destruidos' => $group->where('report_es_destruido', true)->count(),
                'listos_hoy' => $group->where('report_apto_destruccion', true)->count(),
                'en_custodia_vigente' => $group->filter(fn($o) => !$o->report_es_destruido && !$o->report_apto_destruccion)->count(),
            ];
        })->sort(function ($a, $b) {
            if ($a['anio_destruccion'] === 'SIN FECHA') return 1;
            if ($b['anio_destruccion'] === 'SIN FECHA') return -1;
            return strcmp((string) $a['anio_destruccion'], (string) $b['anio_destruccion']);
        })->values();

        $totalActasDestruccion = BatchRecordDestruction::count();
        $maquiladorSeleccionado = $maquiladorId ? $maquiladores->firstWhere('id', (int) $maquiladorId) : null;

        return compact(
            'orders',
            'vista',
            'anioBase',
            'anioFiltro',
            'mesFiltro',
            'maquiladorId',
            'maquiladorSeleccionado',
            'productoFiltro',
            'formaFiltro',
            'estadoFiltro',
            'ubicacionFiltro',
            'buscar',
            'aniosDisponibles',
            'productosDisponibles',
            'formasDisponibles',
            'mesesNombres',
            'maquiladores',
            'totalBr',
            'cerrados',
            'abiertos',
            'enRevision',
            'enProduccion',
            'destruidos',
            'paraDestruccionCount',
            'paraDestruccionList',
            'enArchivoFisico',
            'sinArchivoFisico',
            'rendimientoPromedio',
            'cumplimientoYieldPct',
            'leadTimePromedio',
            'totalTamanoLote',
            'totalUnidadesProgramadas',
            'totalUnidadesRecibidas',
            'porcentajeCumplimientoEntregas',
            'resumenEstados',
            'resumenAnios',
            'resumenMaquiladores',
            'resumenFormas',
            'resumenProductos',
            'resumenDestruccionAnios',
            'totalActasDestruccion',
            'cutoffDestruccion'
        );
    }

    /**
     * Informe Ejecutivo Multidimensional de Batch Records (Año, Producto, Forma Farmacéutica, Maquilador).
     */
    public function informeBatchRecords(Request $request)
    {
        $data = $this->buildInformeBrData($request);
        return view('maquila.informe-br', $data);
    }

    /**
     * Exportar Informe de Batch Records o sus Consolidados (Año / Maquilador / Producto / Forma) a Excel/CSV (UTF-8 BOM).
     */
    public function exportarInformeCsv(Request $request)
    {
        $data = $this->buildInformeBrData($request);
        $tipoExport = $request->query('tipo_export', 'detalle');
        $suffix = date('Ymd_His');

        $filename = match ($tipoExport) {
            'resumen_maquiladores' => "informe_br_por_maquilador_{$suffix}.csv",
            'resumen_anios'        => "informe_br_por_anio_{$suffix}.csv",
            'resumen_productos'    => "informe_br_por_producto_{$suffix}.csv",
            'resumen_formas'       => "informe_br_por_forma_farmaceutica_{$suffix}.csv",
            default                => "informe_br_detalle_{$suffix}.csv",
        };

        return response()->streamDownload(function () use ($data, $tipoExport) {
            $handle = fopen('php://output', 'w');
            // BOM UTF-8 para compatibilidad directa con Microsoft Excel
            fwrite($handle, "\xEF\xBB\xBF");

            if ($tipoExport === 'resumen_maquiladores') {
                fputcsv($handle, [
                    'Maquilador', 'NIT', 'Total Lotes', 'Participacion (%)', 'BR Cerrados', 'Tasa Cierre (%)',
                    'BR Abiertos', 'En Revision DT/QA', 'En Produccion', 'Listos Destruccion ICA', 'BR Destruidos',
                    'Productos Distintos', 'Formas Farmaceuticas', 'Unidades Programadas', 'Unidades Recibidas',
                    'Rendimiento Promedio (%)', 'Cumplimiento BPM 90-110% (%)', 'Lead Time Promedio (Dias)'
                ], ';');

                foreach ($data['resumenMaquiladores'] as $m) {
                    fputcsv($handle, [
                        $m['maquilador'],
                        $m['nit'] ?? '',
                        $m['total'],
                        $m['porcentaje'],
                        $m['cerrados'],
                        $m['tasa_cierre_pct'],
                        $m['abiertos'],
                        $m['en_revision'],
                        $m['en_produccion'],
                        $m['para_destruccion'],
                        $m['destruidos'],
                        $m['productos_distintos'],
                        implode(' | ', $m['formas_distintas'] ?? []),
                        $m['unidades_programadas'],
                        $m['unidades_recibidas'],
                        !is_null($m['rendimiento_promedio']) ? number_format($m['rendimiento_promedio'], 2, '.', '') : '',
                        !is_null($m['cumplimiento_bpm_pct']) ? number_format($m['cumplimiento_bpm_pct'], 1, '.', '') : '',
                        !is_null($m['lead_time_promedio']) ? number_format($m['lead_time_promedio'], 1, '.', '') : '',
                    ], ';');
                }
            } elseif ($tipoExport === 'resumen_anios') {
                fputcsv($handle, [
                    'Anio', 'Total Lotes', 'Participacion (%)', 'BR Cerrados', 'BR Abiertos', 'En Revision DT/QA',
                    'En Produccion', 'Listos Destruccion ICA', 'BR Destruidos', 'Productos Distintos',
                    'Maquiladores Distintos', 'Tamano Lote Total', 'Unidades Programadas', 'Unidades Recibidas',
                    'Rendimiento Promedio (%)', 'Cumplimiento BPM 90-110% (%)', 'Lead Time Promedio (Dias)'
                ], ';');

                foreach ($data['resumenAnios'] as $a) {
                    fputcsv($handle, [
                        $a['anio'],
                        $a['total'],
                        $a['porcentaje'],
                        $a['cerrados'],
                        $a['abiertos'],
                        $a['en_revision'],
                        $a['en_produccion'],
                        $a['para_destruccion'],
                        $a['destruidos'],
                        $a['productos_distintos'],
                        $a['maquiladores_distintos'],
                        $a['tamano_lote_total'],
                        $a['unidades_programadas'],
                        $a['unidades_recibidas'],
                        !is_null($a['rendimiento_promedio']) ? number_format($a['rendimiento_promedio'], 2, '.', '') : '',
                        !is_null($a['cumplimiento_bpm_pct']) ? number_format($a['cumplimiento_bpm_pct'], 1, '.', '') : '',
                        !is_null($a['lead_time_promedio']) ? number_format($a['lead_time_promedio'], 1, '.', '') : '',
                    ], ';');
                }
            } elseif ($tipoExport === 'resumen_productos') {
                fputcsv($handle, [
                    'Producto', 'Forma Farmaceutica', 'Maquiladores', 'Total Lotes', 'Participacion (%)',
                    'BR Cerrados', 'BR Abiertos', 'En Revision DT/QA', 'Listos Destruccion ICA', 'BR Destruidos',
                    'Tamano Lote Total', 'Unidades Programadas', 'Unidades Recibidas',
                    'Rendimiento Min (%)', 'Rendimiento Prom (%)', 'Rendimiento Max (%)', 'Ultimo Lote', 'Ultima Fabricacion'
                ], ';');

                foreach ($data['resumenProductos'] as $p) {
                    fputcsv($handle, [
                        $p['producto'],
                        implode(' | ', $p['formas'] ?? []),
                        implode(' | ', $p['maquiladores'] ?? []),
                        $p['total'],
                        $p['porcentaje'],
                        $p['cerrados'],
                        $p['abiertos'],
                        $p['en_revision'],
                        $p['para_destruccion'],
                        $p['destruidos'],
                        $p['tamano_lote_total'],
                        $p['unidades_programadas'],
                        $p['unidades_recibidas'],
                        !is_null($p['rendimiento_min']) ? number_format($p['rendimiento_min'], 2, '.', '') : '',
                        !is_null($p['rendimiento_promedio']) ? number_format($p['rendimiento_promedio'], 2, '.', '') : '',
                        !is_null($p['rendimiento_max']) ? number_format($p['rendimiento_max'], 2, '.', '') : '',
                        $p['ultimo_lote'],
                        $p['ultima_fecha_fab'],
                    ], ';');
                }
            } elseif ($tipoExport === 'resumen_formas') {
                fputcsv($handle, [
                    'Forma Farmaceutica', 'Total Lotes', 'Participacion (%)', 'BR Cerrados', 'BR Abiertos',
                    'En Revision DT/QA', 'En Produccion', 'Listos Destruccion ICA', 'BR Destruidos',
                    'Productos Distintos', 'Maquiladores Distintos', 'Tamano Lote Total',
                    'Unidades Programadas', 'Unidades Recibidas', 'Rendimiento Promedio (%)', 'Cumplimiento BPM (%)'
                ], ';');

                foreach ($data['resumenFormas'] as $f) {
                    fputcsv($handle, [
                        $f['forma'],
                        $f['total'],
                        $f['porcentaje'],
                        $f['cerrados'],
                        $f['abiertos'],
                        $f['en_revision'],
                        $f['en_produccion'],
                        $f['para_destruccion'],
                        $f['destruidos'],
                        $f['productos_distintos'],
                        $f['maquiladores_distintos'],
                        $f['tamano_lote_total'],
                        $f['unidades_programadas'],
                        $f['unidades_recibidas'],
                        !is_null($f['rendimiento_promedio']) ? number_format($f['rendimiento_promedio'], 2, '.', '') : '',
                        !is_null($f['cumplimiento_bpm_pct']) ? number_format($f['cumplimiento_bpm_pct'], 1, '.', '') : '',
                    ], ';');
                }
            } else {
                fputcsv($handle, [
                    'Anio Referencia',
                    'Mes',
                    'Lote',
                    'OP',
                    'ODM',
                    'Producto',
                    'Forma Farmaceutica',
                    'Maquilador',
                    'Tamano Lote',
                    'Unidad Lote',
                    'Unidades Programadas',
                    'Unidades Recibidas',
                    'Rendimiento (%)',
                    'Cumple Rango BPM (90-110%)',
                    'Lead Time (Dias)',
                    'Fecha Fabricacion',
                    'Fecha Vencimiento',
                    'Fecha Destruccion Programada (ICA)',
                    'Apto para Destruccion',
                    'Ubicacion Archivo Fisico',
                    'Estado',
                    'Acta Destruccion',
                    'Fecha Destruccion Ejecutada',
                ], ';');

                foreach ($data['orders'] as $op) {
                    $apto = $op->report_apto_destruccion
                        ? 'SI'
                        : ($op->report_es_destruido ? 'YA DESTRUIDO' : 'NO');
                    $bpm = is_null($op->report_en_rango_bpm) ? '' : ($op->report_en_rango_bpm ? 'SI' : 'FUERA DE RANGO');

                    fputcsv($handle, [
                        $op->report_anio,
                        $op->report_mes ?? '',
                        $op->lote,
                        $op->op,
                        $op->numero_odm,
                        $op->report_producto,
                        $op->report_forma,
                        $op->report_maquilador,
                        $op->tamano_lote ?? '',
                        $op->unidad_medida ?? '',
                        $op->report_unid_programadas,
                        $op->report_unid_recibidas,
                        !is_null($op->report_rendimiento) ? number_format($op->report_rendimiento, 2, '.', '') : '',
                        $bpm,
                        !is_null($op->report_lead_time) ? $op->report_lead_time : '',
                        $op->fecha_fabricacion ?? '',
                        $op->fecha_vencimiento ?? '',
                        $op->fecha_destruccion_br ?? '',
                        $apto,
                        $op->posicion_archivo_fisico ?: ($op->report_es_destruido ? 'RETIRADO' : 'Sin ubicar'),
                        $op->estado_label,
                        $op->acta_destruccion_numero ?? '',
                        $op->fecha_destruccion_ejecutada ? $op->fecha_destruccion_ejecutada->format('Y-m-d') : '',
                    ], ';');
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
