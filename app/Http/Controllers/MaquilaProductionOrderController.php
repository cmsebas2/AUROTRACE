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
use App\Services\ItemLookupService;
use App\Services\MaquilaInformeService;
use App\Services\MaquilaKpiService;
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
    protected MaquilaKpiService $kpiService;
    protected MaquilaInformeService $informeService;
    protected ItemLookupService $itemLookupService;

    public function __construct(
        Cfr21SignatureService $cfr21Service,
        MaquilaKpiService $kpiService,
        MaquilaInformeService $informeService,
        ItemLookupService $itemLookupService
    ) {
        $this->cfr21Service = $cfr21Service;
        $this->kpiService = $kpiService;
        $this->informeService = $informeService;
        $this->itemLookupService = $itemLookupService;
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

                    $this->kpiService->flushMaquiladoresCache();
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

        // Métricas, KPIs y catálogo de maquiladores consolidados vía MaquilaKpiService
        $kpis = $this->kpiService->getMaquilaBoardKpis();

        $totalOps = $kpis['totalOps'];
        $opsEnProduccion = $kpis['opsEnProduccion'];
        $opsBrPendiente = $kpis['opsBrPendiente'];
        $opsEnRevision = $kpis['opsEnRevision'];
        $opsBrCerrado = $kpis['opsBrCerrado'];
        $opsParaDestruccion = $kpis['opsParaDestruccion'] ?? 0;
        $rendimientoPromedioGlobal = $kpis['rendimientoPromedioGlobal'];
        $leadTimePromedio = $kpis['leadTimePromedio'];

        $maquiladores = $this->kpiService->getActiveMaquiladores();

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
            'fecha_revision_dt' => 'nullable|date',
            'comentario_dt' => 'required|string|min:3'
        ]);

        $order = MaquilaProductionOrder::findOrFail($id);

        DB::beginTransaction();
        try {
            $fechaCierreDt = !empty($validated['fecha_revision_dt'])
                ? Carbon::parse($validated['fecha_revision_dt'])->startOfDay()
                : now();

            $order->update([
                'estado_br_dt' => $validated['estado_br_dt'],
                'comentario_dt' => $validated['comentario_dt'],
                'fecha_revision_dt' => $fechaCierreDt,
                'usuario_dt_id' => Auth::id(),
                'estado' => 'BR REVISION CALIDAD'
            ]);

            Cache::forget('maquila_dashboard_kpis_v1');

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'REVISION_DT_BATCH_RECORD',
                'model_type' => 'App\Models\MaquilaProductionOrder',
                'model_id' => $order->id,
                'reason' => "Revisión DT y Producción para OP {$order->op}: Decisión = {$validated['estado_br_dt']}, Fecha cierre = {$fechaCierreDt->format('Y-m-d')}. Comentario: {$validated['comentario_dt']}. Avanza a BR REVISION CALIDAD.",
                'new_values' => json_encode([
                    'estado_br_dt' => $validated['estado_br_dt'],
                    'fecha_revision_dt' => $fechaCierreDt->format('Y-m-d'),
                    'comentario_dt' => $validated['comentario_dt'],
                    'estado' => 'BR REVISION CALIDAD'
                ]),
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

            $fechaCierreCalidad = !empty($validated['fecha_liberacion_br'])
                ? Carbon::parse($validated['fecha_liberacion_br'])->toDateString()
                : (($isLiberar || $validated['estado_br_calidad'] === 'CERRADO') ? Carbon::today()->toDateString() : null);

            $order->update([
                'certificado_fisicoquimico' => $validated['certificado_fisicoquimico'],
                'certificado_microbiologico' => $validated['certificado_microbiologico'],
                'certificado_endotoxinas' => $validated['certificado_endotoxinas'],
                'liberar_br' => $isLiberar ? DB::raw('true') : DB::raw('false'),
                'fecha_liberacion_br' => $fechaCierreCalidad,
                'estado_br_calidad' => $validated['estado_br_calidad'],
                'observaciones_calidad' => $validated['observaciones_calidad'] ?? null,
                'usuario_calidad_id' => Auth::id(),
                'estado' => $estadoFinal
            ]);

            Cache::forget('maquila_dashboard_kpis_v1');

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'REVISION_QA_LIBERACION_BATCH_RECORD',
                'model_type' => 'App\Models\MaquilaProductionOrder',
                'model_id' => $order->id,
                'reason' => "Revisión Aseguramiento de Calidad (QA) para OP {$order->op}: Decisión = {$validated['estado_br_calidad']}, Fecha cierre = " . ($fechaCierreCalidad ?? 'N/A') . ". Liberado: " . ($isLiberar ? 'SÍ' : 'NO') . ". Resolución Final: {$estadoFinal}.",
                'new_values' => json_encode([
                    'cert_fq' => $order->certificado_fisicoquimico,
                    'cert_micro' => $order->certificado_microbiologico,
                    'cert_endo' => $order->certificado_endotoxinas,
                    'estado_qa' => $order->estado_br_calidad,
                    'fecha_liberacion_br' => $fechaCierreCalidad,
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
     * Catálogo Corporativo Nativo de Aurofarma (delegado a `ItemLookupService`).
     */
    public static function getMasterCatalog(): array
    {
        return ItemLookupService::getMasterCatalog();
    }

    /**
     * API Fetch Autocompletado de ítems por código (delegado a `ItemLookupService`).
     */
    public function apiGetItem($codigo)
    {
        return response()->json($this->itemLookupService->lookupForMaquila((string) $codigo));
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
            'fecha_revision_dt' => 'nullable|date',
            'fecha_liberacion_br' => 'nullable|date',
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
            $fechaEnvioUpdate = $request->exists('fecha_envio_maquila')
                ? (!empty($validated['fecha_envio_maquila']) ? $validated['fecha_envio_maquila'] : null)
                : $order->fecha_envio_maquila;

            $fechaLlegadaUpdate = $request->exists('fecha_llegada_br')
                ? (!empty($validated['fecha_llegada_br']) ? $validated['fecha_llegada_br'] : null)
                : $order->fecha_llegada_br;

            $fechaRevisionDtUpdate = $request->exists('fecha_revision_dt')
                ? (!empty($validated['fecha_revision_dt']) ? Carbon::parse($validated['fecha_revision_dt'])->startOfDay() : null)
                : $order->fecha_revision_dt;

            $fechaLiberacionBrUpdate = $request->exists('fecha_liberacion_br')
                ? (!empty($validated['fecha_liberacion_br']) ? Carbon::parse($validated['fecha_liberacion_br'])->toDateString() : null)
                : $order->fecha_liberacion_br;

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
                'fecha_envio_maquila' => $fechaEnvioUpdate,
                'fecha_llegada_br' => $fechaLlegadaUpdate,
                'fecha_revision_dt' => $fechaRevisionDtUpdate,
                'fecha_liberacion_br' => $fechaLiberacionBrUpdate,
                'total_producto_terminado_fabricado' => isset($validated['total_producto_terminado_fabricado']) ? (float)$validated['total_producto_terminado_fabricado'] : $order->total_producto_terminado_fabricado,
                'rendimiento_real' => isset($validated['rendimiento_real']) ? (float)$validated['rendimiento_real'] : $order->rendimiento_real,
                'posicion_archivo_fisico' => $validated['posicion_archivo_fisico'] ?? $order->posicion_archivo_fisico,
                'estado' => $validated['estado'] ?? $order->estado,
                'observaciones' => $validated['observaciones'] ?? $order->observaciones,
            ]);

            // Sincronizar logs de etapas del Gantt si existen fechas editadas
            if (Schema::hasTable('maquila_order_stage_logs')) {
                if (!empty($order->fecha_revision_dt)) {
                    DB::table('maquila_order_stage_logs')
                        ->where('maquila_production_order_id', $order->id)
                        ->where('estado', 'BR REVISION CALIDAD')
                        ->update(['started_at' => Carbon::parse($order->fecha_revision_dt)->startOfDay(), 'updated_at' => now()]);
                }
                if (!empty($order->fecha_liberacion_br)) {
                    DB::table('maquila_order_stage_logs')
                        ->where('maquila_production_order_id', $order->id)
                        ->whereIn('estado', ['BR CERRADO', 'BR ABIERTO'])
                        ->update(['started_at' => Carbon::parse($order->fecha_liberacion_br)->startOfDay(), 'updated_at' => now()]);
                }
            }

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
     * Extrae año (YYYY) y mes (MM) normalizados (delegado a `MaquilaInformeService`).
     */
    protected function extractYearMonthFromOrder($order, string $anioBase = 'fabricacion'): array
    {
        return $this->informeService->extractYearMonthFromOrder($order, $anioBase);
    }

    /**
     * Construye el dataset multidimensional del Informe de Batch Records (delegado a `MaquilaInformeService`).
     */
    protected function buildInformeBrData(Request $request): array
    {
        $this->ensureSchema();
        return $this->informeService->buildInformeBrData($request);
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
     * Exportar Informe de Batch Records o sus Consolidados a Excel/CSV (UTF-8 BOM).
     */
    public function exportarInformeCsv(Request $request)
    {
        $data = $this->buildInformeBrData($request);
        $tipoExport = (string) $request->query('tipo_export', 'detalle');
        return $this->informeService->streamCsvDownload($data, $tipoExport);
    }
}
