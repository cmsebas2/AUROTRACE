        <!-- SECCIÓN: RETENCIÓN NORMATIVA Y DESTRUCCIÓN ICA -->
        <div x-show="sections.destruccion" class="space-y-4">
            <!-- Proyección Anual de Retención ICA -->
            <div class="print-table-card bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-3.5 border-b border-slate-200 bg-slate-50/70 flex items-center justify-between">
                    <div>
                        <h2 class="text-xs font-black uppercase tracking-wider text-slate-800 flex items-center">
                            <i class="fas fa-calendar-check text-amber-600 mr-2"></i> Cronograma de Retención Documental por Año de Destrucción ICA (+1 Año Post-Vencimiento)
                        </h2>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs divide-y divide-slate-100">
                        <thead class="bg-slate-100 text-[10px] font-black uppercase text-slate-600">
                            <tr>
                                <th class="px-4 py-2.5">Año Programado Destrucción ICA</th>
                                <th class="px-4 py-2.5 text-center">Total Lotes</th>
                                <th class="px-4 py-2.5 text-center">En Custodia Vigente</th>
                                <th class="px-4 py-2.5 text-center">Listos para Destrucción Hoy</th>
                                <th class="px-4 py-2.5 text-center">Ya Destruidos</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($resumenDestruccionAnios as $dAnio)
                            <tr>
                                <td class="px-4 py-2.5 font-mono font-black text-slate-900">{{ $dAnio['anio_destruccion'] }}</td>
                                <td class="px-4 py-2.5 text-center font-mono font-bold">{{ $dAnio['total'] }}</td>
                                <td class="px-4 py-2.5 text-center font-mono text-emerald-700 font-bold">{{ $dAnio['en_custodia_vigente'] }}</td>
                                <td class="px-4 py-2.5 text-center font-mono text-amber-700 font-black">{{ $dAnio['listos_hoy'] }}</td>
                                <td class="px-4 py-2.5 text-center font-mono text-rose-700 font-bold">{{ $dAnio['destruidos'] }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="5" class="px-4 py-4 text-center text-slate-400">Sin programación registrada.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Lotes Listos para Destrucción -->
            @if($paraDestruccionList->isNotEmpty())
            <div class="print-table-card bg-white rounded-2xl border border-amber-300 shadow-sm overflow-hidden">
                <div class="bg-amber-50 px-5 py-3.5 border-b border-amber-200 flex items-center justify-between">
                    <div>
                        <h2 class="text-xs font-black uppercase tracking-wider text-amber-900 flex items-center">
                            <i class="fas fa-exclamation-triangle text-amber-600 mr-2"></i>
                            Batch Records Listos para Destrucción ({{ $paraDestruccionCount }})
                        </h2>
                        <p class="text-[11px] text-amber-700 mt-0.5">Lotes cuya fecha programada de destrucción ICA es igual o anterior a {{ now()->format('Y-m') }}</p>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs divide-y divide-amber-100">
                        <thead class="bg-amber-50/50 text-[10px] font-black uppercase text-amber-800">
                            <tr>
                                <th class="px-4 py-2.5">Lote</th>
                                <th class="px-4 py-2.5">OP</th>
                                <th class="px-4 py-2.5">Producto</th>
                                <th class="px-4 py-2.5">Forma Farm.</th>
                                <th class="px-4 py-2.5">Maquilador</th>
                                <th class="px-4 py-2.5">Vencimiento</th>
                                <th class="px-4 py-2.5">Destrucción ICA</th>
                                <th class="px-4 py-2.5">Ubicación Física</th>
                                <th class="px-4 py-2.5">Estado Actual</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($paraDestruccionList as $pd)
                            <tr>
                                <td class="px-4 py-2.5 font-mono font-black text-slate-900">{{ $pd->lote }}</td>
                                <td class="px-4 py-2.5 font-mono text-slate-700">{{ $pd->op }}</td>
                                <td class="px-4 py-2.5 font-bold text-slate-800">{{ $pd->report_producto }}</td>
                                <td class="px-4 py-2.5 text-slate-600 text-[11px]">{{ $pd->report_forma }}</td>
                                <td class="px-4 py-2.5 text-slate-700">{{ $pd->report_maquilador }}</td>
                                <td class="px-4 py-2.5 font-mono text-slate-600">{{ $pd->fecha_vencimiento ?? '—' }}</td>
                                <td class="px-4 py-2.5 font-mono font-black text-amber-700">{{ $pd->fecha_destruccion_br }}</td>
                                <td class="px-4 py-2.5 font-mono text-cyan-800 font-bold">{{ $pd->posicion_archivo_fisico ?: 'Sin ubicar' }}</td>
                                <td class="px-4 py-2.5 text-[11px] font-bold">{{ $pd->estado_label }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @endif
        </div>
