<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BatchRecordArchiveLocation;
use App\Models\MaquilaProductionOrder;
use App\Models\ProductionOrder;
use App\Services\Archive3dService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 * CONTROLADOR DEL ARCHIVO FÍSICO 3D (CONSULTAS BR) - ConsultasBrController
 * ============================================================================
 * Administra el gemelo digital 3D del Rack de Archivo Físico de Aurofarma:
 * - Rack 1: 5 Niveles x 42 Archivadores AZ (21 VISIBLE / 21 POSTERIOR) = 210 Archivadores.
 * - 4 Slots por archivador = capacidad total de 840 Batch Records.
 *
 * Delega sincronización, parseo de coordenadas y formateo en `Archive3dService`.
 * ============================================================================
 */
class ConsultasBrController extends Controller
{
    protected Archive3dService $archiveService;

    public function __construct(?Archive3dService $archiveService = null)
    {
        $this->archiveService = $archiveService ?? app(Archive3dService::class);
    }

    /**
     * Garantiza que las ubicaciones físicas estén sincronizadas (cacheado 5 min).
     */
    protected function ensureSchema(): void
    {
        $this->archiveService->ensureSynced();
    }

    /**
     * Reconstruye y sincroniza las ubicaciones físicas del archivo 3D de forma inmediata.
     */
    public function rebuildArchiveLocations(): void
    {
        $this->archiveService->rebuildLocations();
    }

    /**
     * Alias de compatibilidad para sincronización de ubicaciones.
     */
    protected function syncMissingMaquilaArchiveLocations(): void
    {
        $this->archiveService->syncRealMaquilaArchiveLocations();
    }

    /**
     * Alias de compatibilidad para inicialización de ubicaciones.
     */
    protected function seedInitialArchiveLocations(): void
    {
        $this->archiveService->syncRealMaquilaArchiveLocations();
    }

    /**
     * API: Retorna el mapa completo de slots ocupados en el Rack 1.
     */
    public function getOccupiedSlots()
    {
        return response()->json([
            'success'  => true,
            'occupied' => $this->archiveService->getOccupiedSlotsMap(),
        ]);
    }

