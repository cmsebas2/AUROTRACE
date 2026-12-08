        <!-- SECCIÓN: INVENTARIO DETALLADO LOTE A LOTE -->
        <div x-show="sections.detalle" class="print-table-card bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3 bg-slate-50/70">
                <div>
                    <h2 class="text-xs font-black uppercase tracking-wider text-slate-800">
                        Detalle Completo de Batch Records ({{ number_format($totalBr) }})
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Trazabilidad individual de lotes según filtros aplicados. Ajusta las columnas desde "Ajustar Informe".</p>
                </div>
                <div class="no-print flex items-center gap-2">
                    <input type="text" x-model="detalleSearch" placeholder="Filtrar rápido en la tabla..."
                           class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs bg-white focus:border-cyan-500">
                    <span class="text-[10px] font-mono text-slate-400">21 CFR Part 11</span>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs divide-y divide-slate-100">
                    <thead class="bg-slate-900 text-white text-[10px] font-black uppercase">
                        <tr>
                            <th x-show="cols.anio" class="px-3 py-3">Año / Fab.</th>
                            <th class="px-3 py-3">Lote</th>
                            <th x-show="cols.op" class="px-3 py-3">OP / ODM</th>
                            <th class="px-3 py-3">Producto</th>
                            <th x-show="cols.forma" class="px-3 py-3">Forma Farm.</th>
                            <th x-show="cols.maquilador" class="px-3 py-3">Maquilador</th>
                            <th x-show="cols.tamano" class="px-3 py-3 text-right">Tam. Lote</th>
                            <th x-show="cols.unidades" class="px-3 py-3 text-right">Unid. Prog. / Rec.</th>
                            <th x-show="cols.rendimiento" class="px-3 py-3 text-center">Rend.</th>
                            <th x-show="cols.lead_time" class="px-3 py-3 text-center">Lead Time</th>
                            <th x-show="cols.vencimiento" class="px-3 py-3">Venc.</th>
                            <th x-show="cols.destruccion" class="px-3 py-3">Dest. ICA</th>
                            <th x-show="cols.ubicacion" class="px-3 py-3">Ubicación</th>
                            <th x-show="cols.estado" class="px-3 py-3">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($orders as $op)
                        <tr data-search="{{ mb_strtolower(($op->lote ?? '') . ' ' . ($op->op ?? '') . ' ' . ($op->numero_odm ?? '') . ' ' . $op->report_producto . ' ' . $op->report_forma . ' ' . $op->report_maquilador . ' ' . ($op->posicion_archivo_fisico ?? '') . ' ' . $op->estado_label, 'UTF-8') }}"
                            x-show="!detalleSearch.trim() || ($el.dataset.search || '').includes(detalleSearch.trim().toLowerCase())"
                            class="{{ $op->report_apto_destruccion ? 'bg-amber-50/30' : '' }} hover:bg-cyan-50/20">
                            <td x-show="cols.anio" class="px-3 py-2.5 font-mono text-[11px] whitespace-nowrap">
                                <span class="font-black text-slate-800">{{ $op->report_anio }}</span>
                                @if($op->fecha_fabricacion)
                                    <span class="block text-[10px] text-slate-400">{{ $op->fecha_fabricacion }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 font-mono font-black text-slate-900 whitespace-nowrap">
                                <a href="{{ route('maquila.show', $op->id) }}" class="hover:text-cyan-700 hover:underline">
                                    {{ $op->lote }}
                                </a>
                            </td>
                            <td x-show="cols.op" class="px-3 py-2.5 font-mono text-slate-700 whitespace-nowrap">
                                {{ $op->op }}
                                @if($op->numero_odm)
                                    <span class="block text-[10px] text-slate-400">{{ $op->numero_odm }}</span>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 font-bold text-slate-800">{{ $op->report_producto }}</td>
                            <td x-show="cols.forma" class="px-3 py-2.5 text-slate-600 text-[11px]">{{ $op->report_forma }}</td>
                            <td x-show="cols.maquilador" class="px-3 py-2.5 text-slate-700">{{ $op->report_maquilador }}</td>
                            <td x-show="cols.tamano" class="px-3 py-2.5 text-right font-mono text-slate-700 whitespace-nowrap">
                                @if($op->tamano_lote)
                                    {{ number_format($op->tamano_lote, 0) }} <span class="text-[10px] text-slate-400">{{ $op->unidad_medida ?? '' }}</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td x-show="cols.unidades" class="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                <span class="text-slate-500">{{ number_format($op->report_unid_programadas, 0) }}</span> /
                                <span class="font-bold text-slate-900">{{ number_format($op->report_unid_recibidas, 0) }}</span>
                            </td>
                            <td x-show="cols.rendimiento" class="px-3 py-2.5 text-center font-mono whitespace-nowrap">
                                @if(!is_null($op->report_rendimiento))
                                    <span class="font-bold {{ $op->report_en_rango_bpm ? 'text-emerald-700' : 'text-rose-600' }}">
                                        {{ number_format($op->report_rendimiento, 1) }}%
                                    </span>
                                @else
                                    —
                                @endif
                            </td>
                            <td x-show="cols.lead_time" class="px-3 py-2.5 text-center font-mono text-slate-600 whitespace-nowrap">
                                {{ !is_null($op->report_lead_time) ? $op->report_lead_time . ' d' : '—' }}
                            </td>
                            <td x-show="cols.vencimiento" class="px-3 py-2.5 font-mono text-slate-600 whitespace-nowrap">{{ $op->fecha_vencimiento ?? '—' }}</td>
                            <td x-show="cols.destruccion" class="px-3 py-2.5 font-mono whitespace-nowrap {{ $op->report_apto_destruccion ? 'text-amber-700 font-black' : 'text-slate-600' }}">
                                {{ $op->fecha_destruccion_br ?? '—' }}
                            </td>
                            <td x-show="cols.ubicacion" class="px-3 py-2.5 font-mono text-[11px]">
                                @if($op->report_es_destruido)
                                    <span class="text-rose-700 font-bold">Retirado ({{ $op->acta_destruccion_numero ?? 'Destruido' }})</span>
                                @else
                                    {{ $op->posicion_archivo_fisico ?: 'Sin ubicar' }}
                                @endif
                            </td>
                            <td x-show="cols.estado" class="px-3 py-2.5 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-lg text-[10px] font-black border {{ $op->estado_badge_class }}">
                                    {{ $op->estado_label }}
                                </span>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="14" class="px-4 py-8 text-center text-slate-400">No se encontraron Batch Records con los filtros seleccionados.</td>
                        </tr>
                        @endforelse
                    </tbody>
                    @if($orders->isNotEmpty())
                    <tfoot class="bg-slate-100/90 border-t-2 border-slate-300 font-mono text-[11px] font-black text-slate-900">
                        <tr>
                            <td x-show="cols.anio" class="px-3 py-2.5">TOTAL</td>
                            <td class="px-3 py-2.5">{{ number_format($totalBr) }} lotes</td>
                            <td x-show="cols.op" class="px-3 py-2.5">—</td>
                            <td class="px-3 py-2.5">{{ $resumenProductos->count() }} prod.</td>
                            <td x-show="cols.forma" class="px-3 py-2.5">{{ $resumenFormas->count() }} formas</td>
                            <td x-show="cols.maquilador" class="px-3 py-2.5">{{ $resumenMaquiladores->count() }} maq.</td>
                            <td x-show="cols.tamano" class="px-3 py-2.5 text-right">{{ number_format($totalTamanoLote, 0) }}</td>
                            <td x-show="cols.unidades" class="px-3 py-2.5 text-right">{{ number_format($totalUnidadesProgramadas, 0) }} / {{ number_format($totalUnidadesRecibidas, 0) }}</td>
                            <td x-show="cols.rendimiento" class="px-3 py-2.5 text-center">{{ number_format($rendimientoPromedio, 1) }}%</td>
                            <td x-show="cols.lead_time" class="px-3 py-2.5 text-center">{{ number_format($leadTimePromedio, 1) }} d</td>
                            <td x-show="cols.vencimiento" class="px-3 py-2.5">—</td>
                            <td x-show="cols.destruccion" class="px-3 py-2.5">{{ $paraDestruccionCount }} aptos</td>
                            <td x-show="cols.ubicacion" class="px-3 py-2.5">{{ $enArchivoFisico }} ubic.</td>
                            <td x-show="cols.estado" class="px-3 py-2.5">{{ $cerrados }} cerr.</td>
                        </tr>
                    </tfoot>
                    @endif
                </table>
            </div>
        </div>
