<?php

namespace App\Http\Controllers;

use App\Models\ProductionOrder;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * ============================================================================
 * CONTROLADOR DE EXPEDIENTES ACUMULATIVOS (BATCH RECORDS) - BatchRecordController
 * ============================================================================
 * GUÍA RÁPIDA ("FOR DUMMIES"):
 * Permite consultar los expedientes electrónicos de lote (EBR) y descargar el
 * documento PDF Maestro Acumulativo que une:
 * - Formato A3PPR0007 (Orden de Producción y Explosión de Materiales)
 * - Formato A4PPR0007 (Ajuste de Principios Activos por Potencia y Humedad)
 * ============================================================================
 */
class BatchRecordController extends Controller
{
    /**
     * Muestra el listado paginado de expedientes de lotes iniciados en planta.
     */
    public function index()
    {
        $ops = ProductionOrder::select(['id', 'op_number', 'lote', 'product_id', 'status', 'updated_at', 'created_at'])
            ->with('product:id,name')
            ->where('status', '!=', 'PENDIENTE')
            ->orderBy('created_at', 'desc')
            ->paginate(50);

        return view('batch-records.index', compact('ops'));
    }

    /**
     * Genera y descarga el PDF Acumulativo (Master Batch Record) para un lote específico.
     */
    public function downloadMasterPdf($lote)
    {
        $op = ProductionOrder::where('lote', $lote)
            ->with([
                'product' => function ($q) {
                    $q->select([
                        'id', 'name', 'ica_license', 'pharmaceutical_form',
                        'presentation', 'vigencia_meses', 'base_batch_size', 'base_unit',
                        'formula_maestra', 'status', 'active_ingredient_concentration',
                    ]);
                },
                'product.ingredients',
                'product.presentations',
                'opMaterialReconciliations' => function ($q) {
                    $q->orderByRaw("CASE UPPER(type) WHEN 'MATERIA PRIMA' THEN 1 WHEN 'ENVASE' THEN 2 WHEN 'EMPAQUE' THEN 3 ELSE 4 END, id ASC");
                },
                'opPresentations.presentation',
            ])
            ->firstOrFail();

        // 1. Solo el producto y presentaciones del lote actual (evita cargar todo el catálogo y Base64 en el PDF)
        $productos = $op->product ? collect([$op->product]) : collect();
        $presentaciones = $op->product ? $op->product->presentations : collect();

        // 2. Principios Activos (APIs) para el formato A4PPR0007
        $productApis = $op->product?->ingredients
            ? $op->product->ingredients->filter(fn($ing) => mb_strtoupper((string) $ing->function, 'UTF-8') === 'API')
            : collect();

        $is_pdf = true;

        $pdf = Pdf::loadView('batch-records.master-pdf', compact(
            'op',
            'productos',
            'presentaciones',
            'productApis',
            'is_pdf'
        ))
        ->setPaper('letter', 'landscape')
        ->setOption([
            'isRemoteEnabled'      => true,
            'isHtml5ParserEnabled' => true,
            'chroot'               => public_path(),
        ]);

        $safeProductName = str_replace(['/', '\\'], '-', $op->product?->name ?? 'Producto');
        $safeLote = str_replace(['/', '\\'], '-', $op->lote);

        return $pdf->download("EBR_{$safeProductName}_{$safeLote}.pdf");
    }
}