    /**
     * Vista Principal: Módulo Consultas BR con Archivo 3D Interactivo.
     */
    public function index(Request $request)
    {
        $this->ensureSchema();

        $search = trim($request->query('q', $request->query('buscar', '')));
        $resultadoBusqueda = null;

        if ($search !== '') {
            try {
                $searchReq = new Request(['q' => $search]);
                $resJson = $this->apiSearch($searchReq);
                $searchData = json_decode($resJson->getContent(), true);

                if ($searchData && !empty($searchData['found'])) {
                    $resultadoBusqueda = $searchData;
                    $request->query->set('nivel', (int) $searchData['nivel']);
                    $request->query->set('cara', $searchData['cara']);
                }
            } catch (\Throwable $e) {
                // Continuar con vista estándar si la búsqueda falla
            }
        }

        $rackSeleccionado = 'RACK 1';
        $nivelSeleccionado = $resultadoBusqueda ? (int) $resultadoBusqueda['nivel'] : (int) $request->query('nivel', 1);
        if ($nivelSeleccionado < 1 || $nivelSeleccionado > 5) {
            $nivelSeleccionado = 1;
        }

        $caraSeleccionada = $resultadoBusqueda ? strtoupper($resultadoBusqueda['cara']) : strtoupper($request->query('cara', 'VISIBLE'));
        if (!in_array($caraSeleccionada, ['VISIBLE', 'POSTERIOR'], true)) {
            $caraSeleccionada = 'VISIBLE';
        }

        $vistaModo = $request->query('vista', 'TODO');
        if (!in_array($vistaModo, ['TODO', 'BALDA'], true)) {
            $vistaModo = 'TODO';
        }

        // Pre-carga selectiva de ubicaciones y únicamente las órdenes realmente archivadas
        $locationRecords = BatchRecordArchiveLocation::select([
                'id',
                'archivador_numero',
                'slot',
                'lote',
                'op_number',
                'producto_nombre',
                'tipo_origen',
                'maquila_production_order_id',
                'fecha_archivo',
                'notas',
            ])->get();

        $totalLotesArchivados = $locationRecords->count();
        $allLocations = $locationRecords->groupBy('archivador_numero');
        $maquilaMaps = $this->archiveService->loadMaquilaOrdersForLocations($locationRecords);
        $maquilaById = $maquilaMaps['byId'];
        $allMaquilaOrders = $maquilaMaps['byLote'];

        // Construir la estructura de los 5 niveles del Rack (Nivel 1 superior -> Nivel 5 inferior)
        $rackCompleto = [];
        for ($n = 1; $n <= 5; $n++) {
            $baseNivel = ($n - 1) * 42;
            $archivadoresNivel = [];

            for ($i = 0; $i < 21; $i++) {
                if ($caraSeleccionada === 'VISIBLE') {
                    $num = $baseNivel + (2 * $i + 1);
                    $parDetras = $num + 1;
                } else {
                    $num = $baseNivel + (2 * $i + 2);
                    $parDetras = $num - 1;
                }

                $records = $allLocations->get($num, collect())->keyBy('slot');
                $count = $records->count();

                $slotsDetalle = [];
                for ($s = 1; $s <= 4; $s++) {
                    $rec = $records[$s] ?? null;
                    $maquila = null;
                    if ($rec) {
                        $loteKey = strtoupper(trim((string) $rec->lote));
                        $maquila = ($rec->maquila_production_order_id ? $maquilaById->get($rec->maquila_production_order_id) : null)
                            ?? $allMaquilaOrders->get($loteKey);
                    }
                    $slotsDetalle[] = $this->archiveService->formatSlotPayload($s, $rec, $maquila);
                }

                $archivadoresNivel[] = [
                    'posicion_en_hilera' => $i + 1,
                    'numero'             => $num,
                    'par_contraparte'    => $parDetras,
                    'cara'               => $caraSeleccionada,
                    'ocupacion_count'    => $count,
                    'slots_detalle'      => [
                        'archivador_numero' => $num,
                        'cara'              => $caraSeleccionada,
                        'total_ocupados'    => $count,
                        'slots'             => $slotsDetalle,
                    ],
                ];
            }

            $rackCompleto[$n] = [
                'nivel'        => $n,
                'etiqueta'     => "Nivel 0{$n}" . ($n === 1 ? ' (Superior)' : ($n === 5 ? ' (Inferior)' : '')),
                'archivadores' => $archivadoresNivel,
                'rango_texto'  => '#' . str_pad($archivadoresNivel[0]['numero'], 2, '0', STR_PAD_LEFT) . ' al #' . str_pad($archivadoresNivel[20]['numero'], 2, '0', STR_PAD_LEFT),
            ];
        }

        $archivadores = $rackCompleto[$nivelSeleccionado]['archivadores'] ?? [];

        $totalArchivadores = 5 * 42;
        $capacidadTotalBatch = $totalArchivadores * 4;
        $espaciosDisponibles = max(0, $capacidadTotalBatch - $totalLotesArchivados);

        return view('consultas-br.index', compact(
            'rackSeleccionado',
            'nivelSeleccionado',
            'caraSeleccionada',
            'vistaModo',
            'rackCompleto',
            'archivadores',
            'totalArchivadores',
            'capacidadTotalBatch',
            'totalLotesArchivados',
            'espaciosDisponibles',
            'search',
            'resultadoBusqueda'
        ));
    }

