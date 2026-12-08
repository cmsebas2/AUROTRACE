        <!-- SECCIÓN: ANÁLISIS VISUAL COMPARATIVO -->
        <div x-show="sections.graficos" class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <!-- Gráfico 1: Volumen por Año -->
            <div class="print-card bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-xs font-black uppercase tracking-wider text-slate-800 flex items-center">
                        <i class="fas fa-chart-bar text-cyan-600 mr-2"></i> Comportamiento por Año ({{ $anioBaseLabels[$anioBase] ?? 'Fabricación' }})
                    </h2>
                    <span class="text-[10px] font-mono text-slate-400">{{ $resumenAnios->count() }} periodo(s)</span>
                </div>
                <div class="space-y-3">
                    @forelse($resumenAnios as $aRow)
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1">
                            <span class="font-mono font-black text-slate-800">{{ $aRow['anio'] }}</span>
                            <div class="flex items-center gap-3 font-mono text-[11px]">
                                <span class="text-emerald-700 font-bold">{{ $aRow['cerrados'] }} cerrados</span>
                                @if(!is_null($aRow['rendimiento_promedio']))
                                    <span class="text-indigo-700 font-bold">Rend. {{ number_format($aRow['rendimiento_promedio'], 1) }}%</span>
                                @endif
                                <span class="font-black text-slate-900">{{ $aRow['total'] }} ({{ $aRow['porcentaje'] }}%)</span>
                            </div>
                        </div>
                        <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden flex">
                            @php
                                $wTotal = round(($aRow['total'] / $maxAnioTotal) * 100, 1);
                                $wCerr = $aRow['total'] > 0 ? round(($aRow['cerrados'] / $aRow['total']) * $wTotal, 1) : 0;
                                $wResto = max(0, $wTotal - $wCerr);
                            @endphp
                            <div class="h-2.5 bg-emerald-500" style="width: {{ $wCerr }}%" title="Cerrados"></div>
                            <div class="h-2.5 bg-cyan-500" style="width: {{ $wResto }}%" title="En proceso / revisión / otros"></div>
                        </div>
                    </div>
                    @empty
                    <p class="text-xs text-slate-400">Sin datos para el período seleccionado.</p>
                    @endforelse
                </div>
            </div>

            <!-- Gráfico 2: Distribución por Estado del Ciclo -->
            <div class="print-card bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-xs font-black uppercase tracking-wider text-slate-800 flex items-center">
                        <i class="fas fa-layer-group text-indigo-600 mr-2"></i> Distribución por Estado del Ciclo
                    </h2>
                    <span class="text-[10px] font-mono text-slate-400">{{ $totalBr }} lotes</span>
                </div>
                <div class="space-y-2.5">
                    @forelse($resumenEstados as $row)
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1">
                            <span class="font-bold text-slate-800">{{ $row['estado'] }}</span>
                            <span class="font-mono font-black text-slate-700">{{ $row['cantidad'] }} ({{ $row['porcentaje'] }}%)</span>
                        </div>
                        <div class="w-full bg-slate-100 rounded-full h-2 overflow-hidden">
                            <div class="h-2 rounded-full {{ str_contains($row['estado'], 'CERRADO') ? 'bg-emerald-500' : (str_contains($row['estado'], 'DESTRUIDO') ? 'bg-rose-500' : (str_contains($row['estado'], 'ABIERTO') ? 'bg-red-500' : (str_contains($row['estado'], 'CALIDAD') || str_contains($row['estado'], 'DT') ? 'bg-cyan-500' : 'bg-amber-500'))) }}"
                                 style="width: {{ min(100, $row['porcentaje']) }}%"></div>
                        </div>
                    </div>
                    @empty
                    <p class="text-xs text-slate-400">Sin datos disponibles.</p>
                    @endforelse
                </div>
            </div>

            <!-- Gráfico 3: Participación por Forma Farmacéutica -->
            <div class="print-card bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-xs font-black uppercase tracking-wider text-slate-800 flex items-center">
                        <i class="fas fa-flask text-purple-600 mr-2"></i> Participación por Forma Farmacéutica
                    </h2>
                    <span class="text-[10px] font-mono text-slate-400">{{ $resumenFormas->count() }} formas</span>
                </div>
                <div class="space-y-2.5">
                    @forelse($resumenFormas->take(8) as $fRow)
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1">
                            <span class="font-bold text-slate-800 truncate pr-2">{{ $fRow['forma'] }}</span>
                            <span class="font-mono font-black text-slate-700 whitespace-nowrap">{{ $fRow['total'] }} ({{ $fRow['porcentaje'] }}%)</span>
                        </div>
                        <div class="w-full bg-slate-100 rounded-full h-2 overflow-hidden">
                            <div class="h-2 rounded-full bg-purple-500"
                                 style="width: {{ round(($fRow['total'] / $maxFormaTotal) * 100, 1) }}%"></div>
                        </div>
                    </div>
                    @empty
                    <p class="text-xs text-slate-400">Sin datos disponibles.</p>
                    @endforelse
                </div>
            </div>

            <!-- Gráfico 4: Ranking de Maquiladores -->
            <div class="print-card bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-xs font-black uppercase tracking-wider text-slate-800 flex items-center">
                        <i class="fas fa-industry text-blue-600 mr-2"></i> Volumen por Maquilador
                    </h2>
                    <span class="text-[10px] font-mono text-slate-400">Top {{ min(8, $resumenMaquiladores->count()) }}</span>
                </div>
                <div class="space-y-2.5">
                    @forelse($resumenMaquiladores->take(8) as $mRow)
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1">
                            <span class="font-bold text-slate-800 truncate pr-2">{{ $mRow['maquilador'] }}</span>
                            <span class="font-mono font-black text-slate-700 whitespace-nowrap">
                                {{ $mRow['total'] }} ({{ $mRow['porcentaje'] }}%)
                                @if(!is_null($mRow['rendimiento_promedio']))
                                    · <span class="text-indigo-700">{{ number_format($mRow['rendimiento_promedio'], 1) }}%</span>
                                @endif
                            </span>
                        </div>
                        <div class="w-full bg-slate-100 rounded-full h-2 overflow-hidden">
                            <div class="h-2 rounded-full bg-[#005889]"
                                 style="width: {{ round(($mRow['total'] / $maxMaqTotal) * 100, 1) }}%"></div>
                        </div>
                    </div>
                    @empty
                    <p class="text-xs text-slate-400">Sin datos disponibles.</p>
                    @endforelse
                </div>
            </div>
        </div>
