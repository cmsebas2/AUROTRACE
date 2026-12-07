@extends('layouts.app')

@section('header_title', 'Calendario de Producción')

@section('styles')
<style>
    /* Calendario de Producción a pantalla completa */
    .cal-scroll-container {
        scrollbar-width: thin;
        scrollbar-color: #94A3B8 #F1F5F9;
    }
    .cal-sticky-col {
        position: sticky;
        left: 0;
        z-index: 15;
    }
    .cal-sticky-header {
        position: sticky;
        top: 0;
        z-index: 25;
    }
    .cal-sticky-corner {
        position: sticky;
        top: 0;
        left: 0;
        z-index: 30;
    }
    .cal-pan-grab {
        cursor: grab;
    }
    .cal-pan-grabbing {
        cursor: grabbing;
        user-select: none;
    }
</style>
@endsection

@section('content')
<div class="w-full flex flex-col h-[calc(100vh-8.25rem)] min-h-[620px] gap-3" x-data="calendarioProduccionApp()" x-init="init()">

    <!-- Barra Superior Compacta: Zoom, Navegación Libre por Meses/Años y Filtros -->
    <div class="card-3d px-4 py-3 border border-slate-200/80 bg-white flex flex-col gap-2.5 flex-shrink-0">

        <!-- Fila 1: Navegación Temporal + Zoom (1M / 3M / 6M / 1A / Todo) + Filtros -->
        <div class="flex flex-wrap items-center justify-between gap-2.5">

            <!-- Izquierda: Navegación Libre + Zoom -->
            <div class="flex flex-wrap items-center gap-2">
                <!-- Paso Anterior / Rango Actual / Paso Siguiente -->
                <div class="inline-flex items-center rounded-xl bg-slate-900 text-white p-1 shadow-sm">
                    <button type="button" @click="stepPrev()" :disabled="scale === 'all'"
                            :class="scale === 'all' ? 'opacity-30 cursor-not-allowed' : 'hover:bg-slate-700'"
                            title="Retroceder período"
                            class="w-8 h-8 rounded-lg flex items-center justify-center transition-colors">
                        <i class="fas fa-chevron-left text-xs"></i>
                    </button>

                    <div class="px-3 min-w-[175px] text-center select-none">
                        <span class="font-display text-sm font-black uppercase tracking-wide text-white" x-text="rangeTitle()"></span>
                    </div>

                    <button type="button" @click="stepNext()" :disabled="scale === 'all'"
                            :class="scale === 'all' ? 'opacity-30 cursor-not-allowed' : 'hover:bg-slate-700'"
                            title="Avanzar período"
                            class="w-8 h-8 rounded-lg flex items-center justify-center transition-colors">
                        <i class="fas fa-chevron-right text-xs"></i>
                    </button>
                </div>

                <!-- Controles de Zoom (- / + y Escalas 1M, 3M, 6M, 1A, Todo) -->
                <div class="inline-flex items-center rounded-xl border border-slate-200 bg-slate-100 p-0.5 gap-0.5">
                    <button type="button" @click="zoomIn()" :disabled="scale === 'month'"
                            :class="scale === 'month' ? 'opacity-35 cursor-not-allowed' : 'hover:bg-white text-slate-700'"
                            class="w-7 h-7 rounded-lg flex items-center justify-center transition-colors"
                            title="Ampliar (Zoom +)">
                        <i class="fas fa-search-plus text-[11px]"></i>
                    </button>

                    <template x-for="sc in scaleOptions" :key="sc.key">
                        <button type="button" @click="setScale(sc.key)"
                                :class="scale === sc.key ? 'bg-slate-900 text-cyan-300 shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white/70'"
                                class="px-2 py-1 rounded-lg text-[11px] font-black transition-all"
                                :title="sc.title"
                                x-text="sc.label"></button>
                    </template>

                    <button type="button" @click="zoomOut()" :disabled="scale === 'all'"
                            :class="scale === 'all' ? 'opacity-35 cursor-not-allowed' : 'hover:bg-white text-slate-700'"
                            class="w-7 h-7 rounded-lg flex items-center justify-center transition-colors"
                            title="Reducir (Zoom -)">
                        <i class="fas fa-search-minus text-[11px]"></i>
                    </button>
                </div>

                <!-- Selector de Año -->
                <div class="inline-flex items-center rounded-xl border border-slate-200 bg-slate-50 p-0.5">
                    <button type="button" @click="goTo(year - 1, month)" title="Año anterior"
                            class="w-7 h-7 rounded-lg text-slate-600 hover:bg-white hover:text-slate-900 flex items-center justify-center transition-colors">
                        <i class="fas fa-angles-left text-[10px]"></i>
                    </button>
                    <select :value="year" @change="goTo(parseInt($event.target.value, 10), month)"
                            class="px-2 py-1 bg-transparent text-xs font-black text-slate-800 focus:outline-none cursor-pointer">
                        <template x-for="y in yearOptions()" :key="y">
                            <option :value="y" x-text="y" :selected="y === year"></option>
                        </template>
                    </select>
                    <button type="button" @click="goTo(year + 1, month)" title="Año siguiente"
                            class="w-7 h-7 rounded-lg text-slate-600 hover:bg-white hover:text-slate-900 flex items-center justify-center transition-colors">
                        <i class="fas fa-angles-right text-[10px]"></i>
                    </button>
                </div>

                <!-- Botón Mes Actual -->
                <button type="button" @click="goCurrentMonth()"
                        class="px-3 py-1.5 rounded-xl text-xs font-black uppercase tracking-wider bg-cyan-50 text-cyan-800 hover:bg-cyan-100 border border-cyan-200 transition-all">
                    Mes Actual
                </button>

                <!-- Indicador de Carga -->
                <span x-show="loading" x-cloak class="inline-flex items-center text-xs font-bold text-cyan-700 ml-1">
                    <i class="fas fa-circle-notch fa-spin mr-1.5"></i> Cargando...
                </span>
            </div>

            <!-- Derecha: Buscador + Maquilador + Modo + Etapas -->
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative">
                    <i class="fas fa-search absolute left-2.5 top-2.5 text-slate-400 text-[11px]"></i>
                    <input type="text" x-model="search" placeholder="Buscar producto, lote, OP..."
                           class="pl-7 pr-2.5 py-1.5 rounded-xl border border-slate-200 focus:border-cyan-500 text-xs font-semibold text-slate-700 w-44 bg-slate-50/70 focus:bg-white transition-colors">
                </div>

                <select x-model="selectedMaquilador"
                        class="px-2.5 py-1.5 rounded-xl border border-slate-200 focus:border-cyan-500 text-xs font-bold text-slate-700 bg-slate-50/70 focus:bg-white">
                    <option value="">Todas las Maquilas</option>
                    @foreach($maquiladores as $maq)
                        <option value="{{ $maq->id }}">{{ $maq->nombre }}</option>
                    @endforeach
                </select>

                <!-- Modo: Todo el Histórico vs Solo Gantt -->
                <div class="inline-flex rounded-xl border border-slate-200 bg-slate-100 p-0.5">
                    <button type="button" @click="setMode('all')"
                            :class="mode === 'all' ? 'bg-slate-900 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-black transition-all">
                        Histórico
                    </button>
                    <button type="button" @click="setMode('gantt')"
                            :class="mode === 'gantt' ? 'bg-slate-900 text-cyan-300 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-black transition-all">
                        Solo Gantt
                    </button>
                </div>

                <button type="button" @click="toggleExpandAll()"
                        class="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 text-xs font-bold transition-all"
                        :title="allCollapsed() ? 'Expandir todas las maquilas' : 'Contraer todas las maquilas'">
                    <i class="fas" :class="allCollapsed() ? 'fa-expand-alt' : 'fa-compress-alt'"></i>
                </button>

                <button type="button" @click="showStageFilters = !showStageFilters"
                        :class="showStageFilters ? 'bg-slate-900 text-cyan-300 border-slate-900' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        class="px-2.5 py-1.5 rounded-xl border text-xs font-black transition-all flex items-center gap-1.5"
                        title="Mostrar u ocultar filtro de etapas">
                    <i class="fas fa-sliders-h text-[11px]"></i>
                    <span class="hidden xl:inline">Etapas</span>
                </button>
            </div>
        </div>

        <!-- Fila 2: Franja Rápida de los 12 Meses del Año Seleccionado -->
        <div class="grid grid-cols-6 sm:grid-cols-12 gap-1">
            <template x-for="(mLabel, idx) in monthShorts" :key="idx">
                <button type="button"
                        @click="selectMonthFromStrip(idx + 1)"
                        :class="{
                            'bg-slate-900 text-white shadow-sm ring-1 ring-cyan-400/50': isMonthInActiveWindow(idx + 1),
                            'bg-cyan-50/70 text-cyan-900 border border-cyan-200/80 hover:bg-cyan-100/80': !isMonthInActiveWindow(idx + 1) && (monthCounts[idx + 1] || 0) > 0,
                            'bg-slate-50 text-slate-400 border border-slate-100 hover:bg-slate-100 hover:text-slate-600': !isMonthInActiveWindow(idx + 1) && !(monthCounts[idx + 1] || 0)
                        }"
                        class="px-2 py-1 rounded-lg text-[11px] font-black transition-all flex items-center justify-between">
                    <span x-text="mLabel"></span>
                    <span class="text-[9px] font-mono px-1 rounded"
                          :class="isMonthInActiveWindow(idx + 1) ? 'bg-cyan-500/30 text-cyan-200' : ((monthCounts[idx + 1] || 0) > 0 ? 'bg-cyan-200/70 text-cyan-900' : 'text-slate-300')"
                          x-text="monthCounts[idx + 1] || 0"></span>
                </button>
            </template>
        </div>

        <!-- Fila 3: Filtro de Etapas + Leyenda de Fecha Estimada de Producción -->
        <div x-show="showStageFilters" x-cloak class="pt-2 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5">
                <template x-for="(def, key) in stageDefs" :key="key">
                    <button type="button"
                            @click="toggleStage(key)"
                            :class="activeStages.includes(key) ? 'opacity-100 bg-white ring-1 ring-slate-200 shadow-xs' : 'opacity-35 bg-slate-100 line-through'"
                            class="inline-flex items-center px-2 py-0.5 rounded-lg text-[10px] font-bold text-slate-800 border border-slate-200 transition-all cursor-pointer">
                        <span class="w-2 h-2 rounded-full mr-1.5 flex-shrink-0" :style="'background-color:' + def.color"></span>
                        <span x-text="def.label"></span>
                    </button>
                </template>
                <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-[10px] font-black text-teal-800 bg-teal-50 border border-teal-300 ml-1"
                      title="Hito marcado en el calendario con la Fecha Estimada de Producción digitada en Planeación">
                    <span class="w-2 h-2 rotate-45 bg-teal-600 mr-1.5 flex-shrink-0"></span>
                    Fecha Est. Producción
                </span>
            </div>
            <div class="flex items-center gap-1.5">
                <span class="hidden 2xl:inline text-[10px] font-bold text-slate-400 mr-1">
                    <i class="fas fa-sort-amount-down-alt mr-1"></i>Más antiguas arriba → recientes abajo
                </span>
                <button type="button" @click="selectAllStages()"
                        class="px-2 py-0.5 rounded-lg text-[10px] font-black uppercase bg-slate-100 hover:bg-slate-200 text-slate-700">
                    Todas
                </button>
                <button type="button" @click="selectProductionStages()"
                        class="px-2 py-0.5 rounded-lg text-[10px] font-black uppercase bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200">
                    Producción
                </button>
                <button type="button" @click="selectBrStages()"
                        class="px-2 py-0.5 rounded-lg text-[10px] font-black uppercase bg-purple-50 hover:bg-purple-100 text-purple-800 border border-purple-200">
                    Batch Records
                </button>
            </div>
        </div>
    </div>

    <!-- CALENDARIO GRANDE DE PRODUCCIÓN (Área Principal a Pantalla Completa con Pan/Arrastre Libre) -->
    <div class="card-3d border border-slate-200/80 bg-white flex-1 min-h-0 flex flex-col overflow-hidden">

        <div x-ref="scrollArea"
             @mousedown="startPan($event)"
             @mousemove="doPan($event)"
             @mouseup="endPan()"
             @mouseleave="endPan()"
             :class="isPanning ? 'cal-pan-grabbing' : 'cal-pan-grab'"
             class="flex-1 overflow-auto cal-scroll-container relative">

            <!-- Estado Vacío -->
            <template x-if="!loading && groupedCalendar().length === 0">
                <div class="h-full min-h-[380px] flex flex-col items-center justify-center p-10 text-center space-y-3">
                    <div class="w-16 h-16 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                        <i class="fas fa-calendar-xmark text-2xl"></i>
                    </div>
                    <h3 class="font-display text-lg font-black text-slate-800">
                        Sin producciones registradas en <span x-text="rangeTitle()"></span>
                    </h3>
                    <p class="text-xs text-slate-500 max-w-md">
                        Usa los controles de Zoom (1M, 3M, 6M, 1A, Todo), los meses o el selector de años para explorar el histórico completo.
                    </p>
                    <div class="flex items-center gap-2 pt-1">
                        <button type="button" @click="goCurrentMonth()"
                                class="px-3.5 py-2 rounded-xl text-xs font-black uppercase bg-slate-900 text-cyan-300 hover:bg-slate-800">
                            Ir al Mes Actual
                        </button>
                        <button type="button" x-show="scale !== 'year'" @click="setScale('year')"
                                class="px-3.5 py-2 rounded-xl text-xs font-black uppercase bg-cyan-50 text-cyan-800 border border-cyan-200 hover:bg-cyan-100">
                            Ver Año Completo
                        </button>
                    </div>
                </div>
            </template>

            <!-- Rejilla Multi-Escala (Maquila → Producto → Días / Meses / Años) -->
            <template x-if="groupedCalendar().length > 0">
                <div :style="'min-width:' + gridMinWidth() + 'px'" class="w-full">

                    <!-- Encabezado Fijo Temporal -->
                    <div class="flex bg-slate-900 text-white border-b border-slate-800 cal-sticky-header">
                        <!-- Esquina Fija Izquierda -->
                        <div class="w-[320px] flex-shrink-0 px-4 py-2.5 border-r border-slate-700 bg-slate-900 cal-sticky-corner flex items-center justify-between">
                            <div>
                                <span class="text-[10px] font-black uppercase tracking-wider text-cyan-300 block">Maquila / Producto</span>
                                <span class="text-[10px] text-slate-400 font-semibold" x-text="groupedCalendar().length + ' maquila(s) · ' + totalVisibleOrders() + ' orden(es)'"></span>
                            </div>
                            <span class="px-2 py-0.5 rounded-md bg-slate-800 border border-slate-700 font-mono text-[10px] font-black text-cyan-300"
                                  x-text="scaleBadgeLabel()"></span>
                        </div>

                        <!-- Columnas Temporales Dinámicas según Escala -->
                        <div class="flex-1 grid" :style="'grid-template-columns: repeat(' + timeColumns().length + ', minmax(' + colMinWidth() + 'px, 1fr))'">
                            <template x-for="(col, cIdx) in timeColumns()" :key="cIdx">
                                <div class="py-1.5 text-center border-r border-slate-800/80 select-none flex flex-col items-center justify-center"
                                     :class="{
                                         'bg-cyan-600 text-white ring-1 ring-inset ring-cyan-300': col.isCurrent,
                                         'bg-slate-800/90 text-slate-400': !col.isCurrent && col.isWeekend,
                                         'text-slate-200': !col.isCurrent && !col.isWeekend
                                     }"
                                     @dblclick="col.drillYear && col.drillMonth ? drillToMonth(col.drillYear, col.drillMonth) : null"
                                     :title="col.drillYear ? 'Doble clic para acercar a este mes' : ''">
                                    <span class="text-[9px] font-bold uppercase leading-none opacity-80" x-text="col.sub"></span>
                                    <span class="text-[11px] font-mono font-black leading-tight mt-0.5" x-text="col.main"></span>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Grupos por MAQUILA -->
                    <template x-for="maqGroup in groupedCalendar()" :key="maqGroup.maquilador">
                        <div class="border-b-2 border-slate-200">

                            <!-- Cabecera de MAQUILA -->
                            <div @click="toggleMaquila(maqGroup.maquilador)"
                                 class="flex items-stretch bg-slate-100 hover:bg-slate-200/70 cursor-pointer border-b border-slate-200 transition-colors">
                                <div class="w-[320px] flex-shrink-0 px-3.5 py-2 border-r border-slate-200 bg-slate-100 cal-sticky-col flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <i class="fas text-[10px] text-slate-500 w-3 text-center"
                                           :class="collapsedMaquilas.includes(maqGroup.maquilador) ? 'fa-chevron-right' : 'fa-chevron-down'"></i>
                                        <span class="w-6 h-6 rounded-lg bg-slate-900 text-cyan-300 flex items-center justify-center text-[10px] flex-shrink-0">
                                            <i class="fas fa-industry"></i>
                                        </span>
                                        <span class="font-display text-xs font-black text-slate-900 uppercase tracking-tight truncate"
                                              x-text="maqGroup.maquilador" :title="maqGroup.maquilador"></span>
                                    </div>
                                    <span class="px-2 py-0.5 rounded-full text-[9px] font-black bg-cyan-100 text-cyan-900 border border-cyan-200 flex-shrink-0"
                                          x-text="maqGroup.products.length + ' prod · ' + maqGroup.totalOrders + ' lot'"></span>
                                </div>
                                <div class="flex-1 px-3 py-2 flex items-center justify-end text-[10px] font-bold text-slate-400">
                                    <span x-text="collapsedMaquilas.includes(maqGroup.maquilador) ? 'Clic para expandir' : ''"></span>
                                </div>
                            </div>

                            <!-- PRODUCTOS dentro de la Maquila (ordenados por antigüedad) -->
                            <div x-show="!collapsedMaquilas.includes(maqGroup.maquilador)">
                                <template x-for="prodGroup in maqGroup.products" :key="maqGroup.maquilador + '::' + prodGroup.producto">
                                    <div class="border-b border-slate-100 last:border-b-0">

                                        <!-- Sub-cabecera de PRODUCTO (cuando tiene 2+ lotes) -->
                                        <template x-if="prodGroup.orders.length > 1">
                                            <div @click="toggleProduct(maqGroup.maquilador + '::' + prodGroup.producto)"
                                                 class="flex items-stretch bg-cyan-50/40 hover:bg-cyan-50/80 cursor-pointer border-b border-slate-100">
                                                <div class="w-[320px] flex-shrink-0 pl-8 pr-3 py-1.5 border-r border-slate-200/80 bg-cyan-50/40 cal-sticky-col flex items-center justify-between gap-2">
                                                    <div class="flex items-center gap-1.5 min-w-0">
                                                        <i class="fas text-[9px] text-cyan-700 w-3"
                                                           :class="collapsedProducts.includes(maqGroup.maquilador + '::' + prodGroup.producto) ? 'fa-chevron-right' : 'fa-chevron-down'"></i>
                                                        <span class="w-1.5 h-1.5 rounded-full bg-cyan-500 flex-shrink-0"></span>
                                                        <span class="text-[11px] font-black text-slate-800 uppercase truncate"
                                                              x-text="prodGroup.producto" :title="prodGroup.producto"></span>
                                                    </div>
                                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-mono font-black bg-white text-cyan-800 border border-cyan-200 flex-shrink-0"
                                                          x-text="prodGroup.orders.length + ' lotes'"></span>
                                                </div>
                                                <div class="flex-1"></div>
                                            </div>
                                        </template>

                                        <!-- Filas de Órdenes (más antiguas primero -> más recientes abajo) -->
                                        <div x-show="!collapsedProducts.includes(maqGroup.maquilador + '::' + prodGroup.producto)">
                                            <template x-for="order in prodGroup.orders" :key="order.id">
                                                <div class="flex items-stretch border-b border-slate-100/90 last:border-b-0 hover:bg-cyan-50/25 transition-colors group">

                                                    <!-- Columna Izquierda Fija: Producto + Lote / OP + Fecha Est. Producción -->
                                                    <div class="w-[320px] flex-shrink-0 py-2 pr-3 border-r border-slate-200/80 bg-white group-hover:bg-cyan-50/30 cal-sticky-col flex flex-col justify-center"
                                                         :class="prodGroup.orders.length > 1 ? 'pl-11' : 'pl-6'">
                                                        <div class="flex items-center justify-between gap-1.5">
                                                            <a :href="order.url"
                                                               class="text-[11px] font-black text-slate-800 hover:text-cyan-700 uppercase truncate leading-tight"
                                                               x-text="prodGroup.orders.length > 1 ? ('Lote ' + order.lote) : order.producto"
                                                               :title="order.producto + ' — Lote ' + order.lote"></a>
                                                            <span class="w-2 h-2 rounded-full flex-shrink-0"
                                                                  :style="'background-color:' + (stageDefs[order.estado_actual]?.color || '#64748B')"
                                                                  :title="order.estado_label"></span>
                                                        </div>
                                                        <div class="mt-1 flex flex-wrap items-center gap-1 text-[9px] font-mono">
                                                            <span x-show="prodGroup.orders.length === 1"
                                                                  class="px-1.5 py-0.5 rounded bg-slate-900 text-cyan-300 font-bold"
                                                                  x-text="'L: ' + order.lote"></span>
                                                            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-bold border border-slate-200"
                                                                  x-text="order.op"></span>
                                                            <span x-show="order.tamano_lote"
                                                                  class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 font-bold border border-emerald-200/80"
                                                                  x-text="order.tamano_lote + ' ' + order.unidad_medida"></span>
                                                            <span x-show="order.fecha_estimada_produccion"
                                                                  class="px-1.5 py-0.5 rounded bg-teal-50 text-teal-800 font-black border border-teal-300"
                                                                  :title="'Fecha Estimada de Producción: ' + order.fecha_estimada_produccion"
                                                                  x-text="'◆ Est: ' + order.fecha_estimada_produccion"></span>
                                                            <span x-show="order.has_stage_logs"
                                                                  class="px-1 py-0.5 rounded bg-cyan-50 text-cyan-700 font-black border border-cyan-200"
                                                                  title="Sincronizado con Gantt Multi-Etapa">GANTT</span>
                                                        </div>
                                                    </div>

                                                    <!-- Carril Temporal Dinámico -->
                                                    <div class="flex-1 relative min-h-[48px] flex items-center">
                                                        <!-- Rejilla de Columnas -->
                                                        <div class="absolute inset-0 grid pointer-events-none"
                                                             :style="'grid-template-columns: repeat(' + timeColumns().length + ', minmax(' + colMinWidth() + 'px, 1fr))'">
                                                            <template x-for="(col, cIdx) in timeColumns()" :key="cIdx">
                                                                <div class="h-full border-r border-slate-100"
                                                                     :class="{
                                                                         'bg-cyan-50/55 border-r-cyan-200/70': col.isCurrent,
                                                                         'bg-slate-50/80': !col.isCurrent && col.isWeekend
                                                                     }"></div>
                                                            </template>
                                                        </div>

                                                        <!-- Línea Vertical HOY -->
                                                        <div x-show="todayPercentInRange() !== null"
                                                             :style="'left:' + todayPercentInRange() + '%'"
                                                             class="absolute top-0 bottom-0 w-0.5 bg-red-500/80 z-10 pointer-events-none"></div>

                                                        <!-- Barras Multi-Etapa Sincronizadas con el Gantt -->
                                                        <div class="relative w-full h-7 z-[5]">
                                                            <template x-for="(seg, si) in layoutRangeSegments(order)" :key="si">
                                                                <div :style="seg._style"
                                                                     @click.stop="selectedDetail = { order: order, segment: seg }"
                                                                     :class="{
                                                                         'rounded-l-md': !seg.clippedLeft,
                                                                         'rounded-r-md': !seg.clippedRight,
                                                                         'ring-2 ring-slate-900 ring-offset-1 z-20': selectedDetail && selectedDetail.order.id === order.id && selectedDetail.segment.stage === seg.stage && selectedDetail.segment.start_date === seg.start_date
                                                                     }"
                                                                     class="absolute top-0.5 bottom-0.5 flex items-center justify-center text-[9px] font-black text-white px-1 cursor-pointer transition-all hover:brightness-110 shadow-xs border-r border-white/40 overflow-hidden"
                                                                     :title="order.producto + ' (Lote ' + order.lote + ')\n' + seg.label + ': ' + seg.start_date + ' → ' + (seg.is_active ? 'En curso' : seg.end_date) + ' (' + seg.days + ' día(s))' + (order.fecha_estimada_produccion ? '\nFecha Est. Producción: ' + order.fecha_estimada_produccion : '')">
                                                                    <span x-show="seg.clippedLeft" class="mr-0.5 opacity-80">◂</span>
                                                                    <span class="truncate drop-shadow-xs" x-text="seg.widthPct >= 11 ? (seg.shortLabel + ' · ' + seg.days + 'd') : (seg.widthPct >= 4.5 ? (seg.days + 'd') : '')"></span>
                                                                    <span x-show="seg.clippedRight" class="ml-0.5 opacity-80">▸</span>
                                                                </div>
                                                            </template>

                                                            <!-- Hito visual: Fecha Estimada de Producción -->
                                                            <template x-if="estimatedProdMarker(order) !== null">
                                                                <div :style="'left:' + estimatedProdMarker(order) + '%'"
                                                                     @click.stop="selectOrderEstimated(order)"
                                                                     class="absolute -top-1 -bottom-1 -translate-x-1/2 z-20 flex flex-col items-center justify-center cursor-pointer group/pin"
                                                                     :title="'Fecha Estimada de Producción: ' + order.fecha_estimada_produccion + ' (' + order.producto + ')'">
                                                                    <div class="w-3 h-3 rotate-45 bg-teal-600 border-2 border-white shadow-md group-hover/pin:scale-125 transition-transform"></div>
                                                                    <div class="w-0.5 flex-1 border-l-2 border-dashed border-teal-600/80"></div>
                                                                </div>
                                                            </template>
                                                        </div>
                                                    </div>

                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>

                </div>
            </template>
        </div>

        <!-- Barra Inferior de Detalle de Orden / Etapa Seleccionada -->
        <div x-show="selectedDetail" x-cloak
             class="px-4 py-2.5 bg-slate-900 text-white border-t border-slate-700 flex flex-wrap items-center justify-between gap-3 text-xs flex-shrink-0">
            <template x-if="selectedDetail">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                    <span class="w-3 h-3 rounded-full flex-shrink-0" :style="'background-color:' + selectedDetail.segment.color"></span>
                    <span class="font-display font-black uppercase text-white" x-text="selectedDetail.order.producto"></span>
                    <span class="px-1.5 py-0.5 rounded bg-slate-800 text-cyan-300 font-mono text-[10px] font-bold" x-text="'Lote: ' + selectedDetail.order.lote"></span>
                    <span class="px-1.5 py-0.5 rounded bg-slate-800 text-slate-300 font-mono text-[10px]" x-text="selectedDetail.order.op"></span>
                    <span class="text-slate-400">·</span>
                    <span class="text-slate-300 font-bold" x-text="selectedDetail.order.maquilador"></span>
                    <span class="text-slate-400">·</span>
                    <span>
                        Etapa: <strong class="text-cyan-300" x-text="selectedDetail.segment.label"></strong>
                    </span>
                    <span class="font-mono text-[11px] text-slate-200"
                          x-text="selectedDetail.segment.start_date + ' → ' + (selectedDetail.segment.is_active ? 'En curso' : selectedDetail.segment.end_date)"></span>
                    <span class="px-2 py-0.5 rounded bg-cyan-500/20 text-cyan-300 font-mono text-[10px] font-black"
                          x-text="selectedDetail.segment.days + ' día(s)'"></span>
                    <span x-show="selectedDetail.order.fecha_estimada_produccion"
                          class="px-2 py-0.5 rounded bg-teal-500/25 text-teal-200 border border-teal-400/40 font-mono text-[10px] font-black"
                          x-text="'◆ Est. Prod: ' + selectedDetail.order.fecha_estimada_produccion"></span>

                    <!-- Mini-resumen de todas las etapas de la orden -->
                    <div class="hidden 2xl:flex items-center gap-1 ml-2 pl-2 border-l border-slate-700">
                        <template x-for="(st, idx) in selectedDetail.order.segments" :key="idx">
                            <span class="px-1.5 py-0.5 rounded text-[9px] font-black text-white"
                                  :style="'background-color:' + st.color"
                                  :title="st.label + ': ' + st.start_date + ' → ' + st.end_date"
                                  x-text="(stageDefs[st.stage]?.short || st.stage) + ' ' + st.days + 'd'"></span>
                        </template>
                    </div>
                </div>
            </template>

            <div class="flex items-center gap-2 ml-auto">
                <a x-show="selectedDetail" :href="selectedDetail?.order?.url"
                   class="px-3 py-1 rounded-lg bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-black uppercase text-[10px] transition-colors">
                    Abrir Orden →
                </a>
                <button type="button" @click="selectedDetail = null"
                        class="w-7 h-7 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 flex items-center justify-center">
                    <i class="fas fa-times text-xs"></i>
                </button>
            </div>
        </div>
    </div>

