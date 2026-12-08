<?php

namespace App\Services;

use App\Models\BatchRecordArchiveLocation;
use App\Models\MaquilaProductionOrder;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * ============================================================================
 * SERVICIO DEL GEMELO DIGITAL 3D DE ARCHIVO FÍSICO - Archive3dService
 * ============================================================================
 * Centraliza la sincronización por lotes (`upsert`), el parseo de coordenadas
 * (`R 1 N X A Y S Z`), la precarga selectiva de órdenes y el formateo de slots
 * del Rack 1 (210 archivadores AZ x 4 slots = 840 Batch Records).
 * ============================================================================
 */
class Archive3dService
{
    protected static bool $syncedInRequest = false;

    /**
     * Garantiza sincronización cacheada (5 min) con invalidación inmediata al escribir.
     */
    public function ensureSynced(): void
    {
        if (self::$syncedInRequest) {
            return;
        }
        self::$syncedInRequest = true;

        Cache::remember('aurotrace_archive_sync_v1', 300, function () {
            $this->syncRealMaquilaArchiveLocations();
            return true;
        });
    }

    /**
     * Reconstruye y sincroniza las ubicaciones físicas inmediatamente.
     */
    public function rebuildLocations(): void
    {
        self::$syncedInRequest = false;
        Cache::forget('aurotrace_archive_sync_v1');
        $this->syncRealMaquilaArchiveLocations();
    }

    /**
     * Parsea coordenadas físicas en formato largo ("ARCHIVADOR #5 ... SLOT 1")
     * o abreviado ("R 1 N 1 A 5 S 1").
     *
     * @return array{rack: string, nivel: int, archivador_numero: int, cara: string, slot: int, formatted: string}|null
     */
    public function parsePhysicalCoordinate(?string $posicion): ?array
    {
        if (empty($posicion)) {
            return null;
        }

        if (!preg_match('/(?:ARCHIVADOR|A)\s*#?\s*(\d+)/i', $posicion, $matchArch)) {
            return null;
        }

        $numArch = (int) $matchArch[1];
        if ($numArch < 1 || $numArch > 210) {
            return null;
        }

        $slot = 1;
        if (preg_match('/(?:SLOT|S)\s*#?\s*([1-4])/i', $posicion, $matchSlot)) {
            $slot = (int) $matchSlot[1];
        }

        $nivel = (int) ceil($numArch / 42);
        $cara = ($numArch % 2 !== 0) ? 'VISIBLE' : 'POSTERIOR';

        return [
            'rack'              => 'RACK 1',
            'nivel'             => $nivel,
            'archivador_numero' => $numArch,
            'cara'              => $cara,
            'slot'              => $slot,
            'formatted'         => "R 1 N {$nivel} A {$numArch} S {$slot}",
        ];
    }

