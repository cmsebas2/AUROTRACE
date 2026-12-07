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
</style>
@endsection

@section('content')
<div class="w-full flex flex-col h-[calc(100vh-8.25rem)] min-h-[620px] gap-3" x-data="calendarioProduccionApp()" x-init="init()">

    <!-- Barra Superior Compacta: Navegación Año/Mes + Filtros (Todo enfocado al Calendario) -->
    <div class="card-3d px-4 py-3 border border-slate-200/80 bg-white flex flex-col gap-2.5 flex-shrink-0">

        <!-- Fila 1: Controles de Mes/Año + Buscador + Maquilador + Modo -->
        <div class="flex flex-wrap items-center justify-between gap-2.5">

            <!-- Navegación Temporal (Mes / Año / Hoy) -->
            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex items-center rounded-xl bg-slate-900 text-white p-1 shadow-sm">
                    <button type="button" @click="prevMonth()" title="Mes anterior"
                            class="w-8 h-8 rounded-lg hover:bg-slate-700 flex items-center justify-center transition-colors">
                        <i class="fas fa-chevron-left text-xs"></i>
                    </button>

                    <div class="px-3 min-w-[165px] text-center select-none">
                        <span class="font-display text-sm font-black uppercase tracking-wide text-white" x-text="monthName(month)"></span>
                        <span class="font-display text-sm font-black text-cyan-300 ml-1" x-text="year"></span>
                    </div>

                    <button type="button" @click="nextMonth()" title="Mes siguiente"
                            class="w-8 h-8 rounded-lg hover:bg-slate-700 flex items-center justify-center transition-colors">
                        <i class="fas fa-chevron-right text-xs"></i>
                    </button>
                </div>

                <!-- Selector de Año (Histórico completo + navegación libre) -->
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

                <button type="button" @click="goToday()"
                        class="px-3 py-1.5 rounded-xl text-xs font-black uppercase tracking-wider bg-cyan-50 text-cyan-800 hover:bg-cyan-100 border border-cyan-200 transition-all">
                    Hoy
                </button>

                <!-- Indicador de Carga -->
                <span x-show="loading" x-cloak class="inline-flex items-center text-xs font-bold text-cyan-700 ml-1">
                    <i class="fas fa-circle-notch fa-spin mr-1.5"></i> Cargando...
                </span>
            </div>

            <!-- Filtros Compactos (Derecha) -->
            <div class="flex flex-wrap items-center gap-2">
                <!-- Buscador -->
                <div class="relative">
                    <i class="fas fa-search absolute left-2.5 top-2.5 text-slate-400 text-[11px]"></i>
                    <input type="text" x-model="search" placeholder="Buscar producto, lote, OP..."
                           class="pl-7 pr-2.5 py-1.5 rounded-xl border border-slate-200 focus:border-cyan-500 text-xs font-semibold text-slate-700 w-48 bg-slate-50/70 focus:bg-white transition-colors">
                </div>

                <!-- Filtro Maquilador -->
                <select x-model="selectedMaquilador"
                        class="px-2.5 py-1.5 rounded-xl border border-slate-200 focus:border-cyan-500 text-xs font-bold text-slate-700 bg-slate-50/70 focus:bg-white">
                    <option value="">Todas las Maquilas</option>
                    @foreach($maquiladores as $maq)
                        <option value="{{ $maq->id }}">{{ $maq->nombre }}</option>
                    @endforeach
                </select>

                <!-- Modo: Todo el Histórico vs Solo Gantt Activo -->
                <div class="inline-flex rounded-xl border border-slate-200 bg-slate-100 p-0.5">
                    <button type="button" @click="setMode('all')"
                            :class="mode === 'all' ? 'bg-slate-900 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-black transition-all">
                        Todo el Histórico
                    </button>
                    <button type="button" @click="setMode('gantt')"
                            :class="mode === 'gantt' ? 'bg-slate-900 text-cyan-300 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-black transition-all">
                        Solo Gantt
                    </button>
                </div>

                <!-- Expandir / Contraer -->
                <button type="button" @click="toggleExpandAll()"
                        class="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 text-xs font-bold transition-all"
                        :title="allCollapsed() ? 'Expandir todas las maquilas' : 'Contraer todas las maquilas'">
                    <i class="fas" :class="allCollapsed() ? 'fa-expand-alt' : 'fa-compress-alt'"></i>
                </button>

                <!-- Toggle Leyenda / Filtro de Etapas -->
                <button type="button" @click="showStageFilters = !showStageFilters"
                        :class="showStageFilters ? 'bg-slate-900 text-cyan-300 border-slate-900' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        class="px-2.5 py-1.5 rounded-xl border text-xs font-black transition-all flex items-center gap-1.5"
                        title="Mostrar u ocultar filtro de etapas">
                    <i class="fas fa-sliders-h text-[11px]"></i>
                    <span class="hidden xl:inline">Etapas</span>
                </button>
            </div>
        </div>

        <!-- Fila 2: Franja Rápida de los 12 Meses del Año Seleccionado (con conteo histórico) -->
        <div class="grid grid-cols-6 sm:grid-cols-12 gap-1">
            <template x-for="(mLabel, idx) in monthShorts" :key="idx">
                <button type="button"
                        @click="goTo(year, idx + 1)"
                        :class="{
                            'bg-slate-900 text-white shadow-sm ring-1 ring-cyan-400/50': month === (idx + 1),
                            'bg-cyan-50/70 text-cyan-900 border border-cyan-200/80 hover:bg-cyan-100/80': month !== (idx + 1) && (monthCounts[idx + 1] || 0) > 0,
                            'bg-slate-50 text-slate-400 border border-slate-100 hover:bg-slate-100 hover:text-slate-600': month !== (idx + 1) && !(monthCounts[idx + 1] || 0)
                        }"
                        class="px-2 py-1 rounded-lg text-[11px] font-black transition-all flex items-center justify-between">
                    <span x-text="mLabel"></span>
                    <span class="text-[9px] font-mono px-1 rounded"
                          :class="month === (idx + 1) ? 'bg-cyan-500/30 text-cyan-200' : ((monthCounts[idx + 1] || 0) > 0 ? 'bg-cyan-200/70 text-cyan-900' : 'text-slate-300')"
                          x-text="monthCounts[idx + 1] || 0"></span>
                </button>
            </template>
        </div>

        <!-- Fila 3 (Opcional / Compacta): Filtro Interactivo de Etapas sincronizado con el Gantt -->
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
            </div>
            <div class="flex items-center gap-1.5">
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

    <!-- CALENDARIO GRANDE DE PRODUCCIÓN (Área Principal a Pantalla Completa) -->
    <div class="card-3d border border-slate-200/80 bg-white flex-1 min-h-0 flex flex-col overflow-hidden">

        <!-- Contenedor con Scroll Horizontal y Vertical + Encabezados Fijos -->
        <div class="flex-1 overflow-auto cal-scroll-container relative">

            <!-- Estado Vacío del Mes -->
            <template x-if="!loading && groupedCalendar().length === 0">
                <div class="h-full min-h-[380px] flex flex-col items-center justify-center p-10 text-center space-y-3">
                    <div class="w-16 h-16 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center">
                        <i class="fas fa-calendar-xmark text-2xl"></i>
                    </div>
                    <h3 class="font-display text-lg font-black text-slate-800">
                        Sin producciones registradas en <span x-text="monthName(month) + ' ' + year"></span>
                    </h3>
                    <p class="text-xs text-slate-500 max-w-md">
                        Usa la franja superior de meses o el selector de años para explorar el histórico completo, o ajusta los filtros activos.
                    </p>
                    <div class="flex items-center gap-2 pt-1">
                        <button type="button" @click="goToday()"
                                class="px-3.5 py-2 rounded-xl text-xs font-black uppercase bg-slate-900 text-cyan-300 hover:bg-slate-800">
                            Ir al Mes Actual
                        </button>
                        <button type="button" x-show="mode === 'gantt'" @click="setMode('all')"
                                class="px-3.5 py-2 rounded-xl text-xs font-black uppercase bg-cyan-50 text-cyan-800 border border-cyan-200 hover:bg-cyan-100">
                            Ver Todo el Histórico
                        </button>
                    </div>
                </div>
            </template>

            <!-- Rejilla Mensual Estilo Gantt (Maquila → Producto → Días 1..31) -->
            <template x-if="groupedCalendar().length > 0">
                <div class="min-w-[1220px] w-full">

                    <!-- Encabezado Fijo de Días del Mes -->
                    <div class="flex bg-slate-900 text-white border-b border-slate-800 cal-sticky-header">
                        <!-- Esquina Fija Izquierda -->
                        <div class="w-[310px] flex-shrink-0 px-4 py-2.5 border-r border-slate-700 bg-slate-900 cal-sticky-corner flex items-center justify-between">
                            <div>
                                <span class="text-[10px] font-black uppercase tracking-wider text-cyan-300 block">Maquila / Producto</span>
                                <span class="text-[10px] text-slate-400 font-semibold" x-text="groupedCalendar().length + ' maquila(s) · ' + totalVisibleOrders() + ' orden(es)'"></span>
                            </div>
                            <span class="px-2 py-0.5 rounded-md bg-slate-800 border border-slate-700 font-mono text-[10px] font-black text-cyan-300"
                                  x-text="daysInMonth + ' días'"></span>
                        </div>

                        <!-- Columnas de Días 1..daysInMonth -->
                        <div class="flex-1 grid" :style="'grid-template-columns: repeat(' + daysInMonth + ', minmax(28px, 1fr))'">
                            <template x-for="d in dayColumns()" :key="d.day">
                                <div class="py-1.5 text-center border-r border-slate-800/80 select-none flex flex-col items-center justify-center"
                                     :class="{
                                         'bg-cyan-600 text-white ring-1 ring-inset ring-cyan-300': d.isToday,
                                         'bg-slate-800/90 text-slate-400': !d.isToday && d.isWeekend,
                                         'text-slate-200': !d.isToday && !d.isWeekend
                                     }">
                                    <span class="text-[9px] font-bold uppercase leading-none opacity-80" x-text="d.weekday"></span>
                                    <span class="text-[11px] font-mono font-black leading-tight mt-0.5" x-text="String(d.day).padStart(2, '0')"></span>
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
                                <div class="w-[310px] flex-shrink-0 px-3.5 py-2 border-r border-slate-200 bg-slate-100 cal-sticky-col flex items-center justify-between gap-2">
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

                            <!-- PRODUCTOS dentro de la Maquila -->
                            <div x-show="!collapsedMaquilas.includes(maqGroup.maquilador)">
                                <template x-for="prodGroup in maqGroup.products" :key="maqGroup.maquilador + '::' + prodGroup.producto">
                                    <div class="border-b border-slate-100 last:border-b-0">

                                        <!-- Sub-cabecera de PRODUCTO (se muestra cuando un producto tiene 2+ lotes en el mes) -->
                                        <template x-if="prodGroup.orders.length > 1">
                                            <div @click="toggleProduct(maqGroup.maquilador + '::' + prodGroup.producto)"
                                                 class="flex items-stretch bg-cyan-50/40 hover:bg-cyan-50/80 cursor-pointer border-b border-slate-100">
                                                <div class="w-[310px] flex-shrink-0 pl-8 pr-3 py-1.5 border-r border-slate-200/80 bg-cyan-50/40 cal-sticky-col flex items-center justify-between gap-2">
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

                                        <!-- Filas de Órdenes / Lotes del Producto -->
                                        <div x-show="!collapsedProducts.includes(maqGroup.maquilador + '::' + prodGroup.producto)">
                                            <template x-for="order in prodGroup.orders" :key="order.id">
                                                <div class="flex items-stretch border-b border-slate-100/90 last:border-b-0 hover:bg-cyan-50/25 transition-colors group">

                                                    <!-- Columna Izquierda Fija: Producto + Lote / OP -->
                                                    <div class="w-[310px] flex-shrink-0 py-2 pr-3 border-r border-slate-200/80 bg-white group-hover:bg-cyan-50/30 cal-sticky-col flex flex-col justify-center"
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
                                                            <span x-show="order.has_stage_logs"
                                                                  class="px-1 py-0.5 rounded bg-cyan-50 text-cyan-700 font-black border border-cyan-200"
                                                                  title="Sincronizado con Gantt Multi-Etapa">GANTT</span>
                                                        </div>
                                                    </div>

                                                    <!-- Carril de Días del Mes (1..daysInMonth) -->
                                                    <div class="flex-1 relative min-h-[46px] flex items-center">
                                                        <!-- Cuadrícula de Días de Fondo -->
                                                        <div class="absolute inset-0 grid pointer-events-none"
                                                             :style="'grid-template-columns: repeat(' + daysInMonth + ', minmax(28px, 1fr))'">
                                                            <template x-for="d in dayColumns()" :key="d.day">
                                                                <div class="h-full border-r border-slate-100"
                                                                     :class="{
                                                                         'bg-cyan-50/60 border-r-cyan-200/70': d.isToday,
                                                                         'bg-slate-50/80': !d.isToday && d.isWeekend
                                                                     }"></div>
                                                            </template>
                                                        </div>

                                                        <!-- Línea Vertical HOY -->
                                                        <div x-show="todayColumnPercent() !== null"
                                                             :style="'left:' + todayColumnPercent() + '%'"
                                                             class="absolute top-0 bottom-0 w-0.5 bg-red-500/80 z-10 pointer-events-none"></div>

                                                        <!-- Barras Multi-Etapa Sincronizadas con el Gantt -->
                                                        <div class="relative w-full h-7 z-[5]">
                                                            <template x-for="(seg, si) in layoutMonthSegments(order)" :key="si">
                                                                <div :style="seg._style"
                                                                     @click="selectedDetail = { order: order, segment: seg }"
                                                                     :class="{
                                                                         'rounded-l-md': !seg.clippedLeft,
                                                                         'rounded-r-md': !seg.clippedRight,
                                                                         'ring-2 ring-slate-900 ring-offset-1 z-20': selectedDetail && selectedDetail.order.id === order.id && selectedDetail.segment.stage === seg.stage && selectedDetail.segment.start_date === seg.start_date
                                                                     }"
                                                                     class="absolute top-0.5 bottom-0.5 flex items-center justify-center text-[9px] font-black text-white px-1 cursor-pointer transition-all hover:brightness-110 shadow-xs border-r border-white/40 overflow-hidden"
                                                                     :title="order.producto + ' (Lote ' + order.lote + ')\n' + seg.label + ': ' + seg.start_date + ' → ' + (seg.is_active ? 'En curso' : seg.end_date) + ' (' + seg.days + ' día(s))'">
                                                                    <span x-show="seg.clippedLeft" class="mr-0.5 opacity-80">◂</span>
                                                                    <span class="truncate drop-shadow-xs" x-text="seg.widthPct >= 11 ? (seg.shortLabel + ' · ' + seg.days + 'd') : (seg.widthPct >= 5 ? (seg.days + 'd') : '')"></span>
                                                                    <span x-show="seg.clippedRight" class="ml-0.5 opacity-80">▸</span>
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

    const today = new Date();
    const todayYear = today.getFullYear();
    const todayMonth = today.getMonth() + 1;
    const todayDay = today.getDate();

    return {
        year: initial.year,
        month: initial.month,
        daysInMonth: initial.days_in_month,
        mode: initial.mode || 'all',
        availableYears: initial.available_years || [initial.year],
        monthCounts: initial.month_counts || {},
        orders: initial.orders || [],
        stageDefs: stageDefs,
        activeStages: [...allStageKeys],
        monthShorts: MONTH_SHORTS,
        search: '',
        selectedMaquilador: '',
        collapsedMaquilas: [],
        collapsedProducts: [],
        showStageFilters: true,
        selectedDetail: null,
        loading: false,
        cache: {},

        init() {
            this.cache[this.cacheKey(this.year, this.month, this.mode)] = initial;
        },

        cacheKey(y, m, mode) {
            return `${y}-${m}-${mode}`;
        },

        monthName(m) {
            return MONTH_NAMES[m - 1] || '';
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

        async goTo(targetYear, targetMonth, targetMode = null) {
            let y = targetYear;
            let m = targetMonth;
            if (m < 1) { m = 12; y--; }
            if (m > 12) { m = 1; y++; }
            y = Math.max(2000, Math.min(2100, y));
            const nextMode = targetMode || this.mode;

            this.year = y;
            this.month = m;
            this.mode = nextMode;
            this.selectedDetail = null;

            const key = this.cacheKey(y, m, nextMode);
            if (this.cache[key]) {
                this.applyPayload(this.cache[key]);
                this.syncUrl(y, m, nextMode);
                return;
            }

            this.loading = true;
            try {
                const params = new URLSearchParams({ year: String(y), month: String(m), mode: nextMode });
                const res = await fetch(`${dataUrl}?${params.toString()}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                });
                if (!res.ok) throw new Error('Error al cargar el calendario');
                const payload = await res.json();
                this.cache[key] = payload;
                this.applyPayload(payload);
                this.syncUrl(y, m, nextMode);
            } catch (err) {
                console.error(err);
            } finally {
                this.loading = false;
            }
        },

        applyPayload(payload) {
            this.year = payload.year;
            this.month = payload.month;
            this.daysInMonth = payload.days_in_month;
            this.availableYears = payload.available_years || this.availableYears;
            this.monthCounts = payload.month_counts || {};
            this.orders = payload.orders || [];
        },

        syncUrl(y, m, mode) {
            try {
                const url = new URL(window.location.href);
                url.searchParams.set('year', String(y));
                url.searchParams.set('month', String(m));
                if (mode === 'gantt') {
                    url.searchParams.set('mode', 'gantt');
                } else {
                    url.searchParams.delete('mode');
                }
                window.history.replaceState({}, '', url.toString());
            } catch (e) {}
        },

        prevMonth() {
            this.goTo(this.year, this.month - 1);
        },

        nextMonth() {
            this.goTo(this.year, this.month + 1);
        },

        goToday() {
            this.goTo(todayYear, todayMonth);
        },

        setMode(newMode) {
            if (this.mode === newMode) return;
            this.goTo(this.year, this.month, newMode);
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

        dayColumns() {
            const cols = [];
            for (let d = 1; d <= this.daysInMonth; d++) {
                const dt = new Date(this.year, this.month - 1, d);
                const dow = dt.getDay();
                cols.push({
                    day: d,
                    weekday: WEEKDAYS[dow],
                    isWeekend: dow === 0 || dow === 6,
                    isToday: this.year === todayYear && this.month === todayMonth && d === todayDay
                });
            }
            return cols;
        },

        todayColumnPercent() {
            if (this.year !== todayYear || this.month !== todayMonth) return null;
            return (((todayDay - 0.5) / this.daysInMonth) * 100).toFixed(2);
        },

        parseYmdLocal(ymd) {
            const parts = String(ymd || '').split('-').map(Number);
            if (parts.length !== 3 || parts.some(isNaN)) return null;
            return new Date(parts[0], parts[1] - 1, parts[2]);
        },

        visibleSegmentsInMonth(order) {
            const monthStart = new Date(this.year, this.month - 1, 1);
            const monthEnd = new Date(this.year, this.month - 1, this.daysInMonth);
            return (order.segments || []).filter(seg => {
                if (!this.activeStages.includes(seg.stage)) return false;
                const s = this.parseYmdLocal(seg.start_date);
                const e = this.parseYmdLocal(seg.end_date);
                if (!s || !e) return false;
                return s <= monthEnd && e >= monthStart;
            });
        },

        filteredOrders() {
            const q = this.search.trim().toLowerCase();
            return (this.orders || []).filter(o => {
                if (this.selectedMaquilador && String(o.maquilador_id) !== String(this.selectedMaquilador)) {
                    return false;
                }
                if (this.visibleSegmentsInMonth(o).length === 0) {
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

        groupedCalendar() {
            const maqMap = {};
            for (const o of this.filteredOrders()) {
                const maqKey = o.maquilador || 'Sin Maquilador';
                const prodKey = o.producto || 'Producto sin nombre';
                if (!maqMap[maqKey]) {
                    maqMap[maqKey] = { maquilador: maqKey, prodMap: {}, totalOrders: 0 };
                }
                if (!maqMap[maqKey].prodMap[prodKey]) {
                    maqMap[maqKey].prodMap[prodKey] = { producto: prodKey, orders: [] };
                }
                maqMap[maqKey].prodMap[prodKey].orders.push(o);
                maqMap[maqKey].totalOrders++;
            }

            return Object.values(maqMap)
                .map(m => ({
                    maquilador: m.maquilador,
                    totalOrders: m.totalOrders,
                    products: Object.values(m.prodMap).sort((a, b) => a.producto.localeCompare(b.producto))
                }))
                .sort((a, b) => a.maquilador.localeCompare(b.maquilador));
        },

        layoutMonthSegments(order) {
            const segs = this.visibleSegmentsInMonth(order);
            const monthStart = new Date(this.year, this.month - 1, 1);
            const monthEnd = new Date(this.year, this.month - 1, this.daysInMonth);
            const totalDays = this.daysInMonth;
            const dayWidthPct = 100 / totalDays;
            let cursorRight = 0;

            return segs.map((seg, idx) => {
                const s = this.parseYmdLocal(seg.start_date);
                const e = this.parseYmdLocal(seg.end_date);
                const clippedLeft = s < monthStart;
                const clippedRight = e > monthEnd;

                const effStartDay = clippedLeft ? 1 : s.getDate();
                const effEndDay = clippedRight ? totalDays : e.getDate();

                const rawLeft = ((effStartDay - 1) / totalDays) * 100;
                const rawRight = (effEndDay / totalDays) * 100;

                const leftPct = idx === 0 ? rawLeft : Math.max(rawLeft, cursorRight);
                const minSegWidth = (effStartDay === effEndDay && segs.length > 1) ? (dayWidthPct * 0.55) : (dayWidthPct * 0.85);
                const naturalWidth = Math.max(minSegWidth, rawRight - leftPct);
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