    /**
     * API: Obtiene el estado detallado de los 4 slots de un archivador específico (0 N+1).
     */
    public function apiGetArchivador($numero)
    {
        $this->ensureSchema();

        $numero = (int) $numero;
        $cara = ($numero % 2 !== 0) ? 'VISIBLE' : 'POSTERIOR';

        $records = BatchRecordArchiveLocation::where('archivador_numero', $numero)
            ->get()
            ->keyBy(fn ($item) => (int) $item->slot);

        $maquilaMaps = $this->archiveService->loadMaquilaOrdersForLocations($records->values());
        $ordersById = $maquilaMaps['byId'];
        $ordersByLote = $maquilaMaps['byLote'];

        $slots = [];
        for ($s = 1; $s <= 4; $s++) {
            $rec = $records[$s] ?? null;
            $maquila = null;
            if ($rec) {
                $maquila = ($rec->maquila_production_order_id ? $ordersById->get($rec->maquila_production_order_id) : null)
                    ?? $ordersByLote->get(strtoupper(trim((string) $rec->lote)));
            }
            $slots[] = $this->archiveService->formatSlotPayload($s, $rec, $maquila);
        }

        return response()->json([
            'archivador_numero' => $numero,
            'cara'              => $cara,
            'total_ocupados'    => $records->count(),
            'slots'             => $slots,
        ]);
    }

