@extends('layouts.app')

@section('header_title', 'Centro de Monitoreo Ejecutivo')

@section('content')
<div class="w-full space-y-6">

    <!-- 1. HERO COMMAND BAR: Resumen Ejecutivo + Filtro de Año + Accesos Directos -->
    <div class="card-3d p-5 sm:p-6 bg-gradient-to-r from-slate-900 via-[#0A2540] to-slate-900 text-white border border-slate-800 relative overflow-hidden">
        <div class="absolute -top-16 -right-16 w-72 h-72 bg-cyan-500/15 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute -bottom-20 left-1/3 w-64 h-64 bg-blue-600/10 rounded-full blur-3xl pointer-events-none"></div>

        <div class="relative z-10 flex flex-col xl:flex-row xl:items-center justify-between gap-5">
            <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-widest bg-emerald-500/20 text-emerald-300 border border-emerald-400/30">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                        Operación en Vivo
                    </span>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-cyan-500/20 text-cyan-200 border border-cyan-400/30">
                        {{ $selectedYear === 'all' ? 'Histórico Completo' : 'Año ' . $selectedYear }}
                    </span>
                    <span class="text-[11px] font-mono text-slate-400">
                        {{ number_format($kpis['total_ordenes']) }} órdenes registradas
                    </span>
                </div>
                <h1 class="font-display text-2xl sm:text-3xl font-black tracking-tight text-white">
                    Centro de Monitoreo de Producción
                </h1>
                <p class="text-xs text-slate-300 max-w-2xl">
                    Visibilidad ejecutiva de Planeación, Generación, Órdenes en Maquiladores, Calendario Multi-Etapa, Batch Records y Cumplimiento BPM / 21 CFR Part 11.
                </p>
            </div>

            <!-- Filtro de Año + Accesos Directos -->
            <div class="flex flex-col items-start xl:items-end gap-3">
                <!-- Filtro de Año -->
                <div class="flex flex-wrap items-center gap-1 bg-slate-800/80 p-1 rounded-xl border border-slate-700/80">
                    <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 px-2">Período:</span>
                    <a href="{{ route('dashboard', ['year' => 'all']) }}"
                       class="px-2.5 py-1 rounded-lg text-[11px] font-black transition-all {{ $selectedYear === 'all' ? 'bg-cyan-500 text-slate-950 shadow-sm' : 'text-slate-300 hover:text-white hover:bg-slate-700' }}">
                        Todo
                    </a>
                    @foreach($availableYears as $yr)
                        <a href="{{ route('dashboard', ['year' => $yr]) }}"
                           class="px-2.5 py-1 rounded-lg text-[11px] font-mono font-black transition-all {{ (string)$selectedYear === (string)$yr ? 'bg-cyan-500 text-slate-950 shadow-sm' : 'text-slate-300 hover:text-white hover:bg-slate-700' }}">
                            {{ $yr }}
                        </a>
                    @endforeach
                </div>

                <!-- Accesos Directos a Módulos -->
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('produccion.dashboard') }}"
                       class="px-3 py-1.5 rounded-xl text-[11px] font-black uppercase tracking-wider bg-white/10 hover:bg-white/20 text-white border border-white/15 transition-all flex items-center gap-1.5">
                        <i class="fas fa-chart-gantt text-cyan-300"></i> Gantt
                    </a>
                    <a href="{{ route('produccion.calendario') }}"
                       class="px-3 py-1.5 rounded-xl text-[11px] font-black uppercase tracking-wider bg-teal-500/20 hover:bg-teal-500/30 text-teal-200 border border-teal-400/30 transition-all flex items-center gap-1.5">
                        <i class="fas fa-calendar-days text-teal-300"></i> Calendario
                    </a>
                    <a href="{{ route('produccion.planeacion') }}"
                       class="px-3 py-1.5 rounded-xl text-[11px] font-black uppercase tracking-wider bg-indigo-500/20 hover:bg-indigo-500/30 text-indigo-200 border border-indigo-400/30 transition-all flex items-center gap-1.5">
                        <i class="fas fa-calendar-plus text-indigo-300"></i> Planeación
                    </a>
                    <a href="{{ route('produccion.generacion') }}"
                       class="px-3 py-1.5 rounded-xl text-[11px] font-black uppercase tracking-wider bg-sky-500/20 hover:bg-sky-500/30 text-sky-200 border border-sky-400/30 transition-all flex items-center gap-1.5">
                        <i class="fas fa-cogs text-sky-300"></i> Generación
                    </a>
                    <a href="{{ route('maquila.index') }}"
                       class="px-3 py-1.5 rounded-xl text-[11px] font-black uppercase tracking-wider bg-gradient-to-r from-cyan-500 to-blue-600 hover:from-cyan-400 hover:to-blue-500 text-white shadow-sm transition-all flex items-center gap-1.5">
                        <i class="fas fa-industry"></i> Control Órdenes
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. TARJETAS KPI EJECUTIVAS (4 Pilares de Producción) -->
    @php
        $pipelinePre = $kpis['planeadas'] + $kpis['por_generar'];
        $prodActiva = $kpis['op_creada'] + $kpis['en_produccion'];
        $brGestion = $kpis['br_pendiente'] + $kpis['br_dt'] + $kpis['br_qa'] + $kpis['br_abierto'];
    @endphp
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">

        <!-- KPI 1: Pipeline Pre-Producción (Planeación + Generación) -->
        <a href="{{ route('produccion.planeacion') }}" class="card-3d p-5 bg-white border border-indigo-100 hover:border-indigo-300 relative overflow-hidden group block">
            <div class="absolute -right-6 -bottom-6 w-28 h-28 bg-indigo-500/10 rounded-full blur-2xl group-hover:scale-125 transition-transform"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-widest text-indigo-700 bg-indigo-50 border border-indigo-200 px-2.5 py-1 rounded-full">
                    Pre-Producción
                </span>
                <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-indigo-600 to-sky-500 text-white flex items-center justify-center shadow-md">
                    <i class="fas fa-calendar-alt text-lg"></i>
                </div>
            </div>
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Planeación & Generación</p>
            <div class="font-display text-3xl font-black text-slate-900 mt-1 flex items-baseline gap-2">
                {{ number_format($pipelinePre) }}
                <span class="text-xs font-extrabold text-indigo-600">órdenes</span>
            </div>
            <div class="mt-3 pt-3 border-t border-slate-100 flex items-center justify-between text-[11px]">
                <span class="font-semibold text-slate-600">
                    Plan: <strong class="text-indigo-700">{{ $kpis['planeadas'] }}</strong> · Gen: <strong class="text-sky-700">{{ $kpis['por_generar'] }}</strong>
                </span>
                @if($kpis['urgentes'] > 0)
                    <span class="px-2 py-0.5 rounded-full bg-red-50 text-red-700 border border-red-200 font-black text-[10px]">
                        {{ $kpis['urgentes'] }} urgentes
                    </span>
                @else
                    <span class="font-mono text-[10px] font-bold text-slate-500">
                        {{ number_format($kpis['total_kg_planeado'], 0) }} KG · {{ number_format($kpis['total_l_planeado'], 0) }} L
                    </span>
                @endif
            </div>
        </a>

        <!-- KPI 2: Producción Activa en Maquilas -->
        <a href="{{ route('maquila.index', ['estado' => 'produccion']) }}" class="card-3d p-5 bg-white border border-amber-100 hover:border-amber-300 relative overflow-hidden group block">
            <div class="absolute -right-6 -bottom-6 w-28 h-28 bg-amber-500/10 rounded-full blur-2xl group-hover:scale-125 transition-transform"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-widest text-amber-800 bg-amber-50 border border-amber-200 px-2.5 py-1 rounded-full">
                    En Planta / Maquila
                </span>
                <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-500 text-white flex items-center justify-center shadow-md">
                    <i class="fas fa-industry text-lg"></i>
                </div>
            </div>
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Órdenes en Producción</p>
            <div class="font-display text-3xl font-black text-slate-900 mt-1 flex items-baseline gap-2">
                {{ number_format($prodActiva) }}
                <span class="text-xs font-extrabold text-amber-600">OPs activas</span>
            </div>
            <div class="mt-3 pt-3 border-t border-slate-100 flex items-center justify-between text-[11px]">
                <span class="font-semibold text-slate-600">
                    Creadas: <strong class="text-slate-800">{{ $kpis['op_creada'] }}</strong> · En curso: <strong class="text-amber-700">{{ $kpis['en_produccion'] }}</strong>
                </span>
                <span class="font-bold text-slate-700">{{ $kpis['maquilas_activas'] }} maquila(s)</span>
            </div>
        </a>

        <!-- KPI 3: Batch Records en Gestión / Revisión -->
        <a href="{{ route('maquila.index', ['estado' => 'revision_qa']) }}" class="card-3d p-5 bg-white border border-cyan-100 hover:border-cyan-300 relative overflow-hidden group block">
            <div class="absolute -right-6 -bottom-6 w-28 h-28 bg-cyan-500/10 rounded-full blur-2xl group-hover:scale-125 transition-transform"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-widest text-cyan-800 bg-cyan-50 border border-cyan-200 px-2.5 py-1 rounded-full">
                    Expedientes BR
                </span>
                <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-[#005889] to-cyan-500 text-white flex items-center justify-center shadow-md">
                    <i class="fas fa-clipboard-check text-lg"></i>
                </div>
            </div>
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Batch Records en Revisión</p>
            <div class="font-display text-3xl font-black text-slate-900 mt-1 flex items-baseline gap-2">
                {{ number_format($brGestion) }}
                <span class="text-xs font-extrabold text-cyan-700">en trámite</span>
            </div>
            <div class="mt-3 pt-3 border-t border-slate-100 flex items-center justify-between text-[11px]">
                <span class="font-semibold text-slate-600">
                    Pend: <strong class="text-purple-700">{{ $kpis['br_pendiente'] }}</strong> · DT: <strong class="text-blue-700">{{ $kpis['br_dt'] }}</strong> · QA: <strong class="text-cyan-700">{{ $kpis['br_qa'] }}</strong>
                </span>
                @if($kpis['br_abierto'] > 0)
                    <span class="text-[10px] font-black text-red-600">{{ $kpis['br_abierto'] }} abierto(s)</span>
                @endif
            </div>
        </a>

        <!-- KPI 4: Cerrados & Cumplimiento BPM (Yield 90-110%) -->
        <a href="{{ route('maquila.index', ['estado' => 'cerrado']) }}" class="card-3d p-5 bg-white border border-emerald-100 hover:border-emerald-300 relative overflow-hidden group block">
            <div class="absolute -right-6 -bottom-6 w-28 h-28 bg-emerald-500/10 rounded-full blur-2xl group-hover:scale-125 transition-transform"></div>
            <div class="flex items-center justify-between mb-3">
                <span class="text-[10px] font-black uppercase tracking-widest text-emerald-800 bg-emerald-50 border border-emerald-200 px-2.5 py-1 rounded-full">
                    Cumplimiento BPM
                </span>
                <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-[#028838] to-emerald-400 text-white flex items-center justify-center shadow-md">
                    <i class="fas fa-check-double text-lg"></i>
                </div>
            </div>
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">BR Cerrados & Yield</p>
            <div class="font-display text-3xl font-black text-slate-900 mt-1 flex items-baseline gap-2">
                {{ number_format($kpis['br_cerrado']) }}
                <span class="text-xs font-extrabold text-emerald-600">
                    Yield {{ number_format($kpis['avg_yield'], 1) }}%
                </span>
            </div>
            <div class="mt-3 pt-3 border-t border-slate-100 flex items-center justify-between text-[11px]">
                <span class="font-semibold text-slate-600">
                    En rango 90–110%: <strong class="text-emerald-700">{{ number_format($kpis['yield_in_range_pct'], 1) }}%</strong>
                </span>
                <span class="text-[10px] font-bold text-slate-500">{{ $kpis['evaluated_yield_count'] }} eval.</span>
            </div>
        </a>
    </div>

    <!-- 3. ANALÍTICA VISUAL (Gráficos Interactivos Chart.js) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

        <!-- Gráfico 1: Evolución Mensual de Producción -->
        <div class="lg:col-span-8 card-3d p-5 bg-white border border-slate-200/80 flex flex-col">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                <div>
                    <h2 class="font-display text-base font-black text-slate-900 tracking-tight">
                        Evolución Mensual de Producción ({{ $monthlySeries['year'] }})
                    </h2>
                    <p class="text-xs text-slate-500">Órdenes registradas vs. Batch Records cerrados mes a mes</p>
                </div>
                <a href="{{ route('produccion.calendario', ['year' => $monthlySeries['year'], 'scale' => 'year']) }}"
                   class="px-3 py-1.5 rounded-xl text-[11px] font-black uppercase bg-slate-100 hover:bg-cyan-50 text-slate-700 hover:text-cyan-800 border border-slate-200 transition-all">
                    <i class="fas fa-calendar-days mr-1"></i> Ver en Calendario
                </a>
            </div>
            <div class="relative flex-1 min-h-[260px]">
                <canvas id="monthlyProductionChart"></canvas>
            </div>
        </div>

        <!-- Gráfico 2: Distribución del Pipeline por Etapa -->
        <div class="lg:col-span-4 card-3d p-5 bg-white border border-slate-200/80 flex flex-col">
            <div class="mb-3">
                <h2 class="font-display text-base font-black text-slate-900 tracking-tight">
                    Distribución por Etapa
                </h2>
                <p class="text-xs text-slate-500">Misma paleta oficial del Gantt y Calendario</p>
            </div>
            <div class="relative h-[190px] flex items-center justify-center">
                <canvas id="stageDistributionChart"></canvas>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-1.5 text-[11px]">
                @foreach($stageDistribution as $st)
                    <div class="flex items-center justify-between px-2 py-1 rounded-lg bg-slate-50 border border-slate-100">
                        <span class="flex items-center gap-1.5 truncate">
                            <span class="w-2.5 h-2.5 rounded-full flex-shrink-0" style="background-color: {{ $st['color'] }}"></span>
                            <span class="font-bold text-slate-700 truncate">{{ $st['label'] }}</span>
                        </span>
                        <span class="font-mono font-black text-slate-900 ml-1">{{ $st['count'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <!-- 4. INTELIGENCIA OPERATIVA: Carga por Maquilador + Alertas & Próximas Fechas Estimadas -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

        <!-- Carga Operativa por Maquilador -->
        <div class="lg:col-span-7 card-3d p-5 bg-white border border-slate-200/80">
            <div class="flex items-center justify-between mb-4">
                <div>
                    <h2 class="font-display text-base font-black text-slate-900 tracking-tight">
                        Carga Operativa por Maquilador
                    </h2>
                    <p class="text-xs text-slate-500">Top laboratorios maquiladores · Órdenes activas vs. cerradas y rendimiento promedio</p>
                </div>
                <a href="{{ route('maquila.informe_br') }}"
                   class="px-3 py-1.5 rounded-xl text-[11px] font-black uppercase bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 transition-all">
                    <i class="fas fa-chart-pie mr-1"></i> Informe BR
                </a>
            </div>

            <div class="space-y-3">
                @forelse($maquiladorStats as $ms)
                    @php
                        $actPct = $ms['total'] > 0 ? round(($ms['activas'] / $ms['total']) * 100) : 0;
                        $cerPct = 100 - $actPct;
                    @endphp
                    <a href="{{ $ms['id'] ? route('maquila.index', ['maquilador_id' => $ms['id']]) : route('maquila.index') }}"
                       class="block p-3 rounded-xl bg-slate-50/80 hover:bg-cyan-50/50 border border-slate-200/70 hover:border-cyan-300 transition-all">
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-6 h-6 rounded-lg bg-slate-900 text-cyan-300 flex items-center justify-center text-[10px] flex-shrink-0">
                                    <i class="fas fa-industry"></i>
                                </span>
                                <span class="text-xs font-black text-slate-800 uppercase truncate">{{ $ms['nombre'] }}</span>
                            </div>
                            <div class="flex items-center gap-2 flex-shrink-0 text-[11px] font-mono">
                                <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 font-bold" title="Órdenes activas">
                                    {{ $ms['activas'] }} act.
                                </span>
                                <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold" title="Órdenes cerradas">
                                    {{ $ms['cerradas'] }} cerr.
                                </span>
                                @if($ms['avg_yield'])
                                    <span class="px-2 py-0.5 rounded {{ ($ms['avg_yield'] >= 90 && $ms['avg_yield'] <= 110) ? 'bg-cyan-50 text-cyan-800 border-cyan-200' : 'bg-red-50 text-red-700 border-red-200' }} border font-black">
                                        {{ number_format($ms['avg_yield'], 1) }}%
                                    </span>
                                @endif
                            </div>
                        </div>
                        <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden flex">
                            <div class="h-full bg-amber-500" style="width: {{ round(($ms['activas'] / max(1, $ms['total'])) * $ms['pct_bar']) }}%"></div>
                            <div class="h-full bg-emerald-500" style="width: {{ round(($ms['cerradas'] / max(1, $ms['total'])) * $ms['pct_bar']) }}%"></div>
                        </div>
                    </a>
                @empty
                    <div class="py-10 text-center text-xs text-slate-400 font-semibold">
                        Sin órdenes registradas para el período seleccionado.
                    </div>
                @endforelse
            </div>
        </div>

        <!-- Centro de Alertas & Próximas Fechas Estimadas de Producción -->
        <div class="lg:col-span-5 space-y-5">

            <!-- Alertas Preventivas Compactas -->
            <div class="card-3d p-5 bg-white border border-slate-200/80">
                <h2 class="font-display text-base font-black text-slate-900 tracking-tight mb-3 flex items-center gap-2">
                    <i class="fas fa-bell text-amber-500"></i>
                    Alertas & Seguimiento Prioritario
                </h2>
                <div class="grid grid-cols-2 gap-2.5">
                    <a href="{{ route('produccion.planeacion', ['prioridad' => 'CRITICA']) }}"
                       class="p-3 rounded-xl border transition-all {{ $kpis['urgentes'] > 0 ? 'bg-red-50 border-red-200 hover:border-red-400' : 'bg-slate-50 border-slate-200' }}">
                        <p class="text-[10px] font-black uppercase text-red-700">Plan. Urgentes</p>
                        <p class="font-display text-2xl font-black text-slate-900 mt-0.5">{{ $kpis['urgentes'] }}</p>
                        <p class="text-[10px] text-slate-500">Prioridad Crítica / Alta</p>
                    </a>

                    <a href="{{ route('maquila.index', ['estado' => 'br_pendiente']) }}"
                       class="p-3 rounded-xl border transition-all {{ $kpis['br_pendiente'] > 0 ? 'bg-purple-50 border-purple-200 hover:border-purple-400' : 'bg-slate-50 border-slate-200' }}">
                        <p class="text-[10px] font-black uppercase text-purple-700">BR Pendientes</p>
                        <p class="font-display text-2xl font-black text-slate-900 mt-0.5">{{ $kpis['br_pendiente'] }}</p>
                        <p class="text-[10px] text-slate-500">Esperando llegada física</p>
                    </a>

                    <a href="{{ route('maquila.index', ['estado' => 'revision_qa']) }}"
                       class="p-3 rounded-xl border transition-all {{ ($kpis['br_dt'] + $kpis['br_qa']) > 0 ? 'bg-cyan-50 border-cyan-200 hover:border-cyan-400' : 'bg-slate-50 border-slate-200' }}">
                        <p class="text-[10px] font-black uppercase text-cyan-800">En Rev. DT / QA</p>
                        <p class="font-display text-2xl font-black text-slate-900 mt-0.5">{{ $kpis['br_dt'] + $kpis['br_qa'] }}</p>
                        <p class="text-[10px] text-slate-500">DT: {{ $kpis['br_dt'] }} · QA: {{ $kpis['br_qa'] }}</p>
                    </a>

                    <a href="{{ route('maquila.index', ['estado' => 'para_destruccion']) }}"
                       class="p-3 rounded-xl border transition-all {{ $kpis['para_destruccion'] > 0 ? 'bg-amber-50 border-amber-200 hover:border-amber-400' : 'bg-slate-50 border-slate-200' }}">
                        <p class="text-[10px] font-black uppercase text-amber-800">Destrucción ICA</p>
                        <p class="font-display text-2xl font-black text-slate-900 mt-0.5">{{ $kpis['para_destruccion'] }}</p>
                        <p class="text-[10px] text-slate-500">Retención cumplida</p>
                    </a>
                </div>
            </div>

            <!-- Próximas Fechas Estimadas de Producción -->
            <div class="card-3d p-5 bg-white border border-slate-200/80">
                <div class="flex items-center justify-between mb-3">
                    <h2 class="font-display text-sm font-black text-slate-900 uppercase tracking-wider flex items-center gap-1.5">
                        <i class="fas fa-calendar-check text-teal-600"></i>
                        Próximas Fechas Est. Producción
                    </h2>
                    <a href="{{ route('produccion.calendario') }}" class="text-[11px] font-black text-teal-700 hover:underline">
                        Ver Calendario →
                    </a>
                </div>

                <div class="space-y-2">
                    @forelse($upcomingEstimated as $up)
                        @php
                            $daysLeft = (int) \Carbon\Carbon::today()->diffInDays($up->fecha_estimada_produccion, false);
                            $badgeClass = $daysLeft < 0
                                ? 'bg-red-100 text-red-800 border-red-300'
                                : ($daysLeft <= 7 ? 'bg-amber-100 text-amber-800 border-amber-300' : 'bg-teal-50 text-teal-800 border-teal-200');
                        @endphp
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70 flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-xs font-black text-slate-800 uppercase truncate">{{ $up->producto_nombre }}</p>
                                <p class="text-[10px] text-slate-500 truncate">{{ $up->maquilador->nombre ?? 'Sin Maquilador' }} · {{ $up->estado }}</p>
                            </div>
                            <span class="px-2 py-1 rounded-lg text-[10px] font-mono font-black border flex-shrink-0 {{ $badgeClass }}">
                                {{ $up->fecha_estimada_produccion->format('Y-m-d') }}
                            </span>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400 text-center py-4">
                            Aún no hay órdenes activas con Fecha Estimada de Producción registrada en Planeación.
                        </p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <!-- 5. RADAR DE ÓRDENES ACTIVAS + BITÁCORA FORENSE 21 CFR PART 11 -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

        <!-- Radar de Órdenes Activas -->
        <div class="lg:col-span-8 card-3d border border-slate-200/80 bg-white overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h2 class="font-display text-base font-black text-slate-900 tracking-tight">
                        Radar de Órdenes Activas en Producción
                    </h2>
                    <p class="text-xs text-slate-500">Últimas órdenes en curso desde Planeación hasta Revisión QA</p>
                </div>
                <a href="{{ route('maquila.index') }}" class="text-xs font-black text-cyan-700 hover:underline">
                    Ver todas →
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-left text-xs">
                    <thead class="bg-slate-900 text-white text-[10px] font-black uppercase tracking-wider">
                        <tr>
                            <th class="px-4 py-3">Producto / Lote</th>
                            <th class="px-4 py-3">Maquilador</th>
                            <th class="px-4 py-3">Etapa Actual</th>
                            <th class="px-4 py-3">Tam. Lote</th>
                            <th class="px-4 py-3 text-right">Ir</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        @forelse($activeOrders as $ord)
                            @php
                                $canon = \App\Models\MaquilaOrderStageLog::canonicalStage($ord->estado);
                                $sDef = $stageDefs[$canon] ?? ['label' => $ord->estado, 'color' => '#64748B'];
                                $targetUrl = $canon === 'PLANEADA'
                                    ? route('produccion.planeacion')
                                    : ($canon === 'POR GENERAR' ? route('produccion.generacion') : route('maquila.show', $ord->id));
                            @endphp
                            <tr class="hover:bg-cyan-50/30 transition-colors">
                                <td class="px-4 py-3">
                                    <p class="font-black text-slate-900 uppercase leading-tight">{{ $ord->producto_nombre ?: 'Sin nombre' }}</p>
                                    <div class="mt-0.5 flex items-center gap-1.5 text-[10px] font-mono text-slate-500">
                                        <span>Lote: <strong class="text-slate-700">{{ $ord->lote ?: 'Pendiente' }}</strong></span>
                                        @if($ord->op)
                                            <span>· {{ $ord->op }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3 font-bold text-slate-700">
                                    {{ $ord->maquilador->nombre ?? 'Sin Maquilador' }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[10px] font-black uppercase text-white shadow-xs"
                                          style="background-color: {{ $sDef['color'] }}">
                                        {{ $sDef['label'] }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap font-mono font-bold text-slate-700">
                                    {{ $ord->tamano_lote ? number_format((float)$ord->tamano_lote, 1) . ' ' . ($ord->unidad_medida ?: 'KG') : '—' }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-right">
                                    <a href="{{ $targetUrl }}"
                                       class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-900 text-slate-700 hover:text-cyan-300 text-[10px] font-black uppercase transition-colors">
                                        Abrir →
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-10 text-center text-slate-400 font-semibold">
                                    No hay órdenes activas en este momento.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Bitácora Forense 21 CFR Part 11 -->
        <div class="lg:col-span-4 card-3d border border-slate-200/80 bg-white overflow-hidden flex flex-col">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h2 class="font-display text-base font-black text-slate-900 tracking-tight">
                        Bitácora 21 CFR Part 11
                    </h2>
                    <p class="text-xs text-slate-500">Últimos eventos auditados</p>
                </div>
                <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[9px] font-black uppercase">
                    Inmutable
                </span>
            </div>

            <div class="p-4 space-y-3 flex-1 overflow-y-auto max-h-[420px]">
                @forelse($auditLogs as $log)
                    <div class="flex items-start gap-2.5 pb-3 border-b border-slate-100 last:border-b-0 last:pb-0">
                        <div class="w-7 h-7 rounded-lg bg-slate-900 text-cyan-300 flex items-center justify-center text-[10px] font-black flex-shrink-0 mt-0.5">
                            {{ strtoupper(substr($log->user->name ?? 'SY', 0, 2)) }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[10px] font-black uppercase text-cyan-800 truncate">
                                    {{ str_replace('_', ' ', $log->action ?? 'EVENTO') }}
                                </span>
                                <span class="text-[9px] font-mono text-slate-400 flex-shrink-0">
                                    {{ $log->created_at ? $log->created_at->diffForHumans() : '' }}
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-600 leading-snug mt-0.5 line-clamp-2">
                                {{ $log->reason ?: 'Registro de auditoría del sistema' }}
                            </p>
                            <p class="text-[10px] font-bold text-slate-400 mt-0.5">
                                {{ $log->user->name ?? 'Sistema' }}
                            </p>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-slate-400 text-center py-8">Sin eventos recientes en auditoría.</p>
                @endforelse
            </div>
        </div>
    </div>

</div>
@endsection

@push('scripts')
<script defer src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const monthlyData = @json($monthlySeries);
    const stageData = @json($stageDistribution);

    // 1. Gráfico de Evolución Mensual
    const ctxMonthly = document.getElementById('monthlyProductionChart');
    if (ctxMonthly && typeof Chart !== 'undefined') {
        new Chart(ctxMonthly, {
            type: 'bar',
            data: {
                labels: monthlyData.labels,
                datasets: [
                    {
                        label: 'Órdenes Registradas',
                        data: monthlyData.total,
                        backgroundColor: 'rgba(6, 182, 212, 0.85)',
                        hoverBackgroundColor: 'rgba(0, 88, 137, 0.95)',
                        borderRadius: 6,
                        maxBarThickness: 28,
                    },
                    {
                        type: 'line',
                        label: 'BR Cerrados',
                        data: monthlyData.cerrados,
                        borderColor: '#10B981',
                        backgroundColor: 'rgba(16, 185, 129, 0.12)',
                        borderWidth: 2.5,
                        pointRadius: 3.5,
                        pointBackgroundColor: '#10B981',
                        tension: 0.35,
                        fill: true,
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        position: 'top',
                        align: 'end',
                        labels: { boxWidth: 10, usePointStyle: true, font: { size: 11, weight: 'bold' } }
                    }
                },
                scales: {
                    x: { grid: { display: false }, ticks: { font: { size: 11, weight: 'bold' }, color: '#64748B' } },
                    y: { beginAtZero: true, ticks: { precision: 0, font: { size: 11 }, color: '#64748B' }, grid: { color: '#F1F5F9' } }
                }
            }
        });
    }

    // 2. Gráfico Donut de Distribución por Etapa
    const ctxStage = document.getElementById('stageDistributionChart');
    if (ctxStage && typeof Chart !== 'undefined') {
        const nonZero = stageData.filter(s => s.count > 0);
        const labels = nonZero.length > 0 ? nonZero.map(s => s.label) : ['Sin datos'];
        const counts = nonZero.length > 0 ? nonZero.map(s => s.count) : [1];
        const colors = nonZero.length > 0 ? nonZero.map(s => s.color) : ['#E2E8F0'];

        new Chart(ctxStage, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: counts,
                    backgroundColor: colors,
                    borderWidth: 2,
                    borderColor: '#FFFFFF',
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '66%',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => nonZero.length > 0 ? ` ${ctx.label}: ${ctx.parsed} orden(es)` : ' Sin órdenes en este período'
                        }
                    }
                }
            }
        });
    }
});
</script>
@endpush
