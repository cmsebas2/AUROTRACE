@extends('layouts.app')

@section('header_title', 'Centro de Informes Ejecutivos - Batch Records & Maquilas')

@section('content')
@php
    $vistaLabels = [
        'general'     => 'Informe Ejecutivo General',
        'maquilador'  => 'Informe de Desempeño por Maquilador',
        'anio'        => 'Informe Cronológico por Año y Mes',
        'producto'    => 'Informe Consolidado por Producto',
        'forma'       => 'Informe por Forma Farmacéutica',
        'destruccion' => 'Informe Regulatorio de Retención y Destrucción ICA',
    ];

    $anioBaseLabels = [
        'fabricacion' => 'Fecha de Fabricación',
        'creacion'    => 'Fecha de Creación OP',
        'vencimiento' => 'Fecha de Vencimiento',
        'destruccion' => 'Fecha Destrucción ICA',
    ];

    $defaultTitulo = $vistaLabels[$vista] ?? 'Informe Ejecutivo General de Batch Records';
    if ($maquiladorSeleccionado) {
        $defaultTitulo .= ' — ' . $maquiladorSeleccionado->nombre;
    }
    if ($anioFiltro && $anioFiltro !== 'todos') {
        $defaultTitulo .= ' (' . $anioFiltro . ')';
    }

    // Orden dinámico de secciones según la vista seleccionada
    $sectionOrder = match ($vista) {
        'maquilador'  => ['kpis', 'maquiladores', 'graficos', 'productos', 'formas', 'anios', 'destruccion', 'detalle', 'firmas'],
        'anio'        => ['kpis', 'anios', 'graficos', 'formas', 'productos', 'maquiladores', 'destruccion', 'detalle', 'firmas'],
        'producto'    => ['kpis', 'productos', 'formas', 'maquiladores', 'anios', 'graficos', 'destruccion', 'detalle', 'firmas'],
        'forma'       => ['kpis', 'formas', 'productos', 'graficos', 'maquiladores', 'anios', 'destruccion', 'detalle', 'firmas'],
        'destruccion' => ['kpis', 'destruccion', 'anios', 'maquiladores', 'detalle', 'firmas'],
        default       => ['kpis', 'graficos', 'anios', 'maquiladores', 'formas', 'productos', 'destruccion', 'detalle', 'firmas'],
    };

    $maxAnioTotal = max(1, (int) ($resumenAnios->max('total') ?? 1));
    $maxMaqTotal = max(1, (int) ($resumenMaquiladores->max('total') ?? 1));
    $maxFormaTotal = max(1, (int) ($resumenFormas->max('total') ?? 1));

    $hasActiveFilters = ($anioFiltro !== '' && $anioFiltro !== 'todos')
        || ($mesFiltro !== '' && $mesFiltro !== 'todos')
        || !empty($maquiladorId)
        || ($productoFiltro !== '' && $productoFiltro !== 'todos')
        || ($formaFiltro !== '' && $formaFiltro !== 'todas')
        || ($estadoFiltro !== '' && $estadoFiltro !== 'todos')
        || ($ubicacionFiltro !== '' && $ubicacionFiltro !== 'todos')
        || $buscar !== '';
@endphp

