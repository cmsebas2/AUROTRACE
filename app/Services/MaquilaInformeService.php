<?php

namespace App\Services;

use App\Models\BatchRecordDestruction;
use App\Models\Maquilador;
use App\Models\MaquilaProductionOrder;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ============================================================================
 * SERVICIO DE INFORME MULTIDIMENSIONAL DE BATCH RECORDS - MaquilaInformeService
 * ============================================================================
 * Extraído de `MaquilaProductionOrderController` (SOLID / Single Responsibility).
 * Construye las agregaciones ejecutivas (Año, Maquilador, Producto, Forma,
 * Destrucción ICA) y la exportación Excel/CSV UTF-8 con 100% de compatibilidad.
 * ============================================================================
 */
class MaquilaInformeService
{
    /**
     * Extrae [anio, mes] de una orden según la base temporal seleccionada.
     *
     * @return array{0: string, 1: ?string}
     */
    public function extractYearMonthFromOrder(MaquilaProductionOrder $order, string $anioBase = 'fabricacion'): array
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
     * Compartido entre la vista HTML/PDF (`maquila.informe-br`) y la exportación a CSV.
     */
    public function buildInformeBrData(Request $request): array
    {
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

        $allOrders = MaquilaProductionOrder::with([
                'maquilador:id,nombre,nit',
                'items.deliveries',
                'product:id,pharmaceutical_form',
                'dtUser:id,name',
                'qaUser:id,name',
            ])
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
        $enrichedAll = $allOrders->map(function (MaquilaProductionOrder $o) use ($anioBase, $cutoffDestruccion) {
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
                'en_proceso', 'entrega_parcial', 'OP TERMINADA - BR PENDIENTE', 'completada_pendiente_liquidacion',
            ], true);
            $esDestruido = ($o->estado === 'BR DESTRUIDO');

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
                if ($a === 'SIN FECHA') {
                    return 1;
                }
                if ($b === 'SIN FECHA') {
                    return -1;
                }
                return strcmp((string) $b, (string) $a);
            })
            ->values();

        $productosDisponibles = $enrichedAll->pluck('report_producto')
            ->filter(fn ($p) => $p !== '' && $p !== 'SIN PRODUCTO')
            ->unique()
            ->sort()
            ->values();

        $formasDisponibles = $enrichedAll->pluck('report_forma')
            ->filter(fn ($f) => $f !== '')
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
                $itemsText = $o->items->map(fn ($it) => ($it->codigo_item ?? '') . ' ' . ($it->presentacion ?? ''))->implode(' ');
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

        $enArchivoFisico = $orders->filter(fn ($o) => !empty($o->posicion_archivo_fisico) && !$o->report_es_destruido)->count();
        $sinArchivoFisico = $orders->filter(fn ($o) => empty($o->posicion_archivo_fisico) && !$o->report_es_destruido)->count();

        $rendimientos = $orders->pluck('report_rendimiento')->filter(fn ($r) => !is_null($r));
        $rendimientoPromedio = $rendimientos->isNotEmpty() ? round($rendimientos->avg(), 2) : 0.0;
        $lotesConYieldBpm = $orders->filter(fn ($o) => $o->report_en_rango_bpm === true)->count();
        $cumplimientoYieldPct = $rendimientos->isNotEmpty()
            ? round(($lotesConYieldBpm / $rendimientos->count()) * 100, 1)
            : 0.0;

        $leadTimes = $orders->pluck('report_lead_time')->filter(fn ($lt) => !is_null($lt));
        $leadTimePromedio = $leadTimes->isNotEmpty() ? round($leadTimes->avg(), 1) : 0.0;

        $totalTamanoLote = round((float) $orders->sum('tamano_lote'), 2);
        $totalUnidadesProgramadas = round((float) $orders->sum('report_unid_programadas'), 2);
        $totalUnidadesRecibidas = round((float) $orders->sum('report_unid_recibidas'), 2);
        $porcentajeCumplimientoEntregas = $totalUnidadesProgramadas > 0
            ? round(($totalUnidadesRecibidas / $totalUnidadesProgramadas) * 100, 1)
            : 0.0;

        // 1. Resumen por Estado del Ciclo
        $resumenEstados = $orders->groupBy(fn ($o) => $o->estado_label)->map(function ($group, $label) use ($totalBr) {
            return [
                'estado'     => $label,
                'cantidad'   => $group->count(),
                'porcentaje' => $totalBr > 0 ? round(($group->count() / $totalBr) * 100, 1) : 0,
            ];
        })->sortByDesc('cantidad')->values();

        // 2. Resumen por Año (con desglose mensual)
        $resumenAnios = $orders->groupBy('report_anio')->map(function ($group, $anio) use ($totalBr, $mesesNombres) {
            $yields = $group->pluck('report_rendimiento')->filter(fn ($r) => !is_null($r));
            $bpmOk = $group->filter(fn ($o) => $o->report_en_rango_bpm === true)->count();
            $lts = $group->pluck('report_lead_time')->filter(fn ($lt) => !is_null($lt));
            $total = $group->count();

            $mesesDesglose = [];
            foreach ($mesesNombres as $num => $nombre) {
                $mCount = $group->where('report_mes', $num)->count();
                if ($mCount > 0) {
                    $mesesDesglose[] = [
                        'mes_num'    => $num,
                        'mes_nombre' => $nombre,
                        'cantidad'   => $mCount,
                    ];
                }
            }

            return [
                'anio'                   => $anio,
                'total'                  => $total,
                'porcentaje'             => $totalBr > 0 ? round(($total / $totalBr) * 100, 1) : 0,
                'cerrados'               => $group->where('report_es_cerrado', true)->count(),
                'abiertos'               => $group->where('report_es_abierto', true)->count(),
                'en_revision'            => $group->where('report_es_revision', true)->count(),
                'en_produccion'          => $group->where('report_es_produccion', true)->count(),
                'para_destruccion'       => $group->where('report_apto_destruccion', true)->count(),
                'destruidos'             => $group->where('report_es_destruido', true)->count(),
                'productos_distintos'    => $group->pluck('report_producto')->unique()->count(),
                'maquiladores_distintos' => $group->pluck('report_maquilador')->unique()->count(),
                'tamano_lote_total'      => round((float) $group->sum('tamano_lote'), 2),
                'unidades_programadas'   => round((float) $group->sum('report_unid_programadas'), 2),
                'unidades_recibidas'     => round((float) $group->sum('report_unid_recibidas'), 2),
                'rendimiento_promedio'   => $yields->isNotEmpty() ? round($yields->avg(), 2) : null,
                'cumplimiento_bpm_pct'   => $yields->isNotEmpty() ? round(($bpmOk / $yields->count()) * 100, 1) : null,
                'lead_time_promedio'     => $lts->isNotEmpty() ? round($lts->avg(), 1) : null,
                'meses'                  => $mesesDesglose,
            ];
        })->sort(function ($a, $b) {
            if ($a['anio'] === 'SIN FECHA') {
                return 1;
            }
            if ($b['anio'] === 'SIN FECHA') {
                return -1;
            }
            return strcmp((string) $b['anio'], (string) $a['anio']);
        })->values();

        // 3. Resumen por Maquilador
        $resumenMaquiladores = $orders->groupBy('report_maquilador')->map(function ($group, $nombre) use ($totalBr) {
            $first = $group->first();
            $yields = $group->pluck('report_rendimiento')->filter(fn ($r) => !is_null($r));
            $bpmOk = $group->filter(fn ($o) => $o->report_en_rango_bpm === true)->count();
            $lts = $group->pluck('report_lead_time')->filter(fn ($lt) => !is_null($lt));
            $total = $group->count();
            $cerradosM = $group->where('report_es_cerrado', true)->count();
            $abiertosM = $group->where('report_es_abierto', true)->count();
            $enRevM = $group->where('report_es_revision', true)->count();

            $topProductos = $group->groupBy('report_producto')
                ->map(fn ($pg, $pn) => ['producto' => $pn, 'cantidad' => $pg->count()])
                ->sortByDesc('cantidad')
                ->take(4)
                ->values()
                ->all();

            return [
                'maquilador_id'        => $first->maquilador_id,
                'maquilador'           => $nombre,
                'nit'                  => $first->report_maquilador_nit,
                'total'                => $total,
                'porcentaje'           => $totalBr > 0 ? round(($total / $totalBr) * 100, 1) : 0,
                'cerrados'             => $cerradosM,
                'tasa_cierre_pct'      => $total > 0 ? round(($cerradosM / $total) * 100, 1) : 0,
                'abiertos'             => $abiertosM,
                'en_revision'          => $enRevM,
                'en_produccion'        => $group->where('report_es_produccion', true)->count(),
                'para_destruccion'     => $group->where('report_apto_destruccion', true)->count(),
                'destruidos'           => $group->where('report_es_destruido', true)->count(),
                'productos_distintos'  => $group->pluck('report_producto')->unique()->count(),
                'formas_distintas'     => $group->pluck('report_forma')->unique()->values()->all(),
                'top_productos'        => $topProductos,
                'unidades_programadas' => round((float) $group->sum('report_unid_programadas'), 2),
                'unidades_recibidas'   => round((float) $group->sum('report_unid_recibidas'), 2),
                'rendimiento_promedio' => $yields->isNotEmpty() ? round($yields->avg(), 2) : null,
                'cumplimiento_bpm_pct' => $yields->isNotEmpty() ? round(($bpmOk / $yields->count()) * 100, 1) : null,
                'lead_time_promedio'   => $lts->isNotEmpty() ? round($lts->avg(), 1) : null,
            ];
        })->sortByDesc('total')->values();

        // 4. Resumen por Forma Farmacéutica
        $resumenFormas = $orders->groupBy('report_forma')->map(function ($group, $forma) use ($totalBr) {
            $yields = $group->pluck('report_rendimiento')->filter(fn ($r) => !is_null($r));
            $bpmOk = $group->filter(fn ($o) => $o->report_en_rango_bpm === true)->count();
            $total = $group->count();

            return [
                'forma'                  => $forma,
                'total'                  => $total,
                'porcentaje'             => $totalBr > 0 ? round(($total / $totalBr) * 100, 1) : 0,
                'cerrados'               => $group->where('report_es_cerrado', true)->count(),
                'abiertos'               => $group->where('report_es_abierto', true)->count(),
                'en_revision'            => $group->where('report_es_revision', true)->count(),
                'en_produccion'          => $group->where('report_es_produccion', true)->count(),
                'para_destruccion'       => $group->where('report_apto_destruccion', true)->count(),
                'destruidos'             => $group->where('report_es_destruido', true)->count(),
                'productos_distintos'    => $group->pluck('report_producto')->unique()->count(),
                'maquiladores_distintos' => $group->pluck('report_maquilador')->unique()->count(),
                'tamano_lote_total'      => round((float) $group->sum('tamano_lote'), 2),
                'unidades_programadas'   => round((float) $group->sum('report_unid_programadas'), 2),
                'unidades_recibidas'     => round((float) $group->sum('report_unid_recibidas'), 2),
                'rendimiento_promedio'   => $yields->isNotEmpty() ? round($yields->avg(), 2) : null,
                'cumplimiento_bpm_pct'   => $yields->isNotEmpty() ? round(($bpmOk / $yields->count()) * 100, 1) : null,
            ];
        })->sortByDesc('total')->values();

        // 5. Resumen por Producto
        $resumenProductos = $orders->groupBy('report_producto')->map(function ($group, $producto) use ($totalBr) {
            $yields = $group->pluck('report_rendimiento')->filter(fn ($r) => !is_null($r));
            $total = $group->count();
            $formas = $group->pluck('report_forma')->unique()->filter()->values()->all();
            $maqs = $group->pluck('report_maquilador')->unique()->filter()->values()->all();
            $latestOrder = $group->sortByDesc('report_anio')->first();

            return [
                'producto'             => $producto,
                'formas'               => $formas,
                'forma_principal'      => $formas[0] ?? 'SIN ESPECIFICAR',
                'maquiladores'         => $maqs,
                'total'                => $total,
                'porcentaje'           => $totalBr > 0 ? round(($total / $totalBr) * 100, 1) : 0,
                'cerrados'             => $group->where('report_es_cerrado', true)->count(),
                'abiertos'             => $group->where('report_es_abierto', true)->count(),
                'en_revision'          => $group->where('report_es_revision', true)->count(),
                'para_destruccion'     => $group->where('report_apto_destruccion', true)->count(),
                'destruidos'           => $group->where('report_es_destruido', true)->count(),
                'tamano_lote_total'    => round((float) $group->sum('tamano_lote'), 2),
                'unidades_programadas' => round((float) $group->sum('report_unid_programadas'), 2),
                'unidades_recibidas'   => round((float) $group->sum('report_unid_recibidas'), 2),
                'rendimiento_min'      => $yields->isNotEmpty() ? round($yields->min(), 2) : null,
                'rendimiento_promedio' => $yields->isNotEmpty() ? round($yields->avg(), 2) : null,
                'rendimiento_max'      => $yields->isNotEmpty() ? round($yields->max(), 2) : null,
                'ultimo_lote'          => $latestOrder->lote ?? '—',
                'ultima_fecha_fab'     => $latestOrder->fecha_fabricacion ?? ($latestOrder->report_anio ?? '—'),
            ];
        })->sortByDesc('total')->values();

        // 6. Proyección / Cronograma de Retención y Destrucción ICA por Año
        $resumenDestruccionAnios = $orders->groupBy('report_anio_destruccion')->map(function ($group, $anioDest) {
            return [
                'anio_destruccion'    => $anioDest,
                'total'               => $group->count(),
                'destruidos'          => $group->where('report_es_destruido', true)->count(),
                'listos_hoy'          => $group->where('report_apto_destruccion', true)->count(),
                'en_custodia_vigente' => $group->filter(fn ($o) => !$o->report_es_destruido && !$o->report_apto_destruccion)->count(),
            ];
        })->sort(function ($a, $b) {
            if ($a['anio_destruccion'] === 'SIN FECHA') {
                return 1;
            }
            if ($b['anio_destruccion'] === 'SIN FECHA') {
                return -1;
            }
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
     * Genera la descarga en streaming CSV UTF-8 (BOM) del informe o sus consolidados.
     */
    public function streamCsvDownload(array $data, string $tipoExport): StreamedResponse
    {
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
            fwrite($handle, "\xEF\xBB\xBF");

            if ($tipoExport === 'resumen_maquiladores') {
                fputcsv($handle, [
                    'Maquilador', 'NIT', 'Total Lotes', 'Participacion (%)', 'BR Cerrados', 'Tasa Cierre (%)',
                    'BR Abiertos', 'En Revision DT/QA', 'En Produccion', 'Listos Destruccion ICA', 'BR Destruidos',
                    'Productos Distintos', 'Formas Farmaceuticas', 'Unidades Programadas', 'Unidades Recibidas',
                    'Rendimiento Promedio (%)', 'Cumplimiento BPM 90-110% (%)', 'Lead Time Promedio (Dias)',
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
                    'Rendimiento Promedio (%)', 'Cumplimiento BPM 90-110% (%)', 'Lead Time Promedio (Dias)',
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
                    'Rendimiento Min (%)', 'Rendimiento Prom (%)', 'Rendimiento Max (%)', 'Ultimo Lote', 'Ultima Fabricacion',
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
                    'Unidades Programadas', 'Unidades Recibidas', 'Rendimiento Promedio (%)', 'Cumplimiento BPM (%)',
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