</div>

<script>
function calendarioProduccionApp() {
    const initial = @json($initialPayload);
    const stageDefs = @json($stageDefs);
    const allStageKeys = Object.keys(stageDefs);
    const dataUrl = @json(route('produccion.calendario.data'));

    const MONTH_NAMES = [
        'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
        'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'
    ];
    const MONTH_SHORTS = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    const WEEKDAYS = ['D', 'L', 'M', 'X', 'J', 'V', 'S'];
    const SCALE_ORDER = ['month', 'quarter', 'half', 'year', 'all'];
    const SCALE_OPTIONS = [
        { key: 'month', label: '1M', title: 'Vista Mensual (por días)' },
        { key: 'quarter', label: '3M', title: 'Vista Trimestral (3 meses)' },
        { key: 'half', label: '6M', title: 'Vista Semestral (6 meses)' },
        { key: 'year', label: '1A', title: 'Vista Anual (12 meses)' },
        { key: 'all', label: 'Todo', title: 'Histórico Multi-Año completo' },
    ];

    const today = new Date();
    const todayYear = today.getFullYear();
    const todayMonth = today.getMonth() + 1;
    const todayDay = today.getDate();

    return {
        year: initial.year,
        month: initial.month,
        scale: initial.scale || 'month',
        rangeStart: initial.range_start,
        rangeEnd: initial.range_end,
        daysInMonth: initial.days_in_month,
        mode: initial.mode || 'all',
        availableYears: initial.available_years || [initial.year],
        monthCounts: initial.month_counts || {},
        orders: initial.orders || [],
        stageDefs: stageDefs,
        activeStages: [...allStageKeys],
        monthShorts: MONTH_SHORTS,
        scaleOptions: SCALE_OPTIONS,
        search: '',
        selectedMaquilador: '',
        collapsedMaquilas: [],
        collapsedProducts: [],
        showStageFilters: true,
        selectedDetail: null,
        loading: false,
        cache: {},

        // Drag-to-pan libre
        isPanning: false,
        panStartX: 0,
        panStartY: 0,
        panScrollLeft: 0,
        panScrollTop: 0,

        init() {
            this.cache[this.cacheKey(this.year, this.month, this.mode, this.scale)] = initial;
        },

        cacheKey(y, m, mode, scale) {
            return `${y}-${m}-${mode}-${scale}`;
        },

        monthName(m) {
            return MONTH_NAMES[m - 1] || '';
        },

        scaleBadgeLabel() {
            if (this.scale === 'month') return this.daysInMonth + ' días';
            if (this.scale === 'quarter') return '3 meses';
            if (this.scale === 'half') return '6 meses';
            if (this.scale === 'year') return '12 meses';
            return this.availableYears.length + ' año(s)';
        },

        rangeTitle() {
            if (this.scale === 'month') {
                return `${this.monthName(this.month)} ${this.year}`;
            }
            if (this.scale === 'year') {
                return `Año ${this.year}`;
            }
            if (this.scale === 'all') {
                const ys = this.availableYears;
                if (ys.length >= 2) return `${ys[0]} — ${ys[ys.length - 1]}`;
                return `Histórico ${this.year}`;
            }
            const s = this.parseYmdLocal(this.rangeStart);
            const e = this.parseYmdLocal(this.rangeEnd);
            if (!s || !e) return `${this.monthName(this.month)} ${this.year}`;
            const sLbl = `${MONTH_SHORTS[s.getMonth()]} ${s.getFullYear()}`;
            const eLbl = `${MONTH_SHORTS[e.getMonth()]} ${e.getFullYear()}`;
            return `${sLbl} — ${eLbl}`;
        },

        yearOptions() {
            const set = new Set(this.availableYears || []);
            set.add(this.year);
            set.add(todayYear);
            const sorted = Array.from(set).sort((a, b) => a - b);
            const minY = Math.min(sorted[0] || todayYear, this.year - 1);
            const maxY = Math.max(sorted[sorted.length - 1] || todayYear, todayYear + 1, this.year + 1);
            const out = [];
            for (let y = minY; y <= maxY; y++) {
                out.push(y);
            }
            return out;
        },

        async goTo(targetYear, targetMonth, targetMode = null, targetScale = null) {
            let y = targetYear;
            let m = targetMonth;
            while (m < 1) { m += 12; y--; }
            while (m > 12) { m -= 12; y++; }
            y = Math.max(2000, Math.min(2100, y));
            const nextMode = targetMode || this.mode;
            const nextScale = targetScale || this.scale;

            this.year = y;
            this.month = m;
            this.mode = nextMode;
            this.scale = nextScale;
            this.selectedDetail = null;

            const key = this.cacheKey(y, m, nextMode, nextScale);
            if (this.cache[key]) {
                this.applyPayload(this.cache[key]);
                this.syncUrl(y, m, nextMode, nextScale);
                return;
            }

            this.loading = true;
            try {
                const params = new URLSearchParams({
                    year: String(y),
                    month: String(m),
                    mode: nextMode,
                    scale: nextScale
                });
                const res = await fetch(`${dataUrl}?${params.toString()}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                });
                if (!res.ok) throw new Error('Error al cargar el calendario');
                const payload = await res.json();
                this.cache[key] = payload;
                this.applyPayload(payload);
                this.syncUrl(y, m, nextMode, nextScale);
            } catch (err) {
                console.error(err);
            } finally {
                this.loading = false;
            }
        },

        applyPayload(payload) {
            this.year = payload.year;
            this.month = payload.month;
            this.scale = payload.scale || this.scale;
            this.rangeStart = payload.range_start;
            this.rangeEnd = payload.range_end;
            this.daysInMonth = payload.days_in_month;
            this.availableYears = payload.available_years || this.availableYears;
            this.monthCounts = payload.month_counts || {};
            this.orders = payload.orders || [];
        },

        syncUrl(y, m, mode, scale) {
            try {
                const url = new URL(window.location.href);
                url.searchParams.set('year', String(y));
                url.searchParams.set('month', String(m));
                if (scale && scale !== 'month') {
                    url.searchParams.set('scale', scale);
                } else {
                    url.searchParams.delete('scale');
                }
                if (mode === 'gantt') {
                    url.searchParams.set('mode', 'gantt');
                } else {
                    url.searchParams.delete('mode');
                }
                window.history.replaceState({}, '', url.toString());
            } catch (e) {}
        },

        stepPrev() {
            if (this.scale === 'month') this.goTo(this.year, this.month - 1);
            else if (this.scale === 'quarter') this.goTo(this.year, this.month - 3);
            else if (this.scale === 'half') this.goTo(this.year, this.month - 6);
            else if (this.scale === 'year') this.goTo(this.year - 1, this.month);
        },

        stepNext() {
            if (this.scale === 'month') this.goTo(this.year, this.month + 1);
            else if (this.scale === 'quarter') this.goTo(this.year, this.month + 3);
            else if (this.scale === 'half') this.goTo(this.year, this.month + 6);
            else if (this.scale === 'year') this.goTo(this.year + 1, this.month);
        },

        setScale(newScale) {
            if (this.scale === newScale) return;
            this.goTo(this.year, this.month, this.mode, newScale);
        },

        zoomIn() {
            const idx = SCALE_ORDER.indexOf(this.scale);
            if (idx > 0) this.setScale(SCALE_ORDER[idx - 1]);
        },

        zoomOut() {
            const idx = SCALE_ORDER.indexOf(this.scale);
            if (idx >= 0 && idx < SCALE_ORDER.length - 1) this.setScale(SCALE_ORDER[idx + 1]);
        },

        goCurrentMonth() {
            this.goTo(todayYear, todayMonth, this.mode, 'month');
        },

        drillToMonth(y, m) {
            this.goTo(y, m, this.mode, 'month');
        },

        selectMonthFromStrip(m) {
            const targetScale = (this.scale === 'year' || this.scale === 'all') ? 'month' : this.scale;
            this.goTo(this.year, m, this.mode, targetScale);
        },

        isMonthInActiveWindow(m) {
            if (this.scale === 'year') return true;
            if (this.scale === 'all') return true;
            const s = this.parseYmdLocal(this.rangeStart);
            const e = this.parseYmdLocal(this.rangeEnd);
            if (!s || !e) return this.month === m;
            const mStart = new Date(this.year, m - 1, 1);
            const mEnd = new Date(this.year, m, 0);
            return mStart <= e && mEnd >= s;
        },

        setMode(newMode) {
            if (this.mode === newMode) return;
            this.goTo(this.year, this.month, newMode, this.scale);
        },

        // Drag-to-pan libre sobre el área del calendario
        startPan(e) {
            if (e.button !== 0) return;
            if (e.target.closest('a, button, input, select')) return;
            const el = this.$refs.scrollArea;
            if (!el) return;
            this.isPanning = true;
            this.panStartX = e.pageX - el.offsetLeft;
            this.panStartY = e.pageY - el.offsetTop;
            this.panScrollLeft = el.scrollLeft;
            this.panScrollTop = el.scrollTop;
        },

        doPan(e) {
            if (!this.isPanning) return;
            const el = this.$refs.scrollArea;
            if (!el) return;
            e.preventDefault();
            const x = e.pageX - el.offsetLeft;
            const y = e.pageY - el.offsetTop;
            el.scrollLeft = this.panScrollLeft - (x - this.panStartX);
            el.scrollTop = this.panScrollTop - (y - this.panStartY);
        },

        endPan() {
            this.isPanning = false;
        },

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

        toggleMaquila(name) {
            if (this.collapsedMaquilas.includes(name)) {
                this.collapsedMaquilas = this.collapsedMaquilas.filter(n => n !== name);
            } else {
                this.collapsedMaquilas.push(name);
            }
        },

        toggleProduct(key) {
            if (this.collapsedProducts.includes(key)) {
                this.collapsedProducts = this.collapsedProducts.filter(k => k !== key);
            } else {
                this.collapsedProducts.push(key);
            }
        },

        allCollapsed() {
            const groups = this.groupedCalendar();
            return groups.length > 0 && groups.every(g => this.collapsedMaquilas.includes(g.maquilador));
        },

        toggleExpandAll() {
            const groups = this.groupedCalendar();
            if (this.allCollapsed()) {
                this.collapsedMaquilas = [];
                this.collapsedProducts = [];
            } else {
                this.collapsedMaquilas = groups.map(g => g.maquilador);
            }
        },

        parseYmdLocal(ymd) {
            const parts = String(ymd || '').split('-').map(Number);
            if (parts.length !== 3 || parts.some(isNaN)) return null;
            return new Date(parts[0], parts[1] - 1, parts[2]);
        },

        rangeBounds() {
            const s = this.parseYmdLocal(this.rangeStart) || new Date(this.year, this.month - 1, 1);
            const e = this.parseYmdLocal(this.rangeEnd) || new Date(this.year, this.month - 1, this.daysInMonth);
            const startMs = s.getTime();
            const endMs = new Date(e.getFullYear(), e.getMonth(), e.getDate(), 23, 59, 59, 999).getTime();
            return { s, e, startMs, endMs, spanMs: Math.max(86400000, endMs - startMs) };
        },

        colMinWidth() {
            if (this.scale === 'month') return 28;
            if (this.scale === 'quarter') return 72;
            if (this.scale === 'half') return 110;
            if (this.scale === 'year') return 76;
            return 56;
        },

        gridMinWidth() {
            return Math.max(1150, 320 + (this.timeColumns().length * this.colMinWidth()));
        },

        timeColumns() {
            const { s, e } = this.rangeBounds();
            const cols = [];

            if (this.scale === 'month') {
                for (let d = 1; d <= this.daysInMonth; d++) {
                    const dt = new Date(this.year, this.month - 1, d);
                    const dow = dt.getDay();
                    cols.push({
                        sub: WEEKDAYS[dow],
                        main: String(d).padStart(2, '0'),
                        isWeekend: dow === 0 || dow === 6,
                        isCurrent: this.year === todayYear && this.month === todayMonth && d === todayDay,
                        drillYear: null,
                        drillMonth: null
                    });
                }
                return cols;
            }

            if (this.scale === 'quarter') {
                // 3 meses divididos en 4 bloques semanales cada mes (12 columnas claras)
                let cur = new Date(s.getFullYear(), s.getMonth(), 1);
                for (let mi = 0; mi < 3; mi++) {
                    const y = cur.getFullYear();
                    const m = cur.getMonth() + 1;
                    const isCurMonth = y === todayYear && m === todayMonth;
                    ['S1', 'S2', 'S3', 'S4'].forEach((wk, wi) => {
                        cols.push({
                            sub: MONTH_SHORTS[m - 1] + ' ' + String(y).slice(-2),
                            main: wk,
                            isWeekend: false,
                            isCurrent: isCurMonth && ((todayDay <= 7 && wi === 0) || (todayDay > 7 && todayDay <= 14 && wi === 1) || (todayDay > 14 && todayDay <= 21 && wi === 2) || (todayDay > 21 && wi === 3)),
                            drillYear: y,
                            drillMonth: m
                        });
                    });
                    cur.setMonth(cur.getMonth() + 1);
                }
                return cols;
            }

            if (this.scale === 'half' || this.scale === 'year') {
                const count = this.scale === 'half' ? 6 : 12;
                let cur = new Date(s.getFullYear(), s.getMonth(), 1);
                for (let mi = 0; mi < count; mi++) {
                    const y = cur.getFullYear();
                    const m = cur.getMonth() + 1;
                    cols.push({
                        sub: String(y),
                        main: MONTH_SHORTS[m - 1],
                        isWeekend: false,
                        isCurrent: y === todayYear && m === todayMonth,
                        drillYear: y,
                        drillMonth: m
                    });
                    cur.setMonth(cur.getMonth() + 1);
                }
                return cols;
            }

            // 'all' => Multi-año: 4 trimestres por cada año del rango
            const startY = s.getFullYear();
            const endY = e.getFullYear();
            for (let y = startY; y <= endY; y++) {
                [1, 4, 7, 10].forEach((mStart, qi) => {
                    const isCurQ = y === todayYear && Math.floor((todayMonth - 1) / 3) === qi;
                    cols.push({
                        sub: String(y),
                        main: 'T' + (qi + 1),
                        isWeekend: false,
                        isCurrent: isCurQ,
                        drillYear: y,
                        drillMonth: mStart
                    });
                });
            }
            return cols;
        },

        todayPercentInRange() {
            const { startMs, endMs, spanMs } = this.rangeBounds();
            const nowMs = new Date(todayYear, todayMonth - 1, todayDay, 12, 0, 0).getTime();
            if (nowMs < startMs || nowMs > endMs) return null;
            return (((nowMs - startMs) / spanMs) * 100).toFixed(3);
        },

        estimatedProdMarker(order) {
            if (!order.fecha_estimada_produccion) return null;
            const d = this.parseYmdLocal(order.fecha_estimada_produccion);
            if (!d) return null;
            const { startMs, endMs, spanMs } = this.rangeBounds();
            const targetMs = new Date(d.getFullYear(), d.getMonth(), d.getDate(), 12, 0, 0).getTime();
            if (targetMs < startMs || targetMs > endMs) return null;
            return (((targetMs - startMs) / spanMs) * 100).toFixed(3);
        },

        selectOrderEstimated(order) {
            const segs = order.segments || [];
            const lastSeg = segs[segs.length - 1] || {
                stage: order.estado_actual,
                label: order.estado_label,
                color: stageDefs[order.estado_actual]?.color || '#0D9488',
                start_date: order.fecha_estimada_produccion,
                end_date: order.fecha_estimada_produccion,
                is_active: true,
                days: 1
            };
            this.selectedDetail = { order, segment: lastSeg };
        },

        visibleSegmentsInRange(order) {
            const { s: rangeS, e: rangeE } = this.rangeBounds();
            return (order.segments || []).filter(seg => {
                if (!this.activeStages.includes(seg.stage)) return false;
                const s = this.parseYmdLocal(seg.start_date);
                const e = this.parseYmdLocal(seg.end_date);
                if (!s || !e) return false;
                return s <= rangeE && e >= rangeS;
            });
        },

        filteredOrders() {
            const q = this.search.trim().toLowerCase();
            return (this.orders || []).filter(o => {
                if (this.selectedMaquilador && String(o.maquilador_id) !== String(this.selectedMaquilador)) {
                    return false;
                }
                const hasSeg = this.visibleSegmentsInRange(o).length > 0;
                const hasEstMarker = this.estimatedProdMarker(o) !== null && this.activeStages.includes(o.estado_actual);
                if (!hasSeg && !hasEstMarker) {
                    return false;
                }
                if (q) {
                    const haystack = [
                        o.maquilador,
                        o.producto,
                        o.lote,
                        o.op,
                        o.odm || '',
                        o.fecha_estimada_produccion || '',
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

        /**
         * Agrupa por Maquila -> Producto, manteniendo SIEMPRE el orden cronológico:
         * Primeras órdenes planeadas / enviadas (más antiguas) arriba, últimas abajo.
         */
        groupedCalendar() {
            const maqMap = {};
            const sortedOrders = [...this.filteredOrders()].sort((a, b) => {
                const diff = (a.sort_timestamp || 0) - (b.sort_timestamp || 0);
                return diff !== 0 ? diff : ((a.id || 0) - (b.id || 0));
            });

            for (const o of sortedOrders) {
                const maqKey = o.maquilador || 'Sin Maquilador';
                const prodKey = o.producto || 'Producto sin nombre';
                const ts = o.sort_timestamp || 0;

                if (!maqMap[maqKey]) {
                    maqMap[maqKey] = { maquilador: maqKey, prodMap: {}, totalOrders: 0, minTs: ts };
                }
                if (ts < maqMap[maqKey].minTs) {
                    maqMap[maqKey].minTs = ts;
                }

                if (!maqMap[maqKey].prodMap[prodKey]) {
                    maqMap[maqKey].prodMap[prodKey] = { producto: prodKey, orders: [], minTs: ts };
                }
                if (ts < maqMap[maqKey].prodMap[prodKey].minTs) {
                    maqMap[maqKey].prodMap[prodKey].minTs = ts;
                }

                maqMap[maqKey].prodMap[prodKey].orders.push(o);
                maqMap[maqKey].totalOrders++;
            }

            return Object.values(maqMap)
                .map(m => ({
                    maquilador: m.maquilador,
                    totalOrders: m.totalOrders,
                    minTs: m.minTs,
                    products: Object.values(m.prodMap).sort((a, b) => a.minTs - b.minTs || a.producto.localeCompare(b.producto))
                }))
                .sort((a, b) => a.minTs - b.minTs || a.maquilador.localeCompare(b.maquilador));
        },

        layoutRangeSegments(order) {
            const segs = this.visibleSegmentsInRange(order);
            const { s: rangeS, e: rangeE, startMs, endMs, spanMs } = this.rangeBounds();
            const minBase = this.scale === 'month' ? (100 / this.daysInMonth) * 0.65 : 1.1;
            let cursorRight = 0;

            return segs.map((seg, idx) => {
                const s = this.parseYmdLocal(seg.start_date);
                const e = this.parseYmdLocal(seg.end_date);
                const clippedLeft = s < rangeS;
                const clippedRight = e > rangeE;

                const sMs = clippedLeft ? startMs : s.getTime();
                const eMs = clippedRight ? endMs : new Date(e.getFullYear(), e.getMonth(), e.getDate(), 23, 59, 59, 999).getTime();

                const rawLeft = ((Math.max(startMs, Math.min(endMs, sMs)) - startMs) / spanMs) * 100;
                const rawRight = ((Math.max(startMs, Math.min(endMs, eMs)) - startMs) / spanMs) * 100;

                const leftPct = idx === 0 ? rawLeft : Math.max(rawLeft, cursorRight);
                const naturalWidth = Math.max(minBase, rawRight - leftPct);
                const widthPct = Math.min(Math.max(0, 100 - leftPct), naturalWidth);
                cursorRight = leftPct + widthPct;

                return {
                    ...seg,
                    clippedLeft,
                    clippedRight,
                    widthPct,
                    shortLabel: stageDefs[seg.stage]?.short || seg.label,
                    _style: `left:${leftPct.toFixed(3)}%; width:${widthPct.toFixed(3)}%; background-color:${seg.color};`
                };
            });
        }
    };
}
</script>
@endsection