<style>
@media print {
    .no-print, nav, aside, header { display: none !important; }
    body { background: #fff !important; color: #0f172a !important; font-size: 11px !important; }
    main, .print-wrapper { max-width: 100% !important; width: 100% !important; padding: 0 !important; margin: 0 !important; }
    .print-card { box-shadow: none !important; border: 1px solid #cbd5e1 !important; break-inside: avoid; }
    .print-table-card { box-shadow: none !important; border: 1px solid #cbd5e1 !important; }
    .print-table-card thead { display: table-header-group; }
    .print-table-card tr { break-inside: avoid; }
    .print-bg-dark { background: #0f172a !important; color: #fff !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}
</style>

<div class="print-wrapper w-full max-w-7xl mx-auto space-y-5" x-data="informeBrApp()">

    <!-- Orientación dinámica de impresión -->
    <div x-html="printOrientationStyle"></div>

    <!-- 1. BARRA SUPERIOR DE NAVEGACIÓN, VISTAS Y EXPORTACIÓN (NO IMPRIMIBLE) -->
    <div class="no-print bg-white p-4 rounded-2xl border border-slate-200 shadow-sm space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('maquila.index') }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 transition-all">
                    <i class="fas fa-arrow-left mr-2"></i> Volver a Maquilas
                </a>
                <a href="{{ route('maquila.index', ['estado' => 'para_destruccion']) }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-black text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 transition-all">
                    <i class="fas fa-fire-alt mr-2 text-amber-600"></i> Para Destrucción ({{ $paraDestruccionCount }})
                </a>
                <a href="{{ route('maquila.actas_destruccion') }}"
                   class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition-all">
                    <i class="fas fa-file-contract mr-1.5"></i> Actas ({{ $totalActasDestruccion }})
                </a>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <!-- Botón Ajustar Informe -->
                <button type="button" @click="configOpen = !configOpen"
                        :class="configOpen ? 'bg-cyan-600 text-white border-cyan-600 shadow-md' : 'bg-cyan-50 text-cyan-900 border-cyan-200 hover:bg-cyan-100'"
                        class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider border transition-all">
                    <i class="fas fa-sliders-h mr-1.5"></i>
                    <span x-text="configOpen ? 'Ocultar Ajustes' : 'Ajustar Informe'"></span>
                </button>

                <!-- Orientación PDF -->
                <button type="button" @click="toggleOrientation()"
                        class="inline-flex items-center px-3 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 transition-all"
                        title="Cambiar orientación para Imprimir / PDF">
                    <i class="fas fa-file-alt mr-1.5 text-slate-500"></i>
                    <span x-text="printOrientation === 'landscape' ? 'PDF: Horizontal' : 'PDF: Vertical'"></span>
                </button>

                <!-- Menú Exportar Excel / CSV -->
                <div class="relative" @click.away="exportMenuOpen = false">
                    <button type="button" @click="exportMenuOpen = !exportMenuOpen"
                            class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 transition-all">
                        <i class="fas fa-file-excel mr-1.5 text-emerald-600"></i> Excel / CSV
                        <i class="fas fa-chevron-down ml-1.5 text-[10px]"></i>
                    </button>
                    <div x-show="exportMenuOpen" x-cloak
                         class="absolute right-0 mt-2 w-64 bg-white rounded-2xl shadow-xl border border-slate-200 py-2 z-50 text-xs">
                        <div class="px-3 py-1.5 text-[10px] font-black uppercase tracking-wider text-slate-400 border-b border-slate-100">
                            Descargar con filtros actuales
                        </div>
                        <a href="{{ route('maquila.informe_br.csv', array_merge(request()->query(), ['tipo_export' => 'detalle'])) }}"
                           class="flex items-center justify-between px-4 py-2.5 hover:bg-emerald-50 text-slate-700 font-bold">
                            <span><i class="fas fa-table mr-2 text-emerald-600"></i> Detalle Lote a Lote</span>
                            <span class="text-[10px] font-mono text-slate-400">.csv</span>
                        </a>
                        <a href="{{ route('maquila.informe_br.csv', array_merge(request()->query(), ['tipo_export' => 'resumen_maquiladores'])) }}"
                           class="flex items-center justify-between px-4 py-2.5 hover:bg-emerald-50 text-slate-700 font-bold">
                            <span><i class="fas fa-industry mr-2 text-indigo-600"></i> Resumen por Maquilador</span>
                            <span class="text-[10px] font-mono text-slate-400">.csv</span>
                        </a>
                        <a href="{{ route('maquila.informe_br.csv', array_merge(request()->query(), ['tipo_export' => 'resumen_anios'])) }}"
                           class="flex items-center justify-between px-4 py-2.5 hover:bg-emerald-50 text-slate-700 font-bold">
                            <span><i class="fas fa-calendar-alt mr-2 text-cyan-600"></i> Resumen por Año</span>
                            <span class="text-[10px] font-mono text-slate-400">.csv</span>
                        </a>
                        <a href="{{ route('maquila.informe_br.csv', array_merge(request()->query(), ['tipo_export' => 'resumen_productos'])) }}"
                           class="flex items-center justify-between px-4 py-2.5 hover:bg-emerald-50 text-slate-700 font-bold">
                            <span><i class="fas fa-capsules mr-2 text-amber-600"></i> Resumen por Producto</span>
                            <span class="text-[10px] font-mono text-slate-400">.csv</span>
                        </a>
                        <a href="{{ route('maquila.informe_br.csv', array_merge(request()->query(), ['tipo_export' => 'resumen_formas'])) }}"
                           class="flex items-center justify-between px-4 py-2.5 hover:bg-emerald-50 text-slate-700 font-bold">
                            <span><i class="fas fa-prescription-bottle mr-2 text-purple-600"></i> Por Forma Farmacéutica</span>
                            <span class="text-[10px] font-mono text-slate-400">.csv</span>
                        </a>
                    </div>
                </div>

                <!-- Imprimir / PDF -->
                <button type="button" onclick="window.print()"
                        class="inline-flex items-center px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider text-white bg-gradient-to-r from-[#005889] to-indigo-700 shadow-sm hover:from-cyan-600 hover:to-indigo-600 transition-all">
                    <i class="fas fa-print mr-1.5"></i> Imprimir / PDF
                </button>
            </div>
        </div>

        <!-- Selector de Enfoque / Tipo de Informe -->
        <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center gap-2">
            <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 mr-1">Enfoque del Informe:</span>
            @php
                $tabs = [
                    'general'     => ['icon' => 'fa-chart-pie', 'label' => 'Ejecutivo General'],
                    'maquilador'  => ['icon' => 'fa-industry', 'label' => 'Por Maquilador'],
                    'anio'        => ['icon' => 'fa-calendar-alt', 'label' => 'Por Año'],
                    'producto'    => ['icon' => 'fa-pills', 'label' => 'Por Producto'],
                    'forma'       => ['icon' => 'fa-flask', 'label' => 'Por Forma Farmacéutica'],
                    'destruccion' => ['icon' => 'fa-fire-alt', 'label' => 'Retención & Destrucción ICA'],
                ];
            @endphp
            @foreach($tabs as $tabKey => $tabInfo)
                <a href="{{ route('maquila.informe_br', array_merge(request()->query(), ['vista' => $tabKey])) }}"
                   class="inline-flex items-center px-3.5 py-1.5 rounded-xl text-xs transition-all {{ $vista === $tabKey ? 'bg-slate-900 text-white font-black shadow-sm' : 'bg-slate-100 text-slate-600 font-bold hover:bg-slate-200' }}">
                    <i class="fas {{ $tabInfo['icon'] }} mr-1.5 {{ $vista === $tabKey ? 'text-cyan-400' : 'text-slate-400' }}"></i>
                    {{ $tabInfo['label'] }}
                </a>
            @endforeach
        </div>
    </div>

    @include('maquila.partials.informe-filters-config')

    <!-- 4. MEMBRETE CORPORATIVO DEL INFORME (IMPRIMIBLE) -->
    <div class="print-card print-bg-dark bg-slate-900 text-white rounded-2xl overflow-hidden shadow-sm">
        <div class="p-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-[10px] font-black uppercase tracking-widest text-cyan-400">
                        AUROFARMA S.A.S. · DIRECCIÓN TÉCNICA & GARANTÍA DE CALIDAD
                    </span>
                    <span class="px-2 py-0.5 rounded-md bg-white/10 border border-white/15 font-mono text-[10px] font-bold text-cyan-200"
                          x-text="docCode || 'INF-MAQ-BR-001'"></span>
                </div>
                <h1 class="font-display text-2xl font-black tracking-tight mt-1.5"
                    x-text="customTitle.trim() ? customTitle : defaultTitle"></h1>
                <p class="text-xs text-slate-300 mt-1">
                    Control de maquilas externas, trazabilidad de Batch Records, desempeño operativo BPM (90%–110%) y retención normativa ICA.
                </p>
                <p x-show="customNote.trim()" x-cloak class="text-xs text-amber-300 font-semibold mt-1">
                    <i class="fas fa-bookmark mr-1"></i> <span x-text="customNote"></span>
                </p>
            </div>

            <div class="bg-white/10 border border-white/15 rounded-xl px-4 py-3 text-left md:text-right text-xs flex-shrink-0">
                <span class="block text-[10px] uppercase tracking-wider text-slate-300 font-bold">Fecha de Emisión</span>
                <span class="font-mono font-black text-cyan-300 text-sm">{{ now()->format('d/m/Y H:i') }}</span>
                <span class="block text-[10px] text-slate-300 mt-0.5">Emitido por: {{ auth()->user()->name ?? 'Sistema' }}</span>
                <span class="block text-[10px] text-slate-400 font-mono mt-0.5">Norma: Res. ICA 062542 · 21 CFR Part 11</span>
            </div>
        </div>

        <!-- Banda de Alcance / Parámetros del Informe -->
        <div class="bg-slate-800/90 border-t border-white/10 px-6 py-2.5 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-[11px]">
            <span class="font-black uppercase tracking-wider text-cyan-300">Alcance Aplicado:</span>
            <span><strong class="text-slate-300">Base Año:</strong> {{ $anioBaseLabels[$anioBase] ?? 'Fabricación' }}</span>
            <span><strong class="text-slate-300">Año:</strong> {{ ($anioFiltro && $anioFiltro !== 'todos') ? $anioFiltro : 'Todos' }}</span>
            @if($mesFiltro && $mesFiltro !== 'todos')
                <span><strong class="text-slate-300">Mes:</strong> {{ $mesesNombres[$mesFiltro] ?? $mesFiltro }}</span>
            @endif
            <span><strong class="text-slate-300">Maquilador:</strong> {{ $maquiladorSeleccionado ? $maquiladorSeleccionado->nombre : 'Todos' }}</span>
            <span><strong class="text-slate-300">Producto:</strong> {{ ($productoFiltro && $productoFiltro !== 'todos') ? $productoFiltro : 'Todos' }}</span>
            <span><strong class="text-slate-300">Forma Farm.:</strong> {{ ($formaFiltro && $formaFiltro !== 'todas') ? $formaFiltro : 'Todas' }}</span>
            <span><strong class="text-slate-300">Estado:</strong> {{ ($estadoFiltro && $estadoFiltro !== 'todos') ? strtoupper(str_replace('_', ' ', $estadoFiltro)) : 'Todos' }}</span>
            <span class="ml-auto font-mono font-black text-emerald-300">{{ number_format($totalBr) }} Batch Record(s) en reporte</span>
        </div>
    </div>

    <!-- 5. SECCIONES DINÁMICAS SEGÚN ORDEN DEL ENFOQUE Y AJUSTES DEL USUARIO -->
    @foreach($sectionOrder as $sectionKey)

        @if($sectionKey === 'kpis')
        <!-- SECCIÓN: KPIs EJECUTIVOS -->
        <div x-show="sections.kpis" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
            <div class="print-card bg-white p-4 rounded-2xl border border-slate-200 shadow-sm">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 block">Total Lotes / BR</span>
                <span class="font-display text-2xl font-black text-slate-900 mt-1 block">{{ number_format($totalBr) }}</span>
                <span class="text-[10px] text-slate-500 font-medium">{{ $resumenProductos->count() }} prod. · {{ $resumenMaquiladores->count() }} maq.</span>
            </div>

            <div class="print-card bg-white p-4 rounded-2xl border border-emerald-200 shadow-sm">
                <span class="text-[10px] font-black uppercase tracking-wider text-emerald-700 block">BR Cerrados</span>
                <span class="font-display text-2xl font-black text-emerald-700 mt-1 block">{{ number_format($cerrados) }}</span>
                <span class="text-[10px] text-emerald-600 font-bold">
                    {{ $totalBr > 0 ? round(($cerrados / $totalBr) * 100, 1) : 0 }}% cierre · {{ $abiertos }} abiertos
                </span>
            </div>

            <div class="print-card bg-white p-4 rounded-2xl border border-indigo-200 shadow-sm">
                <span class="text-[10px] font-black uppercase tracking-wider text-indigo-700 block">Rendimiento Prom.</span>
                <span class="font-display text-2xl font-black text-indigo-700 mt-1 block">{{ number_format($rendimientoPromedio, 1) }}%</span>
                <span class="text-[10px] text-indigo-600 font-bold">{{ number_format($cumplimientoYieldPct, 1) }}% en rango BPM</span>
            </div>

            <div class="print-card bg-white p-4 rounded-2xl border border-blue-200 shadow-sm">
                <span class="text-[10px] font-black uppercase tracking-wider text-blue-700 block">Entregas / Lead Time</span>
                <span class="font-display text-2xl font-black text-blue-800 mt-1 block">{{ number_format($porcentajeCumplimientoEntregas, 1) }}%</span>
                <span class="text-[10px] text-slate-500 font-medium">Lead time prom.: {{ number_format($leadTimePromedio, 1) }} días</span>
            </div>

            <div class="print-card bg-white p-4 rounded-2xl border border-cyan-200 shadow-sm">
                <span class="text-[10px] font-black uppercase tracking-wider text-cyan-700 block">Archivo Físico 3D</span>
                <span class="font-display text-2xl font-black text-cyan-800 mt-1 block">{{ number_format($enArchivoFisico) }}</span>
                <span class="text-[10px] text-slate-500 font-medium">{{ $sinArchivoFisico }} sin ubicar · {{ $enRevision }} rev.</span>
            </div>

            <div class="print-card bg-amber-50/70 p-4 rounded-2xl border border-amber-300 shadow-sm">
                <span class="text-[10px] font-black uppercase tracking-wider text-amber-800 block">Retención ICA</span>
                <span class="font-display text-2xl font-black text-amber-700 mt-1 block">{{ number_format($paraDestruccionCount) }}</span>
                <span class="text-[10px] text-rose-700 font-bold">{{ $destruidos }} destruidos ({{ $totalActasDestruccion }} actas)</span>
            </div>
        </div>

        @elseif($sectionKey === 'graficos')
        @include('maquila.partials.informe-charts')

        @elseif($sectionKey === 'anios')
        <!-- SECCIÓN: INFORME CONSOLIDADO POR AÑO Y DESGLOSE MENSUAL -->
        <div x-show="sections.anios" class="print-table-card bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70">
                <div>
                    <h2 class="text-xs font-black uppercase tracking-wider text-slate-800 flex items-center">
                        <i class="fas fa-calendar-alt text-cyan-600 mr-2"></i> Consolidado Anual de Batch Records ({{ $anioBaseLabels[$anioBase] ?? 'Fabricación' }})
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Comparativo interanual de producción, cierre documental, rendimiento BPM y cumplimiento ICA.</p>
                </div>
                <a href="{{ route('maquila.informe_br.csv', array_merge(request()->query(), ['tipo_export' => 'resumen_anios'])) }}"
                   class="no-print px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-800 text-[11px] font-bold">
                    <i class="fas fa-file-excel mr-1"></i> Exportar Años
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs divide-y divide-slate-100">
                    <thead class="bg-slate-900 text-white text-[10px] font-black uppercase">
                        <tr>
                            <th class="px-4 py-3">Año</th>
                            <th class="px-3 py-3 text-center">Lotes</th>
                            <th class="px-3 py-3 text-center">% Part.</th>
                            <th class="px-3 py-3 text-center">Cerrados</th>
                            <th class="px-3 py-3 text-center">En Rev.</th>
                            <th class="px-3 py-3 text-center">Abiertos</th>
                            <th class="px-3 py-3 text-center">Para Dest.</th>
                            <th class="px-3 py-3 text-center">Destruidos</th>
                            <th class="px-3 py-3 text-right">Unid. Programadas</th>
                            <th class="px-3 py-3 text-right">Unid. Recibidas</th>
                            <th class="px-3 py-3 text-center">Rend. Prom.</th>
                            <th class="px-3 py-3 text-center">% BPM (90-110)</th>
                            <th class="px-3 py-3 text-center">Lead Time</th>
                            <th class="no-print px-3 py-3 text-right">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($resumenAnios as $a)
                        <tr class="hover:bg-cyan-50/30">
                            <td class="px-4 py-3 font-mono font-black text-slate-900">
                                {{ $a['anio'] }}
                                <span class="block text-[10px] font-sans font-normal text-slate-400">
                                    {{ $a['productos_distintos'] }} prod. · {{ $a['maquiladores_distintos'] }} maq.
                                </span>
                            </td>
                            <td class="px-3 py-3 text-center font-mono font-black text-slate-900">{{ number_format($a['total']) }}</td>
                            <td class="px-3 py-3 text-center font-mono text-slate-600">{{ $a['porcentaje'] }}%</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-emerald-700">{{ $a['cerrados'] }}</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-cyan-700">{{ $a['en_revision'] }}</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-rose-600">{{ $a['abiertos'] }}</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-amber-700">{{ $a['para_destruccion'] }}</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-rose-700">{{ $a['destruidos'] }}</td>
                            <td class="px-3 py-3 text-right font-mono text-slate-700">{{ number_format($a['unidades_programadas'], 0) }}</td>
                            <td class="px-3 py-3 text-right font-mono font-bold text-slate-800">{{ number_format($a['unidades_recibidas'], 0) }}</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-indigo-700">
                                {{ !is_null($a['rendimiento_promedio']) ? number_format($a['rendimiento_promedio'], 1) . '%' : '—' }}
                            </td>
                            <td class="px-3 py-3 text-center font-mono">
                                @if(!is_null($a['cumplimiento_bpm_pct']))
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $a['cumplimiento_bpm_pct'] >= 90 ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">
                                        {{ number_format($a['cumplimiento_bpm_pct'], 0) }}%
                                    </span>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-3 py-3 text-center font-mono text-slate-600">
                                {{ !is_null($a['lead_time_promedio']) ? number_format($a['lead_time_promedio'], 1) . ' d' : '—' }}
                            </td>
                            <td class="no-print px-3 py-3 text-right">
                                <a href="{{ route('maquila.informe_br', array_merge(request()->query(), ['anio' => $a['anio']])) }}"
                                   class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-cyan-600 hover:text-white text-slate-700 text-[10px] font-bold transition-all">
                                    Filtrar
                                </a>
                            </td>
                        </tr>
                        @if(!empty($a['meses']) && ($vista === 'anio' || ($anioFiltro !== '' && $anioFiltro !== 'todos')))
                        <tr class="bg-slate-50/70">
                            <td colspan="14" class="px-4 py-2.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-[10px] font-black uppercase text-slate-400 mr-1">Desglose Mensual {{ $a['anio'] }}:</span>
                                    @foreach($a['meses'] as $mItem)
                                        <a href="{{ route('maquila.informe_br', array_merge(request()->query(), ['anio' => $a['anio'], 'mes' => $mItem['mes_num']])) }}"
                                           class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:border-cyan-400 text-[11px]">
                                            <span class="font-bold text-slate-700">{{ $mItem['mes_nombre'] }}</span>
                                            <span class="font-mono font-black text-cyan-700">{{ $mItem['cantidad'] }}</span>
                                        </a>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                        @endif
                        @empty
                        <tr>
                            <td colspan="14" class="px-4 py-6 text-center text-slate-400">Sin datos anuales disponibles.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @elseif($sectionKey === 'maquiladores')
        <!-- SECCIÓN: INFORME DETALLADO POR MAQUILADOR -->
        <div x-show="sections.maquiladores" class="space-y-4">
            <div class="print-table-card bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70">
                    <div>
                        <h2 class="text-xs font-black uppercase tracking-wider text-slate-800 flex items-center">
                            <i class="fas fa-industry text-indigo-600 mr-2"></i> Informe de Desempeño y Custodia por Maquilador
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">Evaluación de laboratorios terceros: volumen, tasa de cierre BR, rendimiento operativo BPM y lead time.</p>
                    </div>
                    <a href="{{ route('maquila.informe_br.csv', array_merge(request()->query(), ['tipo_export' => 'resumen_maquiladores'])) }}"
                       class="no-print px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-800 text-[11px] font-bold">
                        <i class="fas fa-file-excel mr-1"></i> Exportar Maquiladores
                    </a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs divide-y divide-slate-100">
                        <thead class="bg-slate-900 text-white text-[10px] font-black uppercase">
                            <tr>
                                <th class="px-4 py-3">Maquilador</th>
                                <th class="px-3 py-3 text-center">Lotes</th>
                                <th class="px-3 py-3 text-center">Prod. / Formas</th>
                                <th class="px-3 py-3 text-center">Cerrados (% Cierre)</th>
                                <th class="px-3 py-3 text-center">Abiertos / Rev.</th>
                                <th class="px-3 py-3 text-center">Para Dest.</th>
                                <th class="px-3 py-3 text-center">Destruidos</th>
                                <th class="px-3 py-3 text-right">Unid. Recibidas</th>
                                <th class="px-3 py-3 text-center">Rend. Prom.</th>
                                <th class="px-3 py-3 text-center">% BPM</th>
                                <th class="px-3 py-3 text-center">Lead Time</th>
                                <th class="no-print px-3 py-3 text-right">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($resumenMaquiladores as $m)
                            <tr class="hover:bg-indigo-50/30">
                                <td class="px-4 py-3">
                                    <span class="font-bold text-slate-900 block">{{ $m['maquilador'] }}</span>
                                    @if(!empty($m['nit']))
                                        <span class="text-[10px] font-mono text-slate-400">NIT: {{ $m['nit'] }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-center font-mono font-black text-slate-900">
                                    {{ $m['total'] }}
                                    <span class="block text-[10px] font-normal text-slate-400">{{ $m['porcentaje'] }}%</span>
                                </td>
                                <td class="px-3 py-3 text-center font-mono text-slate-700">
                                    {{ $m['productos_distintos'] }} / {{ count($m['formas_distintas'] ?? []) }}
                                </td>
                                <td class="px-3 py-3 text-center font-mono">
                                    <span class="font-bold text-emerald-700">{{ $m['cerrados'] }}</span>
                                    <span class="text-[10px] text-slate-500">({{ $m['tasa_cierre_pct'] }}%)</span>
                                </td>
                                <td class="px-3 py-3 text-center font-mono text-slate-700">
                                    <span class="text-rose-600 font-bold">{{ $m['abiertos'] }}</span> / <span class="text-cyan-700 font-bold">{{ $m['en_revision'] }}</span>
                                </td>
                                <td class="px-3 py-3 text-center font-mono font-bold text-amber-700">{{ $m['para_destruccion'] }}</td>
                                <td class="px-3 py-3 text-center font-mono font-bold text-rose-700">{{ $m['destruidos'] }}</td>
                                <td class="px-3 py-3 text-right font-mono font-bold text-slate-800">{{ number_format($m['unidades_recibidas'], 0) }}</td>
                                <td class="px-3 py-3 text-center font-mono font-bold text-indigo-700">
                                    {{ !is_null($m['rendimiento_promedio']) ? number_format($m['rendimiento_promedio'], 1) . '%' : '—' }}
                                </td>
                                <td class="px-3 py-3 text-center font-mono">
                                    @if(!is_null($m['cumplimiento_bpm_pct']))
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $m['cumplimiento_bpm_pct'] >= 90 ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">
                                            {{ number_format($m['cumplimiento_bpm_pct'], 0) }}%
                                        </span>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-center font-mono text-slate-600">
                                    {{ !is_null($m['lead_time_promedio']) ? number_format($m['lead_time_promedio'], 1) . ' d' : '—' }}
                                </td>
                                <td class="no-print px-3 py-3 text-right">
                                    @if($m['maquilador_id'])
                                    <a href="{{ route('maquila.informe_br', array_merge(request()->query(), ['vista' => 'maquilador', 'maquilador_id' => $m['maquilador_id']])) }}"
                                       class="px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-600 hover:text-white text-indigo-700 text-[10px] font-bold transition-all whitespace-nowrap">
                                        Ver Informe
                                    </a>
                                    @endif
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="12" class="px-4 py-6 text-center text-slate-400">Sin datos de maquiladores.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tarjetas Ejecutivas por Maquilador (visibles en enfoque Maquilador o cuando hay maquilador filtrado) -->
            @if(($vista === 'maquilador' || $maquiladorSeleccionado) && $resumenMaquiladores->isNotEmpty())
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach($resumenMaquiladores as $mCard)
                <div class="print-card bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-3">
                    <div class="flex items-start justify-between gap-2 border-b border-slate-100 pb-3">
                        <div>
                            <span class="text-[10px] font-black uppercase tracking-wider text-indigo-600">Ficha Técnica de Maquilador</span>
                            <h3 class="font-display text-base font-black text-slate-900">{{ $mCard['maquilador'] }}</h3>
                            @if(!empty($mCard['nit']))
                                <span class="text-[11px] font-mono text-slate-400">NIT: {{ $mCard['nit'] }}</span>
                            @endif
                        </div>
                        <span class="px-2.5 py-1 rounded-xl bg-slate-900 text-white font-mono text-xs font-black">
                            {{ $mCard['total'] }} Lote(s)
                        </span>
                    </div>

                    <div class="grid grid-cols-3 gap-2 text-center">
                        <div class="bg-emerald-50/70 rounded-xl p-2 border border-emerald-100">
                            <span class="block text-[10px] font-bold text-emerald-700">Tasa Cierre</span>
                            <span class="font-mono font-black text-sm text-emerald-800">{{ $mCard['tasa_cierre_pct'] }}%</span>
                        </div>
                        <div class="bg-indigo-50/70 rounded-xl p-2 border border-indigo-100">
                            <span class="block text-[10px] font-bold text-indigo-700">Rend. Prom.</span>
                            <span class="font-mono font-black text-sm text-indigo-800">
                                {{ !is_null($mCard['rendimiento_promedio']) ? number_format($mCard['rendimiento_promedio'], 1) . '%' : '—' }}
                            </span>
                        </div>
                        <div class="bg-cyan-50/70 rounded-xl p-2 border border-cyan-100">
                            <span class="block text-[10px] font-bold text-cyan-700">Lead Time</span>
                            <span class="font-mono font-black text-sm text-cyan-800">
                                {{ !is_null($mCard['lead_time_promedio']) ? number_format($mCard['lead_time_promedio'], 1) . 'd' : '—' }}
                            </span>
                        </div>
                    </div>

                    <div class="text-xs space-y-1.5">
                        <div>
                            <span class="text-[10px] font-black uppercase text-slate-400 block">Formas Farmacéuticas:</span>
                            <div class="flex flex-wrap gap-1 mt-1">
                                @foreach(($mCard['formas_distintas'] ?? []) as $fm)
                                    <span class="px-2 py-0.5 rounded-md bg-purple-50 text-purple-800 border border-purple-200 text-[10px] font-bold">{{ $fm }}</span>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <span class="text-[10px] font-black uppercase text-slate-400 block">Principales Productos Fabricados:</span>
                            <div class="flex flex-wrap gap-1 mt-1">
                                @foreach(($mCard['top_productos'] ?? []) as $tp)
                                    <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-800 text-[10px] font-bold">
                                        {{ $tp['producto'] }} <span class="font-mono text-cyan-700">({{ $tp['cantidad'] }})</span>
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
            @endif
        </div>

        @elseif($sectionKey === 'formas')
        <!-- SECCIÓN: CONSOLIDADO POR FORMA FARMACÉUTICA -->
        <div x-show="sections.formas" class="print-table-card bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70">
                <div>
                    <h2 class="text-xs font-black uppercase tracking-wider text-slate-800 flex items-center">
                        <i class="fas fa-flask text-purple-600 mr-2"></i> Consolidado por Forma Farmacéutica
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Agrupación técnica por línea galénica / presentación farmacéutica.</p>
                </div>
                <a href="{{ route('maquila.informe_br.csv', array_merge(request()->query(), ['tipo_export' => 'resumen_formas'])) }}"
                   class="no-print px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-800 text-[11px] font-bold">
                    <i class="fas fa-file-excel mr-1"></i> Exportar Formas
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs divide-y divide-slate-100">
                    <thead class="bg-slate-900 text-white text-[10px] font-black uppercase">
                        <tr>
                            <th class="px-4 py-3">Forma Farmacéutica</th>
                            <th class="px-3 py-3 text-center">Lotes</th>
                            <th class="px-3 py-3 text-center">% Part.</th>
                            <th class="px-3 py-3 text-center">Productos</th>
                            <th class="px-3 py-3 text-center">Maquiladores</th>
                            <th class="px-3 py-3 text-center">Cerrados</th>
                            <th class="px-3 py-3 text-center">En Rev. / Abiertos</th>
                            <th class="px-3 py-3 text-center">Para Dest.</th>
                            <th class="px-3 py-3 text-right">Unid. Programadas</th>
                            <th class="px-3 py-3 text-right">Unid. Recibidas</th>
                            <th class="px-3 py-3 text-center">Rend. Prom.</th>
                            <th class="no-print px-3 py-3 text-right">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($resumenFormas as $f)
                        <tr class="hover:bg-purple-50/30">
                            <td class="px-4 py-3 font-bold text-slate-900">{{ $f['forma'] }}</td>
                            <td class="px-3 py-3 text-center font-mono font-black text-slate-900">{{ $f['total'] }}</td>
                            <td class="px-3 py-3 text-center font-mono text-slate-600">{{ $f['porcentaje'] }}%</td>
                            <td class="px-3 py-3 text-center font-mono text-slate-700">{{ $f['productos_distintos'] }}</td>
                            <td class="px-3 py-3 text-center font-mono text-slate-700">{{ $f['maquiladores_distintos'] }}</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-emerald-700">{{ $f['cerrados'] }}</td>
                            <td class="px-3 py-3 text-center font-mono text-slate-700">
                                <span class="text-cyan-700 font-bold">{{ $f['en_revision'] }}</span> / <span class="text-rose-600 font-bold">{{ $f['abiertos'] }}</span>
                            </td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-amber-700">{{ $f['para_destruccion'] }}</td>
                            <td class="px-3 py-3 text-right font-mono text-slate-700">{{ number_format($f['unidades_programadas'], 0) }}</td>
                            <td class="px-3 py-3 text-right font-mono font-bold text-slate-800">{{ number_format($f['unidades_recibidas'], 0) }}</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-indigo-700">
                                {{ !is_null($f['rendimiento_promedio']) ? number_format($f['rendimiento_promedio'], 1) . '%' : '—' }}
                            </td>
                            <td class="no-print px-3 py-3 text-right">
                                <a href="{{ route('maquila.informe_br', array_merge(request()->query(), ['forma_farmaceutica' => $f['forma']])) }}"
                                   class="px-2.5 py-1 rounded-lg bg-purple-50 hover:bg-purple-600 hover:text-white text-purple-700 text-[10px] font-bold transition-all">
                                    Filtrar
                                </a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="12" class="px-4 py-6 text-center text-slate-400">Sin datos de formas farmacéuticas.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @elseif($sectionKey === 'productos')
        <!-- SECCIÓN: CONSOLIDADO POR PRODUCTO -->
        <div x-show="sections.productos" class="print-table-card bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3 bg-slate-50/70">
                <div>
                    <h2 class="text-xs font-black uppercase tracking-wider text-slate-800 flex items-center">
                        <i class="fas fa-pills text-amber-600 mr-2"></i> Consolidado por Producto ({{ $resumenProductos->count() }})
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Resumen de lotes, maquiladores autorizados que fabricaron, volúmenes y rango de rendimiento por producto.</p>
                </div>
                <div class="no-print flex items-center gap-2">
                    <input type="text" x-model="productoSearch" placeholder="Filtrar producto en tabla..."
                           class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs bg-white focus:border-cyan-500">
                    <a href="{{ route('maquila.informe_br.csv', array_merge(request()->query(), ['tipo_export' => 'resumen_productos'])) }}"
                       class="px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-800 text-[11px] font-bold whitespace-nowrap">
                        <i class="fas fa-file-excel mr-1"></i> Exportar Productos
                    </a>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs divide-y divide-slate-100">
                    <thead class="bg-slate-900 text-white text-[10px] font-black uppercase">
                        <tr>
                            <th class="px-4 py-3">Producto</th>
                            <th class="px-3 py-3">Forma Farmacéutica</th>
                            <th class="px-3 py-3">Maquilador(es)</th>
                            <th class="px-3 py-3 text-center">Lotes</th>
                            <th class="px-3 py-3 text-center">Cerrados</th>
                            <th class="px-3 py-3 text-center">Para Dest.</th>
                            <th class="px-3 py-3 text-right">Unid. Recibidas</th>
                            <th class="px-3 py-3 text-center">Rend. (Mín / Prom / Máx)</th>
                            <th class="px-3 py-3 text-center">Último Lote</th>
                            <th class="no-print px-3 py-3 text-right">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($resumenProductos as $p)
                        <tr data-prod-search="{{ mb_strtolower($p['producto'] . ' ' . implode(' ', $p['formas'] ?? []) . ' ' . implode(' ', $p['maquiladores'] ?? []), 'UTF-8') }}"
                            x-show="!productoSearch.trim() || ($el.dataset.prodSearch || '').includes(productoSearch.trim().toLowerCase())"
                            class="hover:bg-amber-50/30">
                            <td class="px-4 py-3 font-bold text-slate-900">{{ $p['producto'] }}</td>
                            <td class="px-3 py-3 text-slate-700 text-[11px]">{{ implode(', ', $p['formas'] ?? []) }}</td>
                            <td class="px-3 py-3 text-slate-600 text-[11px]">{{ implode(', ', $p['maquiladores'] ?? []) }}</td>
                            <td class="px-3 py-3 text-center font-mono font-black text-slate-900">{{ $p['total'] }}</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-emerald-700">{{ $p['cerrados'] }}</td>
                            <td class="px-3 py-3 text-center font-mono font-bold text-amber-700">{{ $p['para_destruccion'] }}</td>
                            <td class="px-3 py-3 text-right font-mono font-bold text-slate-800">{{ number_format($p['unidades_recibidas'], 0) }}</td>
                            <td class="px-3 py-3 text-center font-mono text-[11px]">
                                @if(!is_null($p['rendimiento_promedio']))
                                    <span class="text-slate-500">{{ number_format($p['rendimiento_min'], 1) }}%</span> /
                                    <span class="font-black text-indigo-700">{{ number_format($p['rendimiento_promedio'], 1) }}%</span> /
                                    <span class="text-slate-500">{{ number_format($p['rendimiento_max'], 1) }}%</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-3 py-3 text-center font-mono text-[11px]">
                                <span class="font-bold text-slate-800">{{ $p['ultimo_lote'] }}</span>
                                <span class="block text-[10px] text-slate-400">{{ $p['ultima_fecha_fab'] }}</span>
                            </td>
                            <td class="no-print px-3 py-3 text-right">
                                <a href="{{ route('maquila.informe_br', array_merge(request()->query(), ['producto' => $p['producto']])) }}"
                                   class="px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-600 hover:text-white text-amber-800 text-[10px] font-bold transition-all">
                                    Filtrar
                                </a>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="10" class="px-4 py-6 text-center text-slate-400">Sin datos de productos.</td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @elseif($sectionKey === 'destruccion')
        @include('maquila.partials.informe-retention')

        @elseif($sectionKey === 'detalle')
        @include('maquila.partials.informe-inventory')

        @elseif($sectionKey === 'firmas')
        <!-- SECCIÓN: BLOQUE DE FIRMAS DE VALIDACIÓN Y PIE REGULATORIO -->
        <div x-show="sections.firmas" class="print-card bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="p-6 pt-4 grid grid-cols-1 sm:grid-cols-3 gap-8 text-center text-xs">
                <div class="pt-10">
                    <div class="border-t border-slate-400 pt-2 font-bold text-slate-800">{{ auth()->user()->name ?? 'Responsable de Informe' }}</div>
                    <div class="text-[10px] text-slate-500 mt-0.5">Elaboración · Archivo / Producción</div>
                </div>
                <div class="pt-10">
                    <div class="border-t border-slate-400 pt-2 font-bold text-slate-800">Dirección Técnica</div>
                    <div class="text-[10px] text-slate-500 mt-0.5">Revisión Técnica BPM</div>
                </div>
                <div class="pt-10">
                    <div class="border-t border-slate-400 pt-2 font-bold text-slate-800">Garantía de Calidad (QA)</div>
                    <div class="text-[10px] text-slate-500 mt-0.5">Aprobación y Verificación 21 CFR Part 11</div>
                </div>
            </div>
            <div class="px-6 py-3 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between text-[10px] text-slate-500 font-mono">
                <span>AUROTRACE ERP · Informe generado bajo estándares 21 CFR Part 11 y Res. ICA 062542.</span>
                <span>Generado: {{ now()->format('d/m/Y H:i:s') }}</span>
            </div>
        </div>
        @endif

    @endforeach
</div>

<script>
function informeBrApp() {
    const STORAGE_KEY = 'aurotrace_informe_br_prefs_v1';
    const defaultTitle = @json($defaultTitulo);

    const defaultSections = {
        kpis: true,
        graficos: true,
        anios: true,
        maquiladores: true,
        formas: true,
        productos: true,
        destruccion: true,
        detalle: true,
        firmas: true,
    };

    const defaultCols = {
        anio: true,
        op: true,
        forma: true,
        maquilador: true,
        tamano: false,
        unidades: true,
        rendimiento: true,
        lead_time: false,
        vencimiento: true,
        destruccion: true,
        ubicacion: true,
        estado: true,
    };

    let saved = null;
    try {
        const raw = localStorage.getItem(STORAGE_KEY);
        if (raw) saved = JSON.parse(raw);
    } catch (e) {}

    return {
        configOpen: false,
        exportMenuOpen: false,
        defaultTitle: defaultTitle,
        customTitle: (saved && typeof saved.customTitle === 'string') ? saved.customTitle : '',
        docCode: (saved && typeof saved.docCode === 'string') ? saved.docCode : 'INF-MAQ-BR-001',
        customNote: (saved && typeof saved.customNote === 'string') ? saved.customNote : '',
        printOrientation: (saved && saved.printOrientation === 'landscape') ? 'landscape' : 'portrait',
        productoSearch: '',
        detalleSearch: '',
        sections: Object.assign({}, defaultSections, (saved && saved.sections) ? saved.sections : {}),
        cols: Object.assign({}, defaultCols, (saved && saved.cols) ? saved.cols : {}),

        get printOrientationStyle() {
            const size = this.printOrientation === 'landscape' ? 'letter landscape' : 'letter portrait';
            const margin = this.printOrientation === 'landscape' ? '10mm' : '12mm';
            return `<style>@media print { @page { size: ${size}; margin: ${margin}; } }</style>`;
        },

        toggleOrientation() {
            this.printOrientation = this.printOrientation === 'landscape' ? 'portrait' : 'landscape';
            this.savePrefs();
        },

        savePrefs() {
            try {
                localStorage.setItem(STORAGE_KEY, JSON.stringify({
                    customTitle: this.customTitle,
                    docCode: this.docCode,
                    customNote: this.customNote,
                    printOrientation: this.printOrientation,
                    sections: this.sections,
                    cols: this.cols,
                }));
            } catch (e) {}
        },

        applyPreset(preset) {
            if (preset === 'completo') {
                this.sections = { ...defaultSections };
                this.cols = { ...defaultCols, tamano: true, lead_time: true };
                this.printOrientation = 'landscape';
            } else if (preset === 'ejecutivo') {
                this.sections = {
                    kpis: true, graficos: true, anios: true, maquiladores: true,
                    formas: true, productos: true, destruccion: true, detalle: false, firmas: true,
                };
                this.printOrientation = 'portrait';
            } else if (preset === 'maquilador') {
                this.sections = {
                    kpis: true, graficos: false, anios: false, maquiladores: true,
                    formas: true, productos: true, destruccion: false, detalle: true, firmas: true,
                };
                this.cols = {
                    anio: true, op: true, forma: true, maquilador: false, tamano: true,
                    unidades: true, rendimiento: true, lead_time: true, vencimiento: false,
                    destruccion: false, ubicacion: false, estado: true,
                };
                this.printOrientation = 'landscape';
            } else if (preset === 'anual') {
                this.sections = {
                    kpis: true, graficos: true, anios: true, maquiladores: true,
                    formas: true, productos: false, destruccion: true, detalle: false, firmas: true,
                };
                this.printOrientation = 'portrait';
            }
            this.savePrefs();
        },

        resetPrefs() {
            this.customTitle = '';
            this.docCode = 'INF-MAQ-BR-001';
            this.customNote = '';
            this.printOrientation = 'portrait';
            this.sections = { ...defaultSections };
            this.cols = { ...defaultCols };
            try { localStorage.removeItem(STORAGE_KEY); } catch (e) {}
        },
    };
}
</script>
@endsection