    /**
     * API: Asigna un Lote / Batch Record a un slot físico del archivador.
     */
    public function apiAssignSlot(Request $request)
    {
        $this->ensureSchema();

        if (Auth::check() && Auth::user()->isQualityUser()) {
            return response()->json([
                'success' => false,
                'message' => 'Acceso denegado: El perfil de Calidad tiene permisos de SOLO CONSULTA para el módulo de Archivo 3D.',
            ], 403);
        }

        $validated = $request->validate([
            'rack'              => 'required|string',
            'nivel'             => 'required|integer|min:1|max:5',
            'archivador_numero' => 'required|integer|min:1|max:210',
            'cara'              => 'required|in:VISIBLE,POSTERIOR',
            'slot'              => 'required|integer|min:1|max:4',
            'lote'              => 'required|string|max:50',
            'op_number'         => 'nullable|string|max:50',
            'producto_nombre'   => 'nullable|string|max:255',
            'tipo_origen'       => 'required|in:PLANTA,MAQUILA',
            'notas'             => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $loteUpper = strtoupper(trim($validated['lote']));
            $opUpper = strtoupper(trim($validated['op_number'] ?? ''));
            $prodUpper = strtoupper(trim($validated['producto_nombre'] ?? ''));

            $maquila = MaquilaProductionOrder::where('lote', $loteUpper)->first();
            $planta = ProductionOrder::with('product')->where('lote', $loteUpper)->first();

            if (empty($prodUpper)) {
                if ($maquila) {
                    $prodUpper = $maquila->producto_nombre;
                    if (empty($opUpper)) {
                        $opUpper = $maquila->op;
                    }
                } elseif ($planta) {
                    $prodUpper = $planta->product->name ?? 'PRODUCTO PLANTA';
                    if (empty($opUpper)) {
                        $opUpper = $planta->op_number;
                    }
                }
            }

            $location = BatchRecordArchiveLocation::updateOrCreate(
                [
                    'rack'              => $validated['rack'],
                    'nivel'             => $validated['nivel'],
                    'archivador_numero' => $validated['archivador_numero'],
                    'slot'              => $validated['slot'],
                ],
                [
                    'cara'                        => $validated['cara'],
                    'lote'                        => $loteUpper,
                    'op_number'                   => $opUpper,
                    'producto_nombre'             => $prodUpper ?: 'PRODUCTO FARMACÉUTICO',
                    'tipo_origen'                 => $validated['tipo_origen'],
                    'production_order_id'         => $planta?->id,
                    'maquila_production_order_id' => $maquila?->id,
                    'fecha_archivo'               => Carbon::today(),
                    'notas'                       => $validated['notas'] ?? null,
                ]
            );

            $posicionStr = "R 1 N {$location->nivel} A {$location->archivador_numero} S {$location->slot}";
            if ($maquila) {
                $maquila->update(['posicion_archivo_fisico' => $posicionStr]);
            }

            $hasPoArchivoCol = Cache::remember('aurotrace_po_has_posicion_archivo_v1', 86400, function () {
                return Schema::hasColumn('production_orders', 'posicion_archivo_fisico');
            });

            if ($planta && $hasPoArchivoCol) {
                $planta->update(['posicion_archivo_fisico' => $posicionStr]);
            }

            AuditLog::create([
                'user_id'    => Auth::id() ?? 1,
                'action'     => 'ASIGNAR_ARCHIVO_FISICO_BR',
                'model_type' => BatchRecordArchiveLocation::class,
                'model_id'   => $location->id,
                'reason'     => "Asignación física del Batch Record para el Lote {$loteUpper} en {$posicionStr} por usuario " . (Auth::user()->name ?? 'Sistema'),
                'new_values' => json_encode($location->toArray()),
                'ip_address' => $request->ip(),
            ]);

            DB::commit();
            Cache::forget('aurotrace_archive_sync_v1');

            return response()->json([
                'success'  => true,
                'message'  => "Lote {$loteUpper} archivado correctamente en {$posicionStr}.",
                'location' => $location,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Error al asignar ubicación: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * API: Búsqueda rápida para ubicar espacialmente un lote u OP en el Rack 3D.
     */
    public function apiSearch(Request $request)
    {
        $this->ensureSchema();
        $q = strtoupper(trim($request->query('q', '')));
        if ($q === '') {
            return response()->json(['found' => false]);
        }

        $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

        // 1. Buscar directamente en batch_record_archive_locations
        $loc = BatchRecordArchiveLocation::where(function ($bQuery) use ($q, $likeOp) {
            $bQuery->where('lote', $likeOp, "%{$q}%")
                ->orWhere('op_number', $likeOp, "%{$q}%")
                ->orWhere('producto_nombre', $likeOp, "%{$q}%");

            if (is_numeric($q)) {
                $bQuery->orWhere('archivador_numero', (int) $q);
            }
        })->first();

        if ($loc) {
            return response()->json([
                'found'               => true,
                'rack'                => $loc->rack,
                'nivel'               => (int) $loc->nivel,
                'cara'                => $loc->cara,
                'archivador_numero'   => (int) $loc->archivador_numero,
                'slot'                => (int) $loc->slot,
                'lote'                => $loc->lote,
                'op'                  => $loc->op_number,
                'producto'            => $loc->producto_nombre,
                'posicion_formateada' => $loc->ubicacion_completa ?: "R 1 N {$loc->nivel} A {$loc->archivador_numero} S {$loc->slot}",
            ]);
        }

        // 2. Buscar en MaquilaProductionOrder por lote, OP o nombre de producto
        $maquila = MaquilaProductionOrder::where(function ($mQuery) use ($q, $likeOp) {
            $mQuery->where('lote', $likeOp, "%{$q}%")
                ->orWhere('op', $likeOp, "%{$q}%")
                ->orWhere('producto_nombre', $likeOp, "%{$q}%");
        })->first();

        if ($maquila) {
            $coord = $this->archiveService->parsePhysicalCoordinate($maquila->posicion_archivo_fisico);
            if ($coord !== null) {
                return response()->json([
                    'found'               => true,
                    'rack'                => $coord['rack'],
                    'nivel'               => $coord['nivel'],
                    'cara'                => $coord['cara'],
                    'archivador_numero'   => $coord['archivador_numero'],
                    'slot'                => $coord['slot'],
                    'lote'                => $maquila->lote,
                    'op'                  => $maquila->op,
                    'producto'            => $maquila->producto_nombre,
                    'posicion_formateada' => $coord['formatted'],
                ]);
            }

            return response()->json([
                'found'   => false,
                'message' => "El lote '{$maquila->lote}' (OP {$maquila->op}) está registrado en Maquilas con estado '{$maquila->estado}', pero aún no tiene asignada una posición en el archivo físico central (esperando llegada de BR).",
            ]);
        }

        return response()->json([
            'found'   => false,
            'message' => "El lote '{$q}' no fue encontrado en la base de datos de producción ni archivo físico.",
        ]);
    }
}
