@extends('layouts.app')

@section('header_title', 'Producción — Dashboard & Diagrama de Gantt')

@section('content')
<div class="w-full space-y-6" x-data="produccionGanttApp()">

    <!-- Barra de Navegación Articulada del Módulo PRODUCCIÓN -->
    <div class="card-3d p-4 border border-slate-200/80 bg-white flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex items-center space-x-3">
            <div class="w-3 h-8 bg-gradient-to-b from-cyan-500 to-aurofarma rounded-full shadow-3d-cyan"></div>
            <div>
                <h1 class="font-display text-2xl font-black text-slate-800 tracking-tight">Centro de Control de Producción</h1>
                <p class="text-xs text-slate-500 font-medium">Planeación, Generación, Control de Órdenes y Trazabilidad Multi-Etapa por Maquila</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('produccion.dashboard') }}"
               class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-slate-900 text-cyan-300 shadow-sm flex items-center space-x-1.5">
                <i class="fas fa-chart-gantt"></i>
                <span>Dashboard</span>
            </a>
            <a href="{{ route('produccion.calendario') }}"
               class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-teal-50 text-teal-700 hover:bg-teal-100 border border-teal-200 transition-all flex items-center space-x-1.5">
                <i class="fas fa-calendar-days"></i>
                <span>Calendario</span>
            </a>
            <a href="{{ route('produccion.planeacion') }}"
               class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200 transition-all flex items-center space-x-1.5">
                <i class="fas fa-calendar-alt"></i>
                <span>Planeación</span>
                <span class="px-1.5 py-0.5 rounded-full bg-indigo-600 text-white text-[10px]">{{ $kpis['planeadas'] }}</span>
            </a>
            <a href="{{ route('produccion.generacion') }}"
               class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-sky-50 text-sky-700 hover:bg-sky-100 border border-sky-200 transition-all flex items-center space-x-1.5">
                <i class="fas fa-cogs"></i>
                <span>Generación</span>
                <span class="px-1.5 py-0.5 rounded-full bg-sky-600 text-white text-[10px]">{{ $kpis['por_generar'] }}</span>
            </a>
            <a href="{{ route('maquila.index') }}"
               class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-cyan-50 text-cyan-800 hover:bg-cyan-100 border border-cyan-200 transition-all flex items-center space-x-1.5">
                <i class="fas fa-industry"></i>
                <span>Control Órdenes</span>
                <span class="px-1.5 py-0.5 rounded-full bg-cyan-700 text-white text-[10px]">{{ $kpis['total_control_op'] }}</span>
            </a>
        </div>
    </div>

    <!-- Bloque 1: KPIs Globales de Producción (Filtrables por Año o Todo) -->
    <div class="space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2 px-1">
            <div class="flex items-center gap-2">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-500">
                    <i class="fas fa-chart-bar text-cyan-600 mr-1"></i>
                    Indicadores de Producción:
                </span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase {{ ($kpiYear ?? 'all') === 'all' ? 'bg-slate-900 text-cyan-300' : 'bg-cyan-100 text-cyan-900 border border-cyan-200' }}">
                    {{ ($kpiYear ?? 'all') === 'all' ? 'Todo el Histórico' : 'Año ' . $kpiYear }}
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <a href="{{ route('produccion.dashboard', ['kpi_year' => 'all']) }}"
                   class="px-2.5 py-1 rounded-lg text-[11px] font-black transition-all {{ ($kpiYear ?? 'all') === 'all' ? 'bg-slate-900 text-white shadow-sm' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-100' }}">
                    Todo
                </a>
                @foreach(($availableKpiYears ?? [now()->year]) as $yr)
                    <a href="{{ route('produccion.dashboard', ['kpi_year' => $yr]) }}"
                       class="px-2.5 py-1 rounded-lg text-[11px] font-mono font-black transition-all {{ (string)($kpiYear ?? 'all') === (string)$yr ? 'bg-cyan-600 text-white shadow-sm' : 'bg-white text-slate-600 border border-slate-200 hover:bg-cyan-50 hover:text-cyan-800' }}">
                        {{ $yr }}
                    </a>
                @endforeach
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-4 xl:grid-cols-8 gap-3.5">
        <a href="{{ route('produccion.planeacion') }}" class="card-3d p-4 bg-white border border-indigo-100 hover:border-indigo-300">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-black uppercase tracking-wider text-indigo-600">Planeadas</span>
                <span class="w-2.5 h-2.5 rounded-full bg-indigo-500"></span>
            </div>
            <p class="font-display text-2xl font-black text-slate-900">{{ $kpis['planeadas'] }}</p>
            <p class="text-[10px] text-slate-500 font-semibold mt-0.5">En Planeación</p>
        </a>

        <a href="{{ route('produccion.generacion') }}" class="card-3d p-4 bg-white border border-sky-100 hover:border-sky-300">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-black uppercase tracking-wider text-sky-600">Por Generar</span>
                <span class="w-2.5 h-2.5 rounded-full bg-sky-500"></span>
            </div>
            <p class="font-display text-2xl font-black text-slate-900">{{ $kpis['por_generar'] }}</p>
            <p class="text-[10px] text-slate-500 font-semibold mt-0.5">Listas para OP</p>
        </a>

        <a href="{{ route('maquila.index', ['estado' => 'creada']) }}" class="card-3d p-4 bg-white border border-slate-200 hover:border-slate-400">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-600">OP Creadas</span>
                <span class="w-2.5 h-2.5 rounded-full bg-slate-500"></span>
            </div>
            <p class="font-display text-2xl font-black text-slate-900">{{ $kpis['op_creada'] }}</p>
            <p class="text-[10px] text-slate-500 font-semibold mt-0.5">Por enviar a maquila</p>
        </a>

        <a href="{{ route('maquila.index', ['estado' => 'produccion']) }}" class="card-3d p-4 bg-white border border-amber-100 hover:border-amber-300">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-black uppercase tracking-wider text-amber-600">En Producción</span>
                <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
            </div>
            <p class="font-display text-2xl font-black text-slate-900">{{ $kpis['en_produccion'] }}</p>
            <p class="text-[10px] text-slate-500 font-semibold mt-0.5">En planta / maquila</p>
        </a>

        <a href="{{ route('maquila.index', ['estado' => 'br_pendiente']) }}" class="card-3d p-4 bg-white border border-purple-100 hover:border-purple-300">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-black uppercase tracking-wider text-purple-600">BR Pendiente</span>
                <span class="w-2.5 h-2.5 rounded-full bg-purple-500"></span>
            </div>
            <p class="font-display text-2xl font-black text-slate-900">{{ $kpis['br_pendiente'] }}</p>
            <p class="text-[10px] text-slate-500 font-semibold mt-0.5">OP terminada</p>
        </a>

        <a href="{{ route('maquila.index', ['estado' => 'revision']) }}" class="card-3d p-4 bg-white border border-cyan-100 hover:border-cyan-300">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-black uppercase tracking-wider text-cyan-600">Rev. DT / QA</span>
                <span class="w-2.5 h-2.5 rounded-full bg-cyan-500"></span>
            </div>
            <p class="font-display text-2xl font-black text-slate-900">{{ $kpis['br_dt'] + $kpis['br_qa'] }}</p>
            <p class="text-[10px] text-slate-500 font-semibold mt-0.5">DT: {{ $kpis['br_dt'] }} · QA: {{ $kpis['br_qa'] }}</p>
        </a>

        <a href="{{ route('maquila.index', ['estado' => 'cerrado']) }}" class="card-3d p-4 bg-white border border-emerald-100 hover:border-emerald-300">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-black uppercase tracking-wider text-emerald-600">BR Cerrados</span>
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
            </div>
            <p class="font-display text-2xl font-black text-slate-900">{{ $kpis['br_cerrado'] }}</p>
            <p class="text-[10px] text-slate-500 font-semibold mt-0.5">Abiertos: {{ $kpis['br_abierto'] }}</p>
        </a>

        <div class="card-3d p-4 bg-gradient-to-br from-slate-900 to-slate-800 text-white border border-slate-700">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-black uppercase tracking-wider text-cyan-300">Yield Prom.</span>
                <i class="fas fa-percentage text-cyan-400 text-xs"></i>
            </div>
            <p class="font-display text-2xl font-black text-white">{{ number_format($kpis['avg_yield'], 1) }}%</p>
            <p class="text-[10px] text-slate-400 font-semibold mt-0.5">Total órdenes: {{ $kpis['total_general'] }}</p>
        </div>
        </div>
    </div>

    <!-- Bloque 2: Diagrama de Gantt Multi-Etapa por Maquila → Producto (Lote + Presentaciones) -->
    <div class="card-3d border border-slate-200/80 bg-white overflow-hidden">
        <!-- Cabecera y Controles del Gantt -->
        <div class="p-5 border-b border-slate-100 space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="flex items-center space-x-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-cyan-500 to-aurofarma text-white flex items-center justify-center shadow-3d-cyan">
                        <i class="fas fa-stream text-lg"></i>
                    </div>
                    <div>
                        <h2 class="font-display text-lg font-black text-slate-900 tracking-tight">Diagrama de Gantt de Producción Multi-Etapa</h2>
                        <p class="text-xs text-slate-500">Agrupado por Maquila y Producto · Cada fecha conserva el color de su etapa para medir la duración real por fase</p>
                    </div>
                </div>

                <!-- Controles: Maquilador, Búsqueda y Ventana Temporal -->
                <div class="flex flex-wrap items-center gap-2.5">
                    <div class="relative">
                        <i class="fas fa-search absolute left-3 top-2.5 text-slate-400 text-xs"></i>
                        <input type="text" x-model="search" placeholder="Buscar producto, lote, OP..."
                               class="pl-8 pr-3 py-2 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-bold text-slate-700 w-52">
                    </div>

                    <select x-model="selectedMaquilador"
                            class="px-3 py-2 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-bold text-slate-700 bg-white">
                        <option value="">Todas las Maquilas</option>
                        @foreach($maquiladores as $maq)
                            <option value="{{ $maq->id }}">{{ $maq->nombre }}</option>
                        @endforeach
                    </select>

                    <div class="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-0.5">
                        <template x-for="opt in [{v:14, l:'14D'}, {v:30, l:'30D'}, {v:60, l:'60D'}, {v:90, l:'90D'}, {v:0, l:'Auto'}]" :key="opt.v">
                            <button type="button" @click="windowDays = opt.v"
                                    :class="windowDays === opt.v ? 'bg-slate-900 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-black transition-all"
                                    x-text="opt.l"></button>
                        </template>
                    </div>
                </div>
            </div>

            <!-- Filtro Interactivo por Estados (Activar / Quitar etapas para analizar tiempos) -->
            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-[10px] font-black uppercase tracking-wider text-slate-600 flex items-center">
                        <i class="fas fa-filter text-cyan-600 mr-1.5"></i>
                        Filtrar Etapas en el Gantt (clic para mostrar u ocultar estados y medir su duración):
                    </span>
                    <div class="flex items-center space-x-2">
                        <button type="button" @click="selectAllStages()"
                                class="px-2.5 py-1 rounded-lg text-[10px] font-black uppercase bg-white border border-slate-300 text-slate-700 hover:bg-slate-100">
                            Todas
                        </button>
                        <button type="button" @click="selectProductionStages()"
                                class="px-2.5 py-1 rounded-lg text-[10px] font-black uppercase bg-white border border-amber-300 text-amber-800 hover:bg-amber-50">
                            Solo Planeación → Producción
                        </button>
                        <button type="button" @click="selectBrStages()"
                                class="px-2.5 py-1 rounded-lg text-[10px] font-black uppercase bg-white border border-purple-300 text-purple-800 hover:bg-purple-50">
                            Solo Batch Records
                        </button>
                    </div>
                </div>

                <div class="flex flex-wrap gap-2">
                    <template x-for="(def, key) in stageDefs" :key="key">
                        <button type="button"
                                @click="toggleStage(key)"
                                :class="activeStages.includes(key) ? 'opacity-100 shadow-sm ring-1 ring-slate-300 bg-white' : 'opacity-40 bg-slate-100 line-through'"
                                class="inline-flex items-center px-2.5 py-1 rounded-xl text-[11px] font-bold text-slate-800 border border-slate-200 transition-all cursor-pointer">
                            <span class="w-2.5 h-2.5 rounded-full mr-1.5 flex-shrink-0" :style="'background-color:' + def.color"></span>
                            <span x-text="def.label"></span>
                            <span class="ml-1.5 text-[10px] font-mono text-slate-500" x-text="'(' + stageAvgDays(key) + 'd)'"></span>
                        </button>
                    </template>
                </div>
            </div>
        </div>

        <!-- Cuerpo del Diagrama de Gantt -->
        <div class="overflow-x-auto">
            <template x-if="groupedGantt().length === 0">
                <div class="p-12 text-center space-y-3">
                    <div class="w-14 h-14 mx-auto rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                        <i class="fas fa-chart-gantt text-2xl"></i>
                    </div>
                    <h3 class="font-display text-base font-black text-slate-800">Aún no hay órdenes nuevas registradas en el Diagrama de Gantt</h3>
                    <p class="text-xs text-slate-500 max-w-md mx-auto">
                        El Gantt registra automáticamente las fechas reales de cada etapa a partir de las nuevas órdenes creadas desde <strong>Planeación</strong> o <strong>Control Órdenes de Producción</strong>.
                    </p>
                    <div class="pt-2 flex items-center justify-center gap-3">
                        <a href="{{ route('produccion.planeacion') }}"
                           class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider text-white bg-gradient-to-r from-indigo-600 to-cyan-600 shadow-sm hover:opacity-95">
                            <i class="fas fa-plus mr-1.5"></i> Ir a Planeación
                        </a>
                        <a href="{{ route('maquila.create') }}"
                           class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-300">
                            Crear OP Directa
                        </a>
                    </div>
                </div>
            </template>

            <template x-if="groupedGantt().length > 0">
                <div class="min-w-[1050px]">
                    <!-- Encabezado de Fechas -->
                    <div class="grid grid-cols-12 bg-slate-900 text-white text-[10px] font-black uppercase tracking-wider border-b border-slate-800">
                        <div class="col-span-4 px-4 py-3 border-r border-slate-700 flex items-center justify-between">
                            <span>Maquila / Producto · Lote · Presentaciones</span>
                            <span class="text-cyan-300 font-mono" x-text="totalVisibleOrders() + ' órdenes'"></span>
                        </div>
                        <div class="col-span-7 relative px-2 py-2 flex items-center">
                            <div class="w-full flex justify-between text-[9px] font-mono text-slate-300">
                                <template x-for="(tick, idx) in timelineTicks()" :key="idx">
                                    <span x-text="tick.label"></span>
                                </template>
                            </div>
                        </div>
                        <div class="col-span-1 px-3 py-3 border-l border-slate-700 text-center text-cyan-300">
                            Días Filt.
                        </div>
                    </div>

                    <!-- Grupos por Maquilador -->
                    <template x-for="group in groupedGantt()" :key="group.maquilador">
                        <div class="border-b border-slate-200">
                            <!-- Cabecera de Maquilador -->
                            <div @click="toggleMaquiladorCollapse(group.maquilador)"
                                 class="px-4 py-2.5 bg-slate-100/90 hover:bg-slate-200/70 cursor-pointer flex items-center justify-between border-b border-slate-200">
                                <div class="flex items-center space-x-2.5">
                                    <i class="fas text-xs text-slate-500 transition-transform"
                                       :class="collapsedGroups.includes(group.maquilador) ? 'fa-chevron-right' : 'fa-chevron-down'"></i>
                                    <span class="w-7 h-7 rounded-lg bg-slate-900 text-cyan-300 flex items-center justify-center text-xs">
                                        <i class="fas fa-industry"></i>
                                    </span>
                                    <span class="font-display text-sm font-black text-slate-900 uppercase tracking-tight" x-text="group.maquilador"></span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-cyan-100 text-cyan-900 border border-cyan-200"
                                          x-text="group.orders.length + ' lote(s)'"></span>
                                </div>
                                <span class="text-[10px] font-bold text-slate-500">Clic para expandir / contraer</span>
                            </div>

                            <!-- Filas de Productos / Órdenes dentro de la Maquila -->
                            <div x-show="!collapsedGroups.includes(group.maquilador)">
                                <template x-for="order in group.orders" :key="order.id">
                                    <div class="grid grid-cols-12 items-center border-b border-slate-100 hover:bg-cyan-50/30 transition-colors">
                                        <!-- Info Producto, Lote y Presentaciones -->
                                        <div class="col-span-4 px-4 py-3 border-r border-slate-100 space-y-1.5">
                                            <div class="flex items-start justify-between gap-2">
                                                <a :href="order.url" class="text-xs font-black text-slate-900 hover:text-cyan-700 uppercase leading-tight" x-text="order.producto"></a>
                                                <span class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase flex-shrink-0 border"
                                                      :class="{
                                                          'bg-red-100 text-red-800 border-red-300': order.prioridad === 'CRITICA',
                                                          'bg-amber-100 text-amber-800 border-amber-300': order.prioridad === 'ALTA',
                                                          'bg-sky-100 text-sky-800 border-sky-300': order.prioridad === 'MEDIA',
                                                          'bg-slate-100 text-slate-700 border-slate-300': order.prioridad === 'BAJA'
                                                      }"
                                                      x-text="order.prioridad"></span>
                                            </div>
                                            <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-mono">
                                                <span class="px-1.5 py-0.5 rounded bg-slate-900 text-cyan-300 font-bold" x-text="'Lote: ' + order.lote"></span>
                                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-bold border border-slate-200" x-text="order.op"></span>
                                                <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 font-bold border border-emerald-200"
                                                      x-text="(order.tamano_lote || 0) + ' ' + order.unidad_medida"></span>
                                            </div>
                                            <!-- Presentaciones -->
                                            <div class="flex flex-wrap gap-1">
                                                <template x-for="(p, pi) in order.presentaciones" :key="pi">
                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-slate-50 border border-slate-200 text-[9px] font-semibold text-slate-600"
                                                          x-text="p.presentacion + ' (' + p.cantidad + ' ' + p.unidad + ')'"></span>
                                                </template>
                                            </div>
                                        </div>

                                        <!-- Carril de Línea de Tiempo Multi-Etapa -->
                                        <div class="col-span-7 px-2 py-3 relative h-14 flex items-center">
                                            <!-- Rejilla de fondo -->
                                            <div class="absolute inset-x-2 inset-y-1 flex justify-between pointer-events-none">
                                                <template x-for="(tick, idx) in timelineTicks()" :key="idx">
                                                    <div class="h-full border-l border-dashed border-slate-200"></div>
                                                </template>
                                            </div>

                                            <!-- Línea HOY -->
                                            <div x-show="todayPercent() >= 0 && todayPercent() <= 100"
                                                 :style="'left: calc(0.5rem + ' + todayPercent() + '% * 0.98)'"
                                                 class="absolute top-0 bottom-0 w-0.5 bg-red-500/70 z-10 pointer-events-none"
                                                 title="Hoy"></div>

                                            <!-- Segmentos de Etapa con su color histórico (orden estricto sin solapamiento) -->
                                            <div class="relative w-full h-7 bg-slate-100/70 rounded-lg overflow-hidden border border-slate-200/70">
                                                <template x-for="(seg, si) in layoutSegments(order)" :key="si">
                                                    <div :style="seg._style"
                                                         class="absolute top-0 bottom-0 flex items-center justify-center text-[9px] font-black text-white px-1 truncate cursor-pointer transition-opacity hover:opacity-90 border-r border-white/40"
                                                         :title="seg.label + ': ' + seg.start_date + ' → ' + (seg.is_active ? 'Actual' : seg.end_date) + ' (' + seg.days + ' día(s) / ' + seg.hours + 'h)'"
                                                         @click="selectedSegmentDetail = { order: order, segment: seg }">
                                                        <span class="truncate drop-shadow-sm" x-text="seg.days + 'd'"></span>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>

                                        <!-- Total días en etapas visibles -->
                                        <div class="col-span-1 px-3 py-3 border-l border-slate-100 text-center">
                                            <span class="inline-flex items-center justify-center px-2 py-1 rounded-lg bg-slate-900 text-white font-mono text-xs font-black"
                                                  x-text="orderVisibleDays(order) + 'd'"></span>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </template>
        </div>

        <!-- Barra de Detalle del Segmento Seleccionado -->
        <div x-show="selectedSegmentDetail" x-cloak class="px-5 py-3 bg-slate-900 text-white flex flex-wrap items-center justify-between gap-3 text-xs">
            <template x-if="selectedSegmentDetail">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="w-3 h-3 rounded-full" :style="'background-color:' + selectedSegmentDetail.segment.color"></span>
                    <strong x-text="selectedSegmentDetail.order.producto"></strong>
                    <span class="text-slate-400">|</span>
                    <span>Etapa: <strong class="text-cyan-300" x-text="selectedSegmentDetail.segment.label"></strong></span>
                    <span class="text-slate-400">|</span>
                    <span class="font-mono" x-text="selectedSegmentDetail.segment.start_date + ' → ' + (selectedSegmentDetail.segment.is_active ? 'En curso' : selectedSegmentDetail.segment.end_date)"></span>
                    <span class="text-slate-400">|</span>
                    <span class="px-2 py-0.5 rounded bg-cyan-500/20 text-cyan-300 font-mono font-black"
                          x-text="selectedSegmentDetail.segment.days + ' día(s) (' + selectedSegmentDetail.segment.hours + ' horas)'"></span>
                </div>
            </template>
            <button type="button" @click="selectedSegmentDetail = null" class="text-slate-400 hover:text-white text-xs font-bold">
                <i class="fas fa-times mr-1"></i> Cerrar
            </button>
        </div>
    </div>

    <!-- Bloque 3: Resúmenes Articulados (Planeación, Generación, Control OPs, Batch Records) -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

        <!-- 3.1 Resumen de Planeación -->
        <div class="card-3d p-5 bg-white border border-slate-200/80 flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center space-x-2.5">
                    <div class="w-9 h-9 rounded-xl bg-indigo-100 text-indigo-700 flex items-center justify-center">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div>
                        <h3 class="font-display text-base font-black text-slate-900">Resumen de Planeación</h3>
                        <p class="text-[11px] text-slate-500">
                            {{ $kpis['planeadas'] }} orden(es) · Volumen: <strong>{{ number_format($volumenPlaneadoKg, 2) }} KG</strong> · <strong>{{ number_format($volumenPlaneadoL, 2) }} L</strong>
                        </p>
                    </div>
                </div>
                <a href="{{ route('produccion.planeacion') }}" class="text-xs font-black text-indigo-600 hover:text-indigo-800 uppercase">
                    Ver todo <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>

            <div class="divide-y divide-slate-100">
                @forelse($resumenPlaneacion as $ord)
                    <div class="py-2.5 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs font-black text-slate-800 uppercase truncate">{{ $ord->producto_nombre }}</p>
                            <p class="text-[10px] text-slate-500 truncate">
                                {{ $ord->maquilador->nombre ?? 'Sin Maquila' }} · {{ number_format($ord->tamano_lote, 2) }} {{ $ord->unidad_medida }} · {{ $ord->items->count() }} pres.
                            </p>
                        </div>
                        <span class="px-2 py-0.5 rounded-lg text-[10px] font-black border {{ $ord->prioridad_badge_class }}">
                            {{ strtoupper($ord->prioridad ?? 'MEDIA') }}
                        </span>
                    </div>
                @empty
                    <p class="py-6 text-center text-xs text-slate-400 font-medium">Sin órdenes pendientes en Planeación.</p>
                @endforelse
            </div>
        </div>

        <!-- 3.2 Resumen de Generación -->
        <div class="card-3d p-5 bg-white border border-slate-200/80 flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center space-x-2.5">
                    <div class="w-9 h-9 rounded-xl bg-sky-100 text-sky-700 flex items-center justify-center">
                        <i class="fas fa-cogs"></i>
                    </div>
                    <div>
                        <h3 class="font-display text-base font-black text-slate-900">Resumen de Generación</h3>
                        <p class="text-[11px] text-slate-500">{{ $kpis['por_generar'] }} orden(es) listas con visto bueno para emitir OP</p>
                    </div>
                </div>
                <a href="{{ route('produccion.generacion') }}" class="text-xs font-black text-sky-600 hover:text-sky-800 uppercase">
                    Ir a Generar <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>

            <div class="divide-y divide-slate-100">
                @forelse($resumenGeneracion as $ord)
                    <div class="py-2.5 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs font-black text-slate-800 uppercase truncate">{{ $ord->producto_nombre }}</p>
                            <p class="text-[10px] text-slate-500 truncate">
                                {{ $ord->maquilador->nombre ?? 'Sin Maquila' }} · {{ number_format($ord->tamano_lote, 2) }} {{ $ord->unidad_medida }} · Vigencia {{ $ord->vigencia_meses }}m
                            </p>
                        </div>
                        <a href="{{ route('produccion.generacion') }}"
                           class="px-2.5 py-1 rounded-lg text-[10px] font-black uppercase bg-sky-600 text-white hover:bg-sky-700 flex-shrink-0">
                            Generar OP
                        </a>
                    </div>
                @empty
                    <p class="py-6 text-center text-xs text-slate-400 font-medium">No hay órdenes esperando emisión en Generación.</p>
                @endforelse
            </div>
        </div>

        <!-- 3.3 Resumen de Control Órdenes de Producción (Maquilas) -->
        <div class="card-3d p-5 bg-white border border-slate-200/80 flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center space-x-2.5">
                    <div class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center">
                        <i class="fas fa-industry"></i>
                    </div>
                    <div>
                        <h3 class="font-display text-base font-black text-slate-900">Control Órdenes de Producción</h3>
                        <p class="text-[11px] text-slate-500">{{ $kpis['op_creada'] }} creadas · {{ $kpis['en_produccion'] }} en producción activa</p>
                    </div>
                </div>
                <a href="{{ route('maquila.index') }}" class="text-xs font-black text-cyan-700 hover:text-cyan-900 uppercase">
                    Ver Control <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>

            <div class="divide-y divide-slate-100">
                @forelse($resumenControlOp as $ord)
                    <a href="{{ route('maquila.show', $ord->id) }}" class="py-2.5 flex items-center justify-between gap-3 hover:bg-slate-50 rounded-lg px-1">
                        <div class="min-w-0">
                            <p class="text-xs font-black text-slate-800 uppercase truncate">{{ $ord->producto_nombre }}</p>
                            <p class="text-[10px] text-slate-500 font-mono truncate">
                                {{ $ord->op }} · Lote {{ $ord->lote }} · {{ $ord->maquilador->nombre ?? 'Sin Maquila' }}
                            </p>
                        </div>
                        <span class="px-2 py-0.5 rounded-lg text-[10px] font-black border flex-shrink-0 {{ $ord->estado_badge_class }}">
                            {{ $ord->estado_label }}
                        </span>
                    </a>
                @empty
                    <p class="py-6 text-center text-xs text-slate-400 font-medium">Sin órdenes activas en producción.</p>
                @endforelse
            </div>
        </div>

        <!-- 3.4 Resumen de Batch Records -->
        <div class="card-3d p-5 bg-white border border-slate-200/80 flex flex-col justify-between space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center space-x-2.5">
                    <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center">
                        <i class="fas fa-file-medical-alt"></i>
                    </div>
                    <div>
                        <h3 class="font-display text-base font-black text-slate-900">Resumen de Batch Records</h3>
                        <p class="text-[11px] text-slate-500">
                            Pend: {{ $kpis['br_pendiente'] }} · Rev: {{ $kpis['br_dt'] + $kpis['br_qa'] }} · Cerrados: {{ $kpis['br_cerrado'] }} · Destrucción: {{ $kpis['para_destruccion'] }}
                        </p>
                    </div>
                </div>
                <a href="{{ route('maquila.informe_br') }}" class="text-xs font-black text-emerald-700 hover:text-emerald-900 uppercase">
                    Informe BR <i class="fas fa-arrow-right ml-1"></i>
                </a>
            </div>

            <div class="divide-y divide-slate-100">
                @forelse($resumenBatchRecords as $ord)
                    <a href="{{ route('maquila.show', $ord->id) }}" class="py-2.5 flex items-center justify-between gap-3 hover:bg-slate-50 rounded-lg px-1">
                        <div class="min-w-0">
                            <p class="text-xs font-black text-slate-800 uppercase truncate">{{ $ord->producto_nombre }}</p>
                            <p class="text-[10px] text-slate-500 font-mono truncate">
                                Lote {{ $ord->lote }} · {{ $ord->posicion_archivo_fisico ?: 'Sin ubicación 3D' }}
                            </p>
                        </div>
                        <span class="px-2 py-0.5 rounded-lg text-[10px] font-black border flex-shrink-0 {{ $ord->estado_badge_class }}">
                            {{ $ord->estado_label }}
                        </span>
                    </a>
                @empty
                    <p class="py-6 text-center text-xs text-slate-400 font-medium">Sin expedientes de Batch Records registrados.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>