    /**
     * Sincroniza órdenes de maquila con `posicion_archivo_fisico` mediante `upsert()` masivo
     * deduplicado por clave única (100% compatible con Supabase PostgreSQL ON CONFLICT).
     */
    public function syncRealMaquilaArchiveLocations(): void
    {
        try {
            $tablesReady = Cache::remember('aurotrace_archive_tables_ready_v1', 86400, function () {
                return Schema::hasTable('maquila_production_orders') && Schema::hasTable('batch_record_archive_locations');
            });

            if (!$tablesReady) {
                Cache::forget('aurotrace_archive_tables_ready_v1');
                return;
            }

            $validOrders = MaquilaProductionOrder::select([
                    'id',
                    'lote',
                    'op',
                    'producto_nombre',
                    'posicion_archivo_fisico',
                    'fecha_llegada_br',
                ])
                ->whereNotNull('posicion_archivo_fisico')
                ->where('posicion_archivo_fisico', '!=', '')
                ->get();

            $validOrderIds = $validOrders->pluck('id')->all();

            if (empty($validOrderIds)) {
                DB::table('batch_record_archive_locations')
                    ->where('tipo_origen', 'MAQUILA')
                    ->delete();
            } else {
                DB::table('batch_record_archive_locations')
                    ->where('tipo_origen', 'MAQUILA')
                    ->whereNotNull('maquila_production_order_id')
                    ->whereNotIn('maquila_production_order_id', $validOrderIds)
                    ->delete();
            }

            $now = Carbon::now()->toDateTimeString();
            $today = Carbon::now()->toDateString();
            $rowsByKey = [];

            foreach ($validOrders as $m) {
                $coord = $this->parsePhysicalCoordinate($m->posicion_archivo_fisico);
                if ($coord === null) {
                    continue;
                }

                $fechaArchivo = $m->fecha_llegada_br instanceof \DateTimeInterface
                    ? $m->fecha_llegada_br->format('Y-m-d')
                    : ($m->fecha_llegada_br ?: $today);

                $uniqueKey = "{$coord['rack']}|{$coord['nivel']}|{$coord['archivador_numero']}|{$coord['slot']}";
                $rowsByKey[$uniqueKey] = [
                    'rack'                        => $coord['rack'],
                    'nivel'                       => $coord['nivel'],
                    'archivador_numero'           => $coord['archivador_numero'],
                    'slot'                        => $coord['slot'],
                    'cara'                        => $coord['cara'],
                    'lote'                        => strtoupper(trim((string) $m->lote)),
                    'op_number'                   => $m->op ?? 'OP-EXT',
                    'producto_nombre'             => $m->producto_nombre ?? 'PRODUCTO MAQUILA',
                    'tipo_origen'                 => 'MAQUILA',
                    'maquila_production_order_id' => $m->id,
                    'fecha_archivo'               => $fechaArchivo,
                    'created_at'                  => $now,
                    'updated_at'                  => $now,
                ];
            }

            if (!empty($rowsByKey)) {
                $updateCols = [
                    'cara',
                    'lote',
                    'op_number',
                    'producto_nombre',
                    'tipo_origen',
                    'maquila_production_order_id',
                    'fecha_archivo',
                    'updated_at',
                ];

                foreach (array_chunk(array_values($rowsByKey), 200) as $chunk) {
                    DB::table('batch_record_archive_locations')->upsert(
                        $chunk,
                        ['rack', 'nivel', 'archivador_numero', 'slot'],
                        $updateCols
                    );
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Error en syncRealMaquilaArchiveLocations: ' . $e->getMessage());
        }
    }

    /**
     * Retorna el mapa de slots ocupados `["{archivador}_{slot}" => [...]]`.
     */
    public function getOccupiedSlotsMap(): array
    {
        $this->ensureSynced();

        $locations = DB::table('batch_record_archive_locations')
            ->select('archivador_numero', 'slot', 'lote', 'op_number', 'maquila_production_order_id')
            ->get();

        $map = [];
        foreach ($locations as $loc) {
            $key = "{$loc->archivador_numero}_{$loc->slot}";
            $map[$key] = [
                'lote'     => $loc->lote,
                'op'       => $loc->op_number,
                'order_id' => $loc->maquila_production_order_id,
                'num_arch' => (int) $loc->archivador_numero,
                'slot'     => (int) $loc->slot,
            ];
        }

        return $map;
    }

    /**
     * Precarga en 1 sola consulta las órdenes de maquila vinculadas a un conjunto de ubicaciones.
     *
     * @return array{byId: Collection, byLote: Collection}
     */
    public function loadMaquilaOrdersForLocations(Collection $locationRecords): array
    {
        $orderIds = $locationRecords->pluck('maquila_production_order_id')->filter()->unique()->values()->all();
        $lotes = $locationRecords->pluck('lote')
            ->filter()
            ->map(fn ($l) => strtoupper(trim((string) $l)))
            ->unique()
            ->values()
            ->all();

        $orders = collect();
        if (!empty($orderIds) || !empty($lotes)) {
            $orders = MaquilaProductionOrder::select([
                    'id',
                    'lote',
                    'op',
                    'producto_nombre',
                    'maquilador_id',
                    'tamano_lote',
                    'unidad_medida',
                    'fecha_fabricacion',
                    'fecha_vencimiento',
                ])
                ->with([
                    'maquilador:id,nombre',
                    'items:id,maquila_production_order_id,presentacion,descripcion_producto',
                ])
                ->where(function ($q) use ($orderIds, $lotes) {
                    if (!empty($orderIds)) {
                        $q->whereIn('id', $orderIds);
                    }
                    if (!empty($lotes)) {
                        $q->orWhereIn('lote', $lotes);
                    }
                })
                ->get();
        }

        return [
            'byId'   => $orders->keyBy('id'),
            'byLote' => $orders->keyBy(fn ($m) => strtoupper(trim((string) $m->lote))),
        ];
    }

    /**
     * Formatea el arreglo de un slot individual (ocupado o vacío) para el visor 3D y API JSON.
     */
    public function formatSlotPayload(int $slotNumber, ?BatchRecordArchiveLocation $rec, ?MaquilaProductionOrder $maquila = null): array
    {
        if (!$rec) {
            return [
                'slot'           => $slotNumber,
                'ocupado'        => false,
                'lote'           => null,
                'op_number'      => null,
                'producto'       => null,
                'maquilador'     => null,
                'presentaciones' => [],
                'tamano_lote'    => null,
                'fecha_fab'      => null,
                'fecha_venc'     => null,
                'tipo'           => null,
                'fecha_archivo'  => null,
                'notas'          => null,
                'order_id'       => null,
                'radar_url'      => null,
                'pdf_url'        => null,
            ];
        }

        $presentaciones = [];
        $maquiladorNombre = 'AUROFARMA';
        $tamanoLote = null;
        $fechaFab = null;
        $fechaVenc = null;
        $orderId = $rec->maquila_production_order_id;

        if ($maquila) {
            $orderId = $maquila->id;
            $maquiladorNombre = $maquila->maquilador->nombre ?? 'MAQUILA EXTERNA';
            $tamanoLote = $maquila->tamano_lote ? ($maquila->tamano_lote . ' ' . ($maquila->unidad_medida ?? 'UND')) : null;
            if ($maquila->fecha_fabricacion) {
                $fechaFab = is_string($maquila->fecha_fabricacion)
                    ? $maquila->fecha_fabricacion
                    : Carbon::parse($maquila->fecha_fabricacion)->format('Y-m');
            }
            if ($maquila->fecha_vencimiento) {
                $fechaVenc = is_string($maquila->fecha_vencimiento)
                    ? $maquila->fecha_vencimiento
                    : Carbon::parse($maquila->fecha_vencimiento)->format('Y-m');
            }
            if ($maquila->items && $maquila->items->count() > 0) {
                $presentaciones = $maquila->items->pluck('presentacion')->filter(fn ($p) => !empty($p))->values()->toArray();
                if (empty($presentaciones)) {
                    $presentaciones = $maquila->items->pluck('descripcion_producto')->filter(fn ($d) => !empty($d))->values()->toArray();
                }
            }
        }

        return [
            'slot'           => $slotNumber,
            'ocupado'        => true,
            'lote'           => $rec->lote,
            'op_number'      => $maquila->op ?? $rec->op_number,
            'producto'       => $maquila->producto_nombre ?? $rec->producto_nombre,
            'maquilador'     => $maquiladorNombre,
            'presentaciones' => array_values(array_unique($presentaciones)),
            'tamano_lote'    => $tamanoLote,
            'fecha_fab'      => $fechaFab,
            'fecha_venc'     => $fechaVenc,
            'tipo'           => $rec->tipo_origen,
            'fecha_archivo'  => $rec->fecha_archivo ? (is_string($rec->fecha_archivo) ? $rec->fecha_archivo : Carbon::parse($rec->fecha_archivo)->format('Y-m-d')) : null,
            'notas'          => $rec->notas,
            'order_id'       => $orderId,
            'radar_url'      => $orderId ? route('maquila.show', $orderId) : null,
            'pdf_url'        => !empty($rec->lote) ? route('batch-records.pdf', ['lote' => $rec->lote]) : null,
        ];
    }
}
