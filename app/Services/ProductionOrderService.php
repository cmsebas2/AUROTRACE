<?php

namespace App\Services;

use App\Models\OpMaterialReconciliation;
use App\Models\Product;
use App\Models\ProductionOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * ============================================================================
 * SERVICIO DE PERSISTENCIA Y EXPEDIENTE PDF DE OPs - ProductionOrderService
 * ============================================================================
 * Extraído de `ProductionOrderController` (SOLID / Single Responsibility):
 * 1. Persiste/actualiza la Orden de Producción, presentaciones y explosión
 *    de materiales dentro de una transacción atómica sin consultas N+1.
 * 2. Genera el registro forense 21 CFR Part 11 en `audit_logs`.
 * 3. Genera el PDF Maestro **después** de `DB::commit()` para no retener
 *    transacciones/bloqueos abiertos en Supabase PgBouncer.
 * ============================================================================
 */
class ProductionOrderService
{
    /**
     * Guarda o actualiza una Orden de Producción (OP), sus presentaciones,
     * la explosión de materiales y el Audit Trail forense.
     *
     * @return array{op: ProductionOrder, status: string}
     */
    public function storeOrUpdateOrder(Request $request): array
    {
        Log::info('INICIANDO GUARDADO DE OP', [
            'payload' => $request->except(['password', 'signature_password', '_token']),
        ]);

        $shouldGenerateMasterPdf = false;
        $op = null;

        DB::beginTransaction();

        try {
            $existingOp = ProductionOrder::where('op_number', $request->op_number)->first();

            // Normalización de fechas conservando fechas previas cuando se verifica una OP existente
            if ($request->filled('manufacturing_date')) {
                $mDate = Carbon::parse($request->manufacturing_date)->format('Y-m-d');
            } elseif ($existingOp && $existingOp->manufacturing_date) {
                $mDate = Carbon::parse($existingOp->manufacturing_date)->format('Y-m-d');
            } else {
                $mDate = now()->format('Y-m-d');
            }

            if ($request->filled('expiration_date')) {
                $eDate = Carbon::parse($request->expiration_date)->endOfMonth()->format('Y-m-d');
            } elseif ($existingOp && $existingOp->expiration_date) {
                $eDate = Carbon::parse($existingOp->expiration_date)->format('Y-m-d');
            } else {
                $eDate = now()->addMonths(24)->endOfMonth()->format('Y-m-d');
            }

            if ($request->filled('destruction_date')) {
                $dDate = Carbon::parse($request->destruction_date)->format('Y-m-d');
            } elseif ($existingOp && $existingOp->destruction_date) {
                $dDate = Carbon::parse($existingOp->destruction_date)->format('Y-m-d');
            } else {
                $dDate = Carbon::parse($mDate)->addYears(5)->format('Y-m-d');
            }

            // Lógica de Estados (Regla de Oro: Johann)
            $hasRealizado = $request->filled('realizado_por') || ($existingOp && $existingOp->realizado_por);
            $hasVerificado = $request->filled('verificado_por') || ($existingOp && $existingOp->verificado_por);

            if ($hasRealizado && $hasVerificado) {
                $status = 'OP_VERIFICADA';
            } elseif (!$existingOp) {
                $status = 'OP_CREADA';
            } else {
                $status = $existingOp->status;
            }

            // Preservar firmas existentes si el request viene vacío
            $realizadoPor = $request->realizado_por ?: ($existingOp ? $existingOp->realizado_por : null);
            $realizadoFecha = $request->realizado_fecha ?: ($existingOp ? $existingOp->realizado_fecha : null);
            $verificadoPor = $request->verificado_por ?: ($existingOp ? $existingOp->verificado_por : null);
            $verificadoFecha = $request->verificado_fecha ?: ($existingOp ? $existingOp->verificado_fecha : null);

            $op = ProductionOrder::updateOrCreate(
                ['op_number' => $request->op_number],
                [
                    'product_id'         => $request->product_id,
                    'lote'               => $request->lote,
                    'bulk_size_kg'       => $request->bulk_size_kg,
                    'unit'               => $request->unidad_lote ?: ($existingOp?->unit ?? 'KG'),
                    'manufacturing_date' => $mDate,
                    'expiration_date'    => $eDate,
                    'destruction_date'   => $dDate,
                    'maquilador'         => 'LABORATORIOS AUROFARMA',
                    'status'             => $status,
                    'realizado_por'      => $realizadoPor,
                    'realizado_fecha'    => $realizadoFecha,
                    'realizado_id'       => ($request->realizado_id && is_numeric($request->realizado_id)) ? $request->realizado_id : ($existingOp ? $existingOp->realizado_id : null),
                    'realizado_at'       => $realizadoFecha ? $this->parseSignatureTimestamp($realizadoFecha) : ($existingOp ? $existingOp->realizado_at : null),
                    'verificado_por'     => $verificadoPor,
                    'verificado_id'      => ($request->verificado_id && is_numeric($request->verificado_id)) ? $request->verificado_id : ($existingOp ? $existingOp->verificado_id : null),
                    'verificado_at'      => $verificadoFecha ? $this->parseSignatureTimestamp($verificadoFecha) : ($existingOp ? $existingOp->verificado_at : null),
                    'verificado_fecha'   => $verificadoFecha ? (Carbon::hasFormat($verificadoFecha, 'd/m/Y H:i:s') ? Carbon::createFromFormat('d/m/Y H:i:s', $verificadoFecha)->format('Y-m-d H:i:s') : $verificadoFecha) : null,
                    'theoretical_kg'     => $request->theoretical_kg ?? ($existingOp?->theoretical_kg ?? 0),
                    'theoretical_units'  => $request->theoretical_units ?? ($existingOp?->theoretical_units ?? 0),
                    'actual_kg'          => $request->actual_kg ?? ($existingOp?->actual_kg ?? 0),
                    'actual_units'       => $request->actual_units ?? ($existingOp?->actual_units ?? 0),
                    'yield_percentage'   => $request->yield_percentage ?? ($existingOp?->yield_percentage ?? 0),
                ]
            );

            $shouldGenerateMasterPdf = ($status === 'OP_VERIFICADA');

            // 2. Registrar Presentaciones
            $op->opPresentations()->delete();
            if ($request->has('presentations') && is_array($request->presentations)) {
                foreach ($request->presentations as $p) {
                    if (isset($p['id']) && isset($p['quantity']) && $p['id']) {
                        $op->opPresentations()->create([
                            'presentation_id'  => $p['id'],
                            'units_to_produce' => $p['quantity'],
                            'total_kg'         => 0,
                        ]);
                    }
                }
            }

            // 3. Explotar Insumos (sin consultas N+1)
            $explosion = is_array($request->explosion_data)
                ? $request->explosion_data
                : json_decode((string) $request->explosion_data, true);

            if (is_array($explosion)) {
                $codigosEnExplosion = collect($explosion)->pluck('material_code')->filter()->values()->all();

                if (!empty($codigosEnExplosion)) {
                    $op->opMaterialReconciliations()->whereNotIn('material_code', $codigosEnExplosion)->delete();
                }

                $existingReconsByCode = !empty($codigosEnExplosion)
                    ? $op->opMaterialReconciliations()->whereIn('material_code', $codigosEnExplosion)->get()->keyBy('material_code')
                    : collect();

                foreach ($explosion as $item) {
                    if (empty($item['material_code'])) {
                        continue;
                    }

                    $existingRecon = $existingReconsByCode->get($item['material_code']);

                    $loteMP = null;
                    if (isset($item['lots']) && is_array($item['lots'])) {
                        $loteMP = collect($item['lots'])
                            ->pluck('numero')
                            ->filter(fn ($val) => !empty($val) && $val !== 'null')
                            ->unique()
                            ->implode(', ');

                        if (!empty($loteMP)) {
                            Log::info("LOTE CAPTURADO PARA {$item['material_code']}: {$loteMP}");
                        }
                    } elseif (isset($item['lote'])) {
                        $loteMP = $item['lote'];
                    }

                    OpMaterialReconciliation::updateOrCreate(
                        [
                            'production_order_id' => $op->id,
                            'material_code'       => $item['material_code'],
                        ],
                        [
                            'type'         => $item['type'] ?? 'MATERIA PRIMA',
                            'description'  => $item['material_name'] ?? ($item['description'] ?? '---'),
                            'function'     => $item['function'] ?? '---',
                            'unit'         => $item['unit'] ?? 'UND',
                            'required_qty' => is_numeric($item['required_qty'] ?? null) ? $item['required_qty'] : 0,
                            'lote'         => $loteMP,
                            'date'         => $existingRecon ? $existingRecon->date : now(),
                            'observations' => $existingRecon ? $existingRecon->observations : null,
                        ]
                    );
                }
            }

            // 4. Audit Trail Forense (21 CFR Part 11 - dentro de la transacción)
            $product = Product::select(['id', 'name', 'ica_license', 'formula_maestra'])->find($op->product_id);
            $mDateFormatted = $op->manufacturing_date ? Carbon::parse($op->manufacturing_date)->format('Y-m') : '---';

            $enrichedMetadata = [
                'detalles_op' => [
                    'producto'          => $product->name ?? '---',
                    'licencia_ica'      => $product->ica_license ?? '---',
                    'formula_maestra'   => $product->formula_maestra ?? '---',
                    'lote'              => $op->lote,
                    'numero_op'         => $op->op_number,
                    'fecha_fabricacion' => $mDateFormatted,
                    'fecha_vencimiento' => $op->expiration_date ? Carbon::parse($op->expiration_date)->format('Y-m-d') : '---',
                    'estado_inicial'    => $op->status,
                    'tamaño_lote'       => "{$op->bulk_size_kg} {$op->unit}",
                ],
                'presentaciones' => $op->opPresentations()->with('presentation:id,name')->get()->map(function ($p) {
                    return [
                        'nombre'   => $p->presentation->name ?? "ID: {$p->presentation_id}",
                        'cantidad' => $p->units_to_produce,
                    ];
                })->toArray(),
                'desglosado_materiales' => collect(is_array($explosion) ? $explosion : [])
                    ->sortBy(function ($item) {
                        $order = ['MATERIA PRIMA' => 1, 'ENVASE' => 2, 'EMPAQUE' => 3];
                        return $order[strtoupper($item['type'] ?? 'MATERIA PRIMA')] ?? 99;
                    })
                    ->map(function ($item) {
                        $lotesStr = '---';
                        if (isset($item['lots']) && is_array($item['lots'])) {
                            $lotesStr = collect($item['lots'])->pluck('numero')->filter()->implode(', ');
                        } elseif (isset($item['lote'])) {
                            $lotesStr = $item['lote'];
                        }

                        return [
                            'codigo'             => $item['material_code'] ?? '---',
                            'nombre'             => $item['material_name'] ?? ($item['description'] ?? '---'),
                            'tipo'               => $item['type'] ?? 'MATERIA PRIMA',
                            'cantidad_requerida' => ($item['required_qty'] ?? 0) . ' ' . ($item['unit'] ?? ''),
                            'lote_asignado'      => $lotesStr ?: '---',
                        ];
                    })->values()->toArray(),
            ];

            $finalPayload = array_merge($op->toArray(), ['METADATOS_ENRIQUECIDOS' => $enrichedMetadata]);

            DB::table('audit_logs')->insert([
                'user_id'    => Auth::id(),
                'action'     => 'CREACION OP INTELIGENTE',
                'model_type' => ProductionOrder::class,
                'model_id'   => $op->id,
                'new_values' => json_encode($finalPayload),
                'reason'     => "Creación de Orden de Producción [Lote: {$op->lote}] bajo formato A3PPR0007 | Estado: {$op->status}",
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        // Generar y almacenar el PDF Maestro FUERA de la transacción DB (evita retener bloqueos en Supabase PgBouncer)
        if ($shouldGenerateMasterPdf && $op) {
            $this->generateAndStoreBatchPdf($op, 'MASTER');
        }

        return [
            'op'     => $op,
            'status' => $op->status,
        ];
    }

    /**
     * Motor de persistencia de expedientes PDF en servidor (sin sobrescribir versiones previas).
     */
    public function generateAndStoreBatchPdf(ProductionOrder $op, string $type = 'MASTER'): void
    {
        try {
            $op->refresh();
            $op->load([
                'product' => function ($q) {
                    $q->select([
                        'id', 'name', 'ica_license', 'pharmaceutical_form',
                        'presentation', 'vigencia_meses', 'base_batch_size', 'base_unit',
                        'formula_maestra', 'status', 'active_ingredient_concentration',
                    ]);
                },
                'product.ingredients',
                'product.presentations',
                'opMaterialReconciliations',
                'opPresentations.presentation',
            ]);

            $productos = $op->product ? collect([$op->product]) : collect();
            $presentaciones = $op->product ? $op->product->presentations : collect();
            $productApis = $op->product?->ingredients
                ? $op->product->ingredients->filter(fn ($ing) => mb_strtoupper((string) $ing->function, 'UTF-8') === 'API')
                : collect();
            $is_pdf = true;

            $view = ($type === 'MASTER') ? 'batch-records.master-pdf' : 'batch.ajuste-activos';

            $pdf = Pdf::loadView($view, compact('op', 'productos', 'presentaciones', 'productApis', 'is_pdf'))
                ->setPaper('letter', 'landscape')
                ->setOption(['isRemoteEnabled' => true, 'chroot' => public_path()]);

            $folder = "batch_records/{$op->lote}";
            $filename = "{$type}_{$op->lote}.pdf";
            $path = "{$folder}/{$filename}";

            if (Storage::disk('local')->exists($path)) {
                $count = 1;
                while (Storage::disk('local')->exists("{$folder}/{$type}_{$op->lote}_V{$count}.pdf")) {
                    $count++;
                }
                $path = "{$folder}/{$type}_{$op->lote}_V{$count}.pdf";
            }

            Storage::disk('local')->put($path, $pdf->output());
            Log::info("PDF EBR GUARDADO: {$path}");
        } catch (\Throwable $e) {
            Log::error('ERROR GENERANDO PDF AUTOMÁTICO: ' . $e->getMessage());
        }
    }

    /**
     * Parsea fechas de firma en formato `d/m/Y H:i:s` o estándar ISO.
     */
    protected function parseSignatureTimestamp(string $value): Carbon
    {
        return Carbon::hasFormat($value, 'd/m/Y H:i:s')
            ? Carbon::createFromFormat('d/m/Y H:i:s', $value)
            : Carbon::parse($value);
    }
}