<script>
function produccionGanttApp() {
    const rawOrders = @json($ganttData);
    const stageDefs = @json($stageDefs);
    const allStageKeys = Object.keys(stageDefs);

    return {
        orders: rawOrders,
        stageDefs: stageDefs,
        activeStages: [...allStageKeys],
        search: '',
        selectedMaquilador: '',
        windowDays: 0,
        collapsedGroups: [],
        selectedSegmentDetail: null,

        toggleStage(key) {
            if (this.activeStages.includes(key)) {
                this.activeStages = this.activeStages.filter(k => k !== key);
            } else {
                this.activeStages.push(key);
            }
        },

        selectAllStages() {
            this.activeStages = [...allStageKeys];
        },

        selectProductionStages() {
            this.activeStages = ['PLANEADA', 'POR GENERAR', 'OP CREADA', 'OP EN PRODUCCION'];
        },

        selectBrStages() {
            this.activeStages = ['OP TERMINADA - BR PENDIENTE', 'BR REVISION DT', 'BR REVISION CALIDAD', 'BR CERRADO', 'BR ABIERTO', 'BR DESTRUIDO'];
        },

        toggleMaquiladorCollapse(name) {
            if (this.collapsedGroups.includes(name)) {
                this.collapsedGroups = this.collapsedGroups.filter(n => n !== name);
            } else {
                this.collapsedGroups.push(name);
            }
        },

        visibleSegments(order) {
            return (order.segments || []).filter(s => this.activeStages.includes(s.stage));
        },

        orderVisibleDays(order) {
            return this.visibleSegments(order).reduce((sum, s) => sum + (s.days || 0), 0);
        },

        stageAvgDays(stageKey) {
            let total = 0;
            let count = 0;
            for (const o of this.orders) {
                for (const s of (o.segments || [])) {
                    if (s.stage === stageKey) {
                        total += (s.days || 0);
                        count++;
                    }
                }
            }
            if (count === 0) return '0';
            return (total / count).toFixed(1).replace(/\.0$/, '');
        },

        filteredOrders() {
            const q = this.search.trim().toLowerCase();
            return this.orders.filter(o => {
                if (this.selectedMaquilador && String(o.maquilador_id) !== String(this.selectedMaquilador)) {
                    return false;
                }
                if (this.visibleSegments(o).length === 0) {
                    return false;
                }
                if (q) {
                    const haystack = [
                        o.maquilador,
                        o.producto,
                        o.lote,
                        o.op,
                        o.odm || '',
                        ...(o.presentaciones || []).map(p => `${p.codigo_item} ${p.presentacion}`)
                    ].join(' ').toLowerCase();
                    if (!haystack.includes(q)) return false;
                }
                return true;
            });
        },

        totalVisibleOrders() {
            return this.filteredOrders().length;
        },

        groupedGantt() {
            const groups = {};
            for (const o of this.filteredOrders()) {
                const key = o.maquilador || 'Sin Maquilador';
                if (!groups[key]) {
                    groups[key] = { maquilador: key, orders: [] };
                }
                groups[key].orders.push(o);
            }
            return Object.values(groups).sort((a, b) => a.maquilador.localeCompare(b.maquilador));
        },

        dateRange() {
            const nowMs = Date.now();
            const dayMs = 86400000;
            const list = this.filteredOrders();

            if (this.windowDays > 0) {
                const endMs = nowMs + (2 * dayMs);
                const startMs = endMs - (this.windowDays * dayMs);
                return { startMs, endMs };
            }

            let minMs = null;
            let maxMs = nowMs + (2 * dayMs);
            for (const o of list) {
                for (const s of this.visibleSegments(o)) {
                    const sMs = new Date(s.start_iso).getTime();
                    const eMs = new Date(s.end_iso).getTime();
                    if (!isNaN(sMs) && (minMs === null || sMs < minMs)) minMs = sMs;
                    if (!isNaN(eMs) && eMs > maxMs) maxMs = eMs;
                }
            }
            if (minMs === null) {
                minMs = nowMs - (7 * dayMs);
            } else {
                minMs = minMs - (1 * dayMs);
            }
            if (maxMs - minMs < 3 * dayMs) {
                maxMs = minMs + (7 * dayMs);
            }
            return { startMs: minMs, endMs: maxMs };
        },

        timelineTicks() {
            const { startMs, endMs } = this.dateRange();
            const steps = 6;
            const ticks = [];
            for (let i = 0; i <= steps; i++) {
                const ms = startMs + ((endMs - startMs) * (i / steps));
                const d = new Date(ms);
                const label = d.toLocaleDateString('es-CO', { day: '2-digit', month: 'short' });
                ticks.push({ ms, label });
            }
            return ticks;
        },

        todayPercent() {
            const { startMs, endMs } = this.dateRange();
            const span = Math.max(1, endMs - startMs);
            return ((Date.now() - startMs) / span) * 100;
        },

        layoutSegments(order) {
            const segs = this.visibleSegments(order);
            const { startMs, endMs } = this.dateRange();
            const span = Math.max(1, endMs - startMs);
            const minWidth = 2.8;
            let cursorRight = 0;

            return segs.map((seg, idx) => {
                const sMs = new Date(seg.start_iso).getTime();
                const eMs = new Date(seg.end_iso).getTime();
                const rawLeft = ((Math.max(startMs, Math.min(endMs, sMs)) - startMs) / span) * 100;
                const rawRight = ((Math.max(startMs, Math.min(endMs, eMs)) - startMs) / span) * 100;

                const leftPct = idx === 0 ? rawLeft : Math.max(rawLeft, cursorRight);
                const naturalWidth = Math.max(0, rawRight - leftPct);
                const widthPct = Math.min(Math.max(0, 100 - leftPct), Math.max(minWidth, naturalWidth));
                cursorRight = leftPct + widthPct;

                return {
                    ...seg,
                    _style: `left:${leftPct.toFixed(2)}%; width:${widthPct.toFixed(2)}%; background-color:${seg.color};`
                };
            });
        }
    };
}
</script>
@endsection
