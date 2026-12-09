@extends('layouts.app')

@section('header_title', 'Control Órdenes de Producción & Batch Records')

@section('content')
<div class="w-full space-y-6" x-data="maquilaDashboardApp()">

    @php
        $currentStatus = strtolower(request('estado', 'todos'));
        $cutoffDestruccion = \Carbon\Carbon::now()->format('Y-m') . '-31';
        $hasExtraFilters = !empty(request('buscar')) || !empty(request('maquilador_id')) || !in_array($currentStatus, ['todos', '']);
    @endphp

    <!-- Header y Acciones de Cabecera -->
    <div class="card-3d p-5 border border-slate-200/80 bg-white flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex items-center space-x-3">
            <div class="w-2.5 h-9 bg-gradient-to-b from-cyan-500 to-aurofarma rounded-full shadow-3d-cyan flex-shrink-0"></div>
            <div>
                <div class="flex items-center gap-2.5">
                    <h1 class="font-display text-xl sm:text-2xl font-black text-slate-800 tracking-tight">Control Órdenes de Producción & Batch Records</h1>
                    <span class="px-2.5 py-0.5 rounded-full bg-slate-100 border border-slate-200 text-[11px] font-mono font-black text-slate-600">
                        {{ number_format($totalOps ?? 0) }} OPs
                    </span>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">Control de órdenes en maquiladores, entregas, rendimiento BPM y custodia de expedientes.</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('maquila.informe_br') }}"
               class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 transition-all">
                <i class="fas fa-chart-pie mr-1.5"></i>
                Informe BR
            </a>

            <a href="{{ route('maquila.actas_destruccion') }}"
               class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 transition-all">
                <i class="fas fa-file-contract mr-1.5"></i>
                Actas
            </a>

            @if(!auth()->user()->hasRole(['calidad', 'CALIDAD']))
            <button type="button"
                    @click="abrirModalDestruccionMasiva()"
                    :class="selectedOrders.length > 0 ? 'bg-gradient-to-r from-rose-600 to-red-700 text-white shadow-md hover:from-rose-500 hover:to-red-600' : 'bg-slate-100 text-slate-500 border border-slate-200 hover:bg-slate-200'"
                    class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider transition-all">
                <i class="fas fa-fire-alt mr-1.5"></i>
                <span>Destruir</span>
                <span x-show="selectedOrders.length > 0" x-cloak class="ml-1.5 px-1.5 py-0.5 rounded-full bg-white/25 text-[10px] font-mono" x-text="selectedOrders.length"></span>
            </button>

            <a href="{{ route('maquila.create') }}"
               class="inline-flex items-center px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider text-white bg-gradient-to-r from-cyan-500 via-[#005889] to-[#003B5C] shadow-3d-button hover:shadow-3d-cyan transition-all transform hover:-translate-y-0.5">
                <i class="fas fa-plus mr-1.5"></i>
                Nueva OP
            </a>
            @else
            <a href="{{ route('calidad.index') }}"
               class="inline-flex items-center px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider text-white bg-gradient-to-r from-cyan-600 via-teal-600 to-slate-900 shadow-3d-button hover:shadow-cyan-500/40 transition-all transform hover:-translate-y-0.5">
                <i class="fas fa-shield-alt mr-1.5"></i>
                Portal QA
            </a>
            @endif
        </div>
    </div>

    @if (session('success'))
        <div class="p-3.5 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 shadow-sm flex items-center space-x-3 animate-fade-in">
            <div class="p-1 rounded-lg bg-emerald-100 text-emerald-600 flex-shrink-0">
                <svg class="w-4 h-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" /></svg>
            </div>
            <div class="text-xs font-bold">{{ session('success') }}</div>
        </div>
    @endif

    @if (session('error'))
        <div class="p-3.5 rounded-2xl bg-red-50 border border-red-200 text-red-800 shadow-sm flex items-center space-x-3">
            <div class="text-xs font-bold">{{ session('error') }}</div>
        </div>
    @endif

    <!-- 5 Tarjetas KPI Clicables (Actúan como filtros rápidos) -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3.5">
        <!-- KPI 1: En Producción -->
        <a href="{{ route('maquila.index', array_merge(request()->except('estado', 'page'), ['estado' => $currentStatus === 'produccion' ? 'todos' : 'produccion'])) }}"
           class="card-3d p-4 rounded-2xl bg-white transition-all group block {{ $currentStatus === 'produccion' ? 'border-2 border-amber-500 ring-2 ring-amber-500/20 shadow-md' : 'border border-slate-200/80 hover:border-amber-300 hover:-translate-y-0.5' }}">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">En Producción</span>
                <div class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center group-hover:scale-110 transition-transform">
                    <i class="fas fa-industry text-xs"></i>
                </div>
            </div>
            <div class="mt-2.5 flex items-baseline justify-between">
                <span class="font-display text-2xl font-black text-slate-800">{{ number_format($opsEnProduccion ?? 0) }}</span>
                <span class="text-[10px] font-bold {{ $currentStatus === 'produccion' ? 'text-amber-700' : 'text-slate-400 group-hover:text-amber-600' }}">
                    {{ $currentStatus === 'produccion' ? '● Filtrado' : 'En Maquilador' }}
                </span>
            </div>
        </a>

        <!-- KPI 2: Llegada BR Pendiente -->
        <a href="{{ route('maquila.index', array_merge(request()->except('estado', 'page'), ['estado' => $currentStatus === 'br_pendiente' ? 'todos' : 'br_pendiente'])) }}"
           class="card-3d p-4 rounded-2xl bg-white transition-all group block {{ $currentStatus === 'br_pendiente' ? 'border-2 border-purple-500 ring-2 ring-purple-500/20 shadow-md' : 'border border-slate-200/80 hover:border-purple-300 hover:-translate-y-0.5' }}">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Llegada BR</span>
                <div class="w-8 h-8 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center group-hover:scale-110 transition-transform">
                    <i class="fas fa-file-import text-xs"></i>
                </div>
            </div>
            <div class="mt-2.5 flex items-baseline justify-between">
                <span class="font-display text-2xl font-black text-slate-800">{{ number_format($opsBrPendiente ?? 0) }}</span>
                <span class="text-[10px] font-bold {{ $currentStatus === 'br_pendiente' ? 'text-purple-700' : 'text-slate-400 group-hover:text-purple-600' }}">
                    {{ $currentStatus === 'br_pendiente' ? '● Filtrado' : 'Recepción Física' }}
                </span>
            </div>
        </a>

        <!-- KPI 3: Revisión Calidad -->
        <a href="{{ route('maquila.index', array_merge(request()->except('estado', 'page'), ['estado' => $currentStatus === 'revision_qa' ? 'todos' : 'revision_qa'])) }}"
           class="card-3d p-4 rounded-2xl bg-white transition-all group block {{ $currentStatus === 'revision_qa' ? 'border-2 border-cyan-500 ring-2 ring-cyan-500/20 shadow-md' : 'border border-slate-200/80 hover:border-cyan-300 hover:-translate-y-0.5' }}">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Revisión QA</span>
                <div class="w-8 h-8 rounded-xl bg-cyan-50 text-cyan-600 flex items-center justify-center group-hover:scale-110 transition-transform">
                    <i class="fas fa-clipboard-check text-xs"></i>
                </div>
            </div>
            <div class="mt-2.5 flex items-baseline justify-between">
                <span class="font-display text-2xl font-black text-slate-800">{{ number_format($opsEnRevision ?? 0) }}</span>
                <span class="text-[10px] font-bold {{ $currentStatus === 'revision_qa' ? 'text-cyan-700' : 'text-slate-400 group-hover:text-cyan-600' }}">
                    {{ $currentStatus === 'revision_qa' ? '● Filtrado' : 'Dictamen DT/QA' }}
                </span>
            </div>
        </a>

        <!-- KPI 4: BR Cerrados -->
        <a href="{{ route('maquila.index', array_merge(request()->except('estado', 'page'), ['estado' => $currentStatus === 'cerrado' ? 'todos' : 'cerrado'])) }}"
           class="card-3d p-4 rounded-2xl bg-white transition-all group block {{ $currentStatus === 'cerrado' ? 'border-2 border-emerald-500 ring-2 ring-emerald-500/20 shadow-md' : 'border border-slate-200/80 hover:border-emerald-300 hover:-translate-y-0.5' }}">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">BR Cerrados</span>
                <div class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center group-hover:scale-110 transition-transform">
                    <i class="fas fa-check-double text-xs"></i>
                </div>
            </div>
            <div class="mt-2.5 flex items-baseline justify-between">
                <span class="font-display text-2xl font-black text-slate-800">{{ number_format($opsBrCerrado ?? 0) }}</span>
                <span class="text-[10px] font-bold {{ $currentStatus === 'cerrado' ? 'text-emerald-700' : 'text-slate-400 group-hover:text-emerald-600' }}">
                    {{ $currentStatus === 'cerrado' ? '● Filtrado' : 'En Custodia' }}
                </span>
            </div>
        </a>

        <!-- KPI 5: Para Destrucción (ICA) -->
        <a href="{{ route('maquila.index', array_merge(request()->except('estado', 'page'), ['estado' => $currentStatus === 'para_destruccion' ? 'todos' : 'para_destruccion'])) }}"
           class="col-span-2 sm:col-span-1 card-3d p-4 rounded-2xl transition-all group block {{ $currentStatus === 'para_destruccion' ? 'bg-amber-50 border-2 border-amber-500 ring-2 ring-amber-500/20 shadow-md' : 'bg-amber-50/40 border border-amber-200/80 hover:border-amber-400 hover:-translate-y-0.5' }}">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-black uppercase tracking-wider text-amber-800">Para Destrucción</span>
                <div class="w-8 h-8 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center group-hover:scale-110 transition-transform">
                    <i class="fas fa-fire-alt text-xs"></i>
                </div>
            </div>
            <div class="mt-2.5 flex items-baseline justify-between">
                <span class="font-display text-2xl font-black text-amber-800">{{ number_format($opsParaDestruccion ?? 0) }}</span>
                <span class="text-[10px] font-bold text-amber-700">
                    {{ $currentStatus === 'para_destruccion' ? '● Filtrado' : 'Retención ICA' }}
                </span>
            </div>
        </a>
    </div>

    <!-- Barra de Búsqueda, Filtro de Maquilador, Estados y Selector de Vista -->
    <div class="card-3d p-4 border border-slate-200/80 bg-white space-y-3">
        <div class="flex flex-col md:flex-row md:items-center gap-3">
            <form method="GET" action="{{ route('maquila.index') }}" class="flex-1 flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                @if(request('estado'))
                    <input type="hidden" name="estado" value="{{ request('estado') }}">
                @endif

                <!-- Buscador -->
                <div class="relative flex-1">
                    <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                        <i class="fas fa-search text-xs"></i>
                    </div>
                    <input type="text" name="buscar" x-model="search" value="{{ request('buscar') }}"
                           placeholder="Buscar Lote, OP, Producto, Presentación o Ubicación..."
                           class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 focus:border-cyan-500 focus:ring-2 focus:ring-cyan-500/10 text-xs font-medium text-slate-800"
                           onkeydown="if(event.key === 'Enter') this.form.submit()">
                </div>

                <!-- Selector Rápido de Maquilador -->
                <div class="sm:w-56">
                    <select name="maquilador_id" onchange="this.form.submit()"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 focus:border-cyan-500 text-xs font-bold text-slate-700 bg-slate-50/70">
                        <option value="">Todos los Maquiladores</option>
                        @foreach(($maquiladores ?? collect()) as $maq)
                            <option value="{{ $maq->id }}" {{ (string)request('maquilador_id') === (string)$maq->id ? 'selected' : '' }}>
                                {{ $maq->nombre }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-center gap-2">
                    <button type="submit"
                            class="px-3.5 py-2 rounded-xl bg-slate-900 text-white text-xs font-black uppercase tracking-wider hover:bg-[#005889] transition-all">
                        Buscar
                    </button>
                    @if($hasExtraFilters)
                        <a href="{{ route('maquila.index', ['estado' => 'todos']) }}"
                           class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-rose-50 hover:text-rose-700 text-slate-600 text-xs font-bold transition-all"
                           title="Limpiar filtros">
                            <i class="fas fa-times"></i>
                        </a>
                    @endif
                </div>
            </form>

            <!-- Switcher Vista Tabla / Tarjetas -->
            <div class="inline-flex items-center p-1 rounded-xl bg-slate-100 border border-slate-200 self-start md:self-auto flex-shrink-0">
                <button type="button" @click="setViewMode('tabla')"
                        :class="viewMode === 'tabla' ? 'bg-white text-slate-900 shadow-sm font-black' : 'text-slate-500 hover:text-slate-700 font-bold'"
                        class="px-3 py-1.5 rounded-lg text-xs transition-all flex items-center gap-1.5">
                    <i class="fas fa-table text-[11px]"></i>
                    <span>Tabla</span>
                </button>
                <button type="button" @click="setViewMode('tarjetas')"
                        :class="viewMode === 'tarjetas' ? 'bg-white text-slate-900 shadow-sm font-black' : 'text-slate-500 hover:text-slate-700 font-bold'"
                        class="px-3 py-1.5 rounded-lg text-xs transition-all flex items-center gap-1.5">
                    <i class="fas fa-th-large text-[11px]"></i>
                    <span>Tarjetas</span>
                </button>
            </div>
        </div>

        <!-- Pestañas de Estado -->
        <div class="flex items-center gap-1.5 overflow-x-auto pt-2 border-t border-slate-100">
            <a href="{{ route('maquila.index', array_merge(request()->except('estado', 'page'), ['estado' => 'todos'])) }}"
               class="px-3 py-1.5 rounded-lg text-xs transition-all whitespace-nowrap {{ in_array($currentStatus, ['todos', '']) ? 'bg-slate-900 text-white font-black' : 'bg-slate-100 text-slate-600 font-bold hover:bg-slate-200' }}">
                Todos
            </a>
            <a href="{{ route('maquila.index', array_merge(request()->except('estado', 'page'), ['estado' => 'creada'])) }}"
               class="px-3 py-1.5 rounded-lg text-xs transition-all whitespace-nowrap {{ $currentStatus === 'creada' ? 'bg-slate-900 text-white font-black' : 'bg-slate-100 text-slate-600 font-bold hover:bg-slate-200' }}">
                Creadas
            </a>
            <a href="{{ route('maquila.index', array_merge(request()->except('estado', 'page'), ['estado' => 'produccion'])) }}"
               class="px-3 py-1.5 rounded-lg text-xs transition-all whitespace-nowrap {{ $currentStatus === 'produccion' ? 'bg-[#005889] text-white font-black' : 'bg-slate-100 text-slate-600 font-bold hover:bg-slate-200' }}">
                En Producción
            </a>
            <a href="{{ route('maquila.index', array_merge(request()->except('estado', 'page'), ['estado' => 'br_pendiente'])) }}"
               class="px-3 py-1.5 rounded-lg text-xs transition-all whitespace-nowrap {{ $currentStatus === 'br_pendiente' ? 'bg-purple-600 text-white font-black' : 'bg-slate-100 text-slate-600 font-bold hover:bg-slate-200' }}">
                Llegada BR
            </a>
            <a href="{{ route('maquila.index', array_merge(request()->except('estado', 'page'), ['estado' => 'revision_qa'])) }}"
               class="px-3 py-1.5 rounded-lg text-xs transition-all whitespace-nowrap {{ $currentStatus === 'revision_qa' ? 'bg-cyan-600 text-white font-black' : 'bg-slate-100 text-slate-600 font-bold hover:bg-slate-200' }}">
                Revisión QA
            </a>
            <a href="{{ route('maquila.index', array_merge(request()->except('estado', 'page'), ['estado' => 'cerrado'])) }}"
               class="px-3 py-1.5 rounded-lg text-xs transition-all whitespace-nowrap {{ $currentStatus === 'cerrado' ? 'bg-emerald-600 text-white font-black' : 'bg-slate-100 text-slate-600 font-bold hover:bg-slate-200' }}">
                Cerrados
            </a>
            <a href="{{ route('maquila.index', array_merge(request()->except('estado', 'page'), ['estado' => 'abierto'])) }}"
               class="px-3 py-1.5 rounded-lg text-xs transition-all whitespace-nowrap {{ $currentStatus === 'abierto' ? 'bg-red-600 text-white font-black' : 'bg-slate-100 text-slate-600 font-bold hover:bg-slate-200' }}">
                Abiertos
            </a>
            <a href="{{ route('maquila.index', array_merge(request()->except('estado', 'page'), ['estado' => 'para_destruccion'])) }}"
               class="px-3 py-1.5 rounded-lg text-xs transition-all whitespace-nowrap inline-flex items-center space-x-1.5 {{ $currentStatus === 'para_destruccion' ? 'bg-amber-600 text-white font-black shadow-sm' : 'bg-amber-50 text-amber-800 border border-amber-200 font-bold hover:bg-amber-100' }}">
                <i class="fas fa-exclamation-triangle text-[10px]"></i>
                <span>Para Destrucción</span>
                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono {{ $currentStatus === 'para_destruccion' ? 'bg-white/25 text-white' : 'bg-amber-200/80 text-amber-900' }}">{{ $opsParaDestruccion ?? 0 }}</span>
            </a>
            <a href="{{ route('maquila.index', array_merge(request()->except('estado', 'page'), ['estado' => 'destruido'])) }}"
               class="px-3 py-1.5 rounded-lg text-xs transition-all whitespace-nowrap {{ $currentStatus === 'destruido' ? 'bg-rose-600 text-white font-black' : 'bg-slate-100 text-slate-600 font-bold hover:bg-slate-200' }}">
                Destruidos
            </a>
        </div>
    </div>

    <!-- VISTA 1: TABLA PROFESIONAL LIMPIA Y COMPACTA (7 COLUMNAS - SIN SCROLL HORIZONTAL) -->
    <div x-show="viewMode === 'tabla'" class="card-3d overflow-hidden border border-slate-200/80 bg-white">
        <div class="overflow-x-auto">
            <table class="w-full divide-y divide-slate-100 text-left">
                <thead>
                    <tr class="bg-slate-900 text-white text-[10px] font-black uppercase tracking-wider">
                        <th class="px-3 py-3.5 text-center w-9">
                            <input type="checkbox" @change="toggleAllVisible($event.target.checked)"
                                   class="rounded border-slate-500 text-rose-600 focus:ring-rose-500 cursor-pointer"
                                   title="Seleccionar todos los lotes visibles">
                        </th>
                        <th class="px-3 py-3.5 text-cyan-300">Lote / OP</th>
                        <th class="px-3 py-3.5">Producto & Presentaciones</th>
                        <th class="px-3 py-3.5">Maquilador</th>
                        <th class="px-3 py-3.5">Avance & Rendimiento</th>
                        <th class="px-3 py-3.5">Estado & Ubicación</th>
                        <th class="px-3 py-3.5 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white text-xs">
                    @forelse($orders as $op)
                    @php
                        $teoricoTotal = ($op->items && $op->items->isNotEmpty())
                            ? (float) $op->items->sum('cantidad_programada')
                            : (float) ($op->tamano_lote ?? 0);
                        $entregadoTotal = (float) ($op->total_recibido ?? 0);
                        $pctEntrega = $teoricoTotal > 0 ? min(100, round(($entregadoTotal / $teoricoTotal) * 100, 1)) : 0;

                        $rendValor = !is_null($op->rendimiento_real)
                            ? (float) $op->rendimiento_real
                            : ($op->rendimiento_calculado > 0 ? (float) $op->rendimiento_calculado : null);
                        $rendConfirmado = !is_null($op->rendimiento_real);
                        $rendClass = is_null($rendValor)
                            ? 'text-slate-400'
                            : (($rendValor >= 90 && $rendValor <= 110) ? 'text-emerald-700 bg-emerald-50 border-emerald-200' : 'text-amber-700 bg-amber-50 border-amber-200');

                        $ubicacionCorta = null;
                        if ($op->posicion_archivo_fisico) {
                            $ubicacionCorta = trim(preg_replace('/\s+/', ' ', preg_replace(
                                ['/RACK\s*/i', '/NIVEL\s*0?/i', '/ARCHIVADOR\s*#?/i', '/SLOT\s*/i', '/\s*·\s*/'],
                                ['R ', 'N ', 'A ', 'S ', ' '],
                                $op->posicion_archivo_fisico
                            )));
                        }

                        $aptoDest = $op->estado !== 'BR DESTRUIDO' && !empty($op->fecha_destruccion_br) && $op->fecha_destruccion_br <= $cutoffDestruccion;
                        $searchBlob = mb_strtolower(
                            ($op->lote ?? '') . ' ' . ($op->op ?? '') . ' ' . ($op->numero_odm ?? '') . ' ' .
                            ($op->producto_nombre ?? '') . ' ' . ($op->forma_farmaceutica ?? '') . ' ' .
                            ($op->maquilador->nombre ?? '') . ' ' . ($op->posicion_archivo_fisico ?? '') . ' ' .
                            ($op->items ? $op->items->pluck('presentacion')->join(' ') . ' ' . $op->items->pluck('codigo_item')->join(' ') : ''),
                            'UTF-8'
                        );
                    @endphp
                    <tr data-search="{{ $searchBlob }}"
                        x-show="!search.trim() || ($el.dataset.search || '').includes(search.trim().toLowerCase())"
                        class="hover:bg-slate-50/90 transition-colors {{ $aptoDest ? 'bg-amber-50/25' : '' }}">

                        <!-- 1. Selector -->
                        <td class="px-3 py-3 text-center align-middle">
                            @if($op->estado !== 'BR DESTRUIDO')
                                <input type="checkbox"
                                       class="br-destroy-checkbox rounded border-slate-300 text-rose-600 focus:ring-rose-500 cursor-pointer"
                                       data-id="{{ $op->id }}"
                                       data-lote="{{ addslashes($op->lote ?? '') }}"
                                       data-op="{{ addslashes($op->op ?? '') }}"
                                       data-producto="{{ addslashes($op->producto_nombre ?? '') }}"
                                       data-ubicacion="{{ addslashes($op->posicion_archivo_fisico ?? 'Sin ubicación física') }}"
                                       :checked="isOrderSelected({{ $op->id }})"
                                       @change="toggleOrderSelection({ id: {{ $op->id }}, lote: '{{ addslashes($op->lote ?? '') }}', op: '{{ addslashes($op->op ?? '') }}', producto: '{{ addslashes($op->producto_nombre ?? '') }}', ubicacion: '{{ addslashes($op->posicion_archivo_fisico ?? 'Sin ubicación física') }}' })">
                            @else
                                <span class="text-rose-300" title="Batch Record ya destruido"><i class="fas fa-ban text-[11px]"></i></span>
                            @endif
                        </td>

                        <!-- 2. Lote / OP -->
                        <td class="px-3 py-3 whitespace-nowrap align-middle">
                            <a href="{{ route('maquila.show', $op->id) }}"
                               class="font-mono font-black text-cyan-900 bg-cyan-50 hover:bg-cyan-100 px-2 py-0.5 rounded-md border border-cyan-200/80 text-xs inline-block transition-colors">
                                {{ $op->lote }}
                            </a>
                            <div class="mt-1 flex items-center gap-1.5 text-[10px] font-mono text-slate-500">
                                <span>OP {{ $op->op ?: '—' }}</span>
                                @if($op->fecha_vencimiento)
                                    <span class="text-slate-300">·</span>
                                    <span title="Fecha de Vencimiento">V: {{ $op->fecha_vencimiento }}</span>
                                @endif
                            </div>
                            @if($aptoDest)
                                <span class="mt-1 inline-flex items-center px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[9px] font-black uppercase" title="Cumple retención ICA ({{ $op->fecha_destruccion_br }})">
                                    <i class="fas fa-fire-alt mr-1"></i> Destrucción ICA
                                </span>
                            @endif
                        </td>

                        <!-- 3. Producto & Presentaciones -->
                        <td class="px-3 py-3 align-middle max-w-[260px]">
                            <div class="font-bold text-slate-900 leading-snug truncate" title="{{ $op->producto_nombre }}">
                                {{ $op->producto_nombre }}
                            </div>
                            @if($op->forma_farmaceutica)
                                <div class="text-[10px] text-slate-400 font-semibold uppercase tracking-wide mt-0.5">
                                    {{ $op->forma_farmaceutica }}
                                </div>
                            @endif
                            @if($op->items && $op->items->isNotEmpty())
                                <div class="flex flex-wrap gap-1 mt-1">
                                    @foreach($op->items->take(2) as $item)
                                        <span class="inline-block px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200/80">
                                            {{ $item->presentacion ?? $item->codigo_item }}
                                        </span>
                                    @endforeach
                                    @if($op->items->count() > 2)
                                        <span class="inline-block px-1.5 py-0.5 rounded text-[10px] font-bold bg-cyan-50 text-cyan-800 border border-cyan-200"
                                              title="{{ $op->items->pluck('presentacion')->filter()->join(' · ') }}">
                                            +{{ $op->items->count() - 2 }}
                                        </span>
                                    @endif
                                </div>
                            @endif
                        </td>

                        <!-- 4. Maquilador -->
                        <td class="px-3 py-3 align-middle max-w-[165px]">
                            <div class="font-bold text-slate-700 text-xs truncate" title="{{ $op->maquilador->nombre ?? 'Sin Maquilador' }}">
                                {{ $op->maquilador->nombre ?? 'Sin Maquilador' }}
                            </div>
                        </td>

                        <!-- 5. Avance & Rendimiento (Unificado y visual) -->
                        <td class="px-3 py-3 align-middle min-w-[155px]">
                            <div class="flex items-center justify-between gap-2 text-[11px] font-mono">
                                <span class="text-slate-600" title="Entregadas / Teóricas">
                                    <strong class="text-slate-900">{{ number_format($entregadoTotal) }}</strong>
                                    <span class="text-slate-400">/ {{ number_format($teoricoTotal) }}</span>
                                </span>
                                @if(!is_null($rendValor))
                                    <span class="px-1.5 py-0.5 rounded-md border text-[10px] font-black {{ $rendClass }}"
                                          title="{{ $rendConfirmado ? 'Rendimiento final confirmado' : 'Rendimiento parcial calculado' }}">
                                        {{ number_format($rendValor, 1) }}%
                                    </span>
                                @else
                                    <span class="text-[10px] text-slate-300">—</span>
                                @endif
                            </div>
                            <div class="w-full bg-slate-100 rounded-full h-1.5 mt-1.5 overflow-hidden">
                                <div class="h-1.5 rounded-full transition-all {{ $pctEntrega >= 95 ? 'bg-emerald-500' : ($pctEntrega > 0 ? 'bg-cyan-500' : 'bg-slate-200') }}"
                                     style="width: {{ $pctEntrega }}%"></div>
                            </div>
                        </td>

                        <!-- 6. Estado & Ubicación -->
                        <td class="px-3 py-3 align-middle whitespace-nowrap">
                            <span class="px-2.5 py-0.5 rounded-lg text-[10px] font-black uppercase tracking-wide border {{ $op->estado_badge_class }} inline-flex items-center">
                                @if($op->estado_label === 'BR CERRADO')
                                    <i class="fas fa-check-circle text-emerald-600 mr-1 text-[9px]"></i>
                                @elseif($op->estado_label === 'OP EN PRODUCCION' || $op->estado_label === 'RECEPCIÓN PARCIAL')
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500 mr-1.5"></span>
                                @elseif($op->estado_label === 'BR DESTRUIDO')
                                    <i class="fas fa-fire-alt text-rose-500 mr-1 text-[9px]"></i>
                                @else
                                    <span class="w-1.5 h-1.5 rounded-full bg-current opacity-60 mr-1.5"></span>
                                @endif
                                {{ $op->estado_label }}
                            </span>
                            <div class="mt-1 font-mono text-[10px]">
                                @if($op->estado === 'BR DESTRUIDO')
                                    <span class="text-rose-600 font-bold">
                                        <i class="fas fa-archive mr-1"></i>Retirado ({{ $op->acta_destruccion_numero ?? 'Destruido' }})
                                    </span>
                                @elseif($ubicacionCorta)
                                    <span class="text-cyan-800 font-bold" title="{{ $op->posicion_archivo_fisico }}">
                                        <i class="fas fa-map-marker-alt text-cyan-500 mr-1"></i>{{ $ubicacionCorta }}
                                    </span>
                                @else
                                    <span class="text-slate-400 italic">Sin ubicación 3D</span>
                                @endif
                            </div>
                        </td>

                        <!-- 7. Acciones Compactas en 1 Sola Línea -->
                        <td class="px-3 py-3 text-right align-middle whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-1">
                                @if(!auth()->user()->hasRole(['calidad', 'CALIDAD']))
                                    @if($op->estado === 'OP CREADA' || $op->estado === 'borrador')
                                        <button @click="abrirModalEnviar({{ $op->id }}, '{{ $op->op }}')"
                                                class="px-2.5 py-1.5 rounded-lg text-[10px] font-black uppercase text-white bg-amber-500 hover:bg-amber-600 transition-all inline-flex items-center gap-1 shadow-sm"
                                                title="Enviar OP a Maquilador">
                                            <i class="fas fa-paper-plane text-[10px]"></i>
                                            <span>Enviar</span>
                                        </button>
                                    @elseif(in_array($op->estado, ['OP EN PRODUCCION', 'enviada_a_maquila', 'en_proceso', 'entrega_parcial']))
                                        <a href="{{ route('maquila.recepcion', $op->id) }}"
                                           class="px-2.5 py-1.5 rounded-lg text-[10px] font-black uppercase text-white bg-[#005889] hover:bg-cyan-600 transition-all inline-flex items-center gap-1 shadow-sm"
                                           title="Ingresar Producto Recibido">
                                            <i class="fas fa-truck-loading text-[10px]"></i>
                                            <span>Recibir</span>
                                        </a>
                                    @elseif($op->estado === 'OP TERMINADA - BR PENDIENTE' || $op->estado === 'completada_pendiente_liquidacion')
                                        <a href="{{ route('maquila.llegada_br_form', $op->id) }}"
                                           class="px-2.5 py-1.5 rounded-lg text-[10px] font-black uppercase text-white bg-purple-600 hover:bg-purple-700 transition-all inline-flex items-center gap-1 shadow-sm"
                                           title="Registrar Llegada Física del Batch Record">
                                            <i class="fas fa-file-medical text-[10px]"></i>
                                            <span>Llegada BR</span>
                                        </a>
                                    @elseif($op->estado === 'BR REVISION DT')
                                        <button @click="abrirModalRevisionDt({{ $op->id }}, '{{ $op->op }}')"
                                                class="px-2.5 py-1.5 rounded-lg text-[10px] font-black uppercase text-white bg-indigo-600 hover:bg-indigo-700 transition-all inline-flex items-center gap-1 shadow-sm"
                                                title="Revisión Dirección Técnica">
                                            <i class="fas fa-user-check text-[10px]"></i>
                                            <span>Rev. DT</span>
                                        </button>
                                    @endif
                                @endif

                                @if($op->estado === 'BR REVISION CALIDAD')
                                    <button @click="abrirModalRevisionQa({{ $op->id }}, '{{ $op->op }}')"
                                            class="px-2.5 py-1.5 rounded-lg text-[10px] font-black uppercase text-white bg-cyan-600 hover:bg-cyan-700 transition-all inline-flex items-center gap-1 shadow-sm"
                                            title="Emitir Dictamen de Calidad (QA)">
                                        <i class="fas fa-shield-alt text-[10px]"></i>
                                        <span>QA</span>
                                    </button>
                                @endif

                                @if($op->estado === 'BR DESTRUIDO' && $op->acta_destruccion_id)
                                    <a href="{{ route('maquila.acta_destruccion.show', $op->acta_destruccion_id) }}"
                                       class="w-7 h-7 rounded-lg text-rose-700 bg-rose-50 hover:bg-rose-600 hover:text-white border border-rose-200 inline-flex items-center justify-center transition-all"
                                       title="Ver Acta de Destrucción">
                                        <i class="fas fa-file-contract text-[11px]"></i>
                                    </a>
                                @endif

                                <!-- Radar 360° -->
                                <a href="{{ route('maquila.show', $op->id) }}"
                                   class="w-7 h-7 rounded-lg text-slate-700 bg-slate-100 hover:bg-slate-900 hover:text-white border border-slate-200 inline-flex items-center justify-center transition-all"
                                   title="Ver Radar 360° del Lote">
                                    <i class="fas fa-eye text-[11px]"></i>
                                </a>

                                @if(!auth()->user()->hasRole(['calidad', 'CALIDAD']))
                                    @if(empty($op->fecha_llegada_br) && !in_array($op->estado, ['OP TERMINADA - BR PENDIENTE', 'completada_pendiente_liquidacion', 'BR DESTRUIDO']))
                                        <a href="{{ route('maquila.llegada_br_form', $op->id) }}"
                                           class="w-7 h-7 rounded-lg text-purple-600 bg-purple-50 hover:bg-purple-600 hover:text-white border border-purple-200 inline-flex items-center justify-center transition-all"
                                           title="Registrar Llegada del BR y Ubicación 3D">
                                            <i class="fas fa-file-medical text-[11px]"></i>
                                        </a>
                                    @endif

                                    @if($op->estado !== 'BR DESTRUIDO')
                                        <button type="button"
                                                @click="abrirModalDestruccionIndividual({ id: {{ $op->id }}, lote: '{{ addslashes($op->lote ?? '') }}', op: '{{ addslashes($op->op ?? '') }}', producto: '{{ addslashes($op->producto_nombre ?? '') }}', ubicacion: '{{ addslashes($op->posicion_archivo_fisico ?? 'Sin ubicación física') }}' })"
                                                class="w-7 h-7 rounded-lg text-rose-600 bg-rose-50 hover:bg-rose-600 hover:text-white border border-rose-200 inline-flex items-center justify-center transition-all"
                                                title="Destruir Batch Record y Liberar Ubicación">
                                            <i class="fas fa-fire-alt text-[11px]"></i>
                                        </button>
                                    @endif

                                    <a href="{{ route('maquila.edit', $op->id) }}"
                                       class="w-7 h-7 rounded-lg text-slate-600 bg-white hover:bg-cyan-600 hover:text-white border border-slate-200 inline-flex items-center justify-center transition-all"
                                       title="Editar Expediente">
                                        <i class="fas fa-pen text-[10px]"></i>
                                    </a>

                                    @if(auth()->user()->isAdmin() || auth()->user()->hasRole(['admin', 'ADMIN', 'Administrador']))
                                        <button type="button"
                                                @click="confirmarEliminar({{ $op->id }}, '{{ addslashes($op->op ?? '') }}', '{{ addslashes($op->lote ?? '') }}')"
                                                class="w-7 h-7 rounded-lg text-red-600 bg-red-50 hover:bg-red-600 hover:text-white border border-red-200 inline-flex items-center justify-center transition-all"
                                                title="Eliminar Orden (Solo Admin)">
                                            <i class="fas fa-trash-alt text-[10px]"></i>
                                        </button>
                                    @endif
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-6 py-16 text-center text-slate-400">
                            <div class="flex flex-col items-center justify-center">
                                <div class="w-14 h-14 bg-slate-100 rounded-2xl flex items-center justify-center text-slate-300 mb-3">
                                    <i class="fas fa-folder-open text-2xl"></i>
                                </div>
                                <h4 class="font-display font-bold text-slate-700 text-sm">No se encontraron órdenes de maquila</h4>
                                <p class="text-xs text-slate-400 mt-1">Ajusta los filtros o crea una nueva orden de producción.</p>
                                <a href="{{ route('maquila.create') }}" class="mt-4 text-xs font-black text-cyan-600 hover:underline uppercase tracking-wider">
                                    + Crear nueva OP Maquila
                                </a>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @include('maquila.partials.dashboard-cards')

    <!-- Paginación compartida para ambas vistas -->
    @if($orders instanceof \Illuminate\Pagination\LengthAwarePaginator && $orders->hasPages())
        <div class="card-3d px-5 py-3.5 bg-white border border-slate-200/80 rounded-2xl flex flex-col sm:flex-row items-center justify-between gap-3">
            <div class="text-xs font-bold text-slate-600">
                Mostrando del <span class="font-mono text-cyan-700 font-black">{{ $orders->firstItem() }}</span> al <span class="font-mono text-cyan-700 font-black">{{ $orders->lastItem() }}</span> de <span class="font-mono font-black text-slate-900">{{ $orders->total() }}</span> órdenes
            </div>
            <div>
                {{ $orders->links() }}
            </div>
        </div>
    @endif

    @include('maquila.partials.dashboard-modals')
</div>

<script>
function maquilaDashboardApp(lotesProceso = [], ordersHistoricos = [], preloadedMap = {}) {
    let savedView = 'tabla';
    try {
        const stored = localStorage.getItem('aurotrace_maquila_view_mode');
        if (stored === 'tarjetas' || stored === 'tabla') savedView = stored;
    } catch (e) {}

    return {
        lotesProceso: lotesProceso,
        ordersHistoricos: ordersHistoricos,
        occupiedMap: preloadedMap,
        viewMode: savedView,
        tab: 'PROCESO',
        search: '{{ addslashes(request('buscar', '')) }}',
        statusFilter: 'TODOS',
        setViewMode(mode) {
            this.viewMode = mode;
            try { localStorage.setItem('aurotrace_maquila_view_mode', mode); } catch (e) {}
        },
        modalEditar: false,
        modalEnviar: false,
        modalRevisionDt: false,
        modalRevisionQa: false,
        modalLlegadaBr: false,
        modalDestruirBr: false,
        selectedOrders: [],
        destruirTargets: [],
        llegadaBrOrder: {},
        llegadaBrObs: '',
        guardandoLlegada: false,
        activeOpId: null,
        activeOpNumber: '',
        fechaCierreProduccion: '{{ date('Y-m-d') }}',
        fechaCierreCalidad: '{{ date('Y-m-d') }}',

        cumpleBusqueda(lote, op, odm, producto, forma, maquilador, ubica, items) {
            if (!this.search || this.search.trim() === '') return true;
            const term = this.search.toLowerCase().trim();
            const target = `${lote} ${op} ${odm} ${producto} ${forma} ${maquilador} ${ubica} ${items}`.toLowerCase();
            return target.includes(term);
        },
        activeTamanoLote: 0,
        activeFechaDestruccion: '',
        activeLote: '',
        activeProducto: '',

        llegadaBrNivel: 1,
        llegadaBrCara: 'VISIBLE',
        llegadaBrArchivador: null,
        llegadaBrSlot: 1,
        llegadaBrPosicion: '',
        archiveOccupiedMap: {},
        archiveLoading: false,

        verMaquetaEdicion: false,
        formEditar: {
            id: null,
            op: '',
            lote: '',
            producto_nombre: '',
            maquilador_id: '',
            tamano_lote: 0,
            observaciones: '',
            fecha_fabricacion: '',
            fecha_vencimiento: '',
            fecha_llegada_br: '',
            fecha_revision_dt: '',
            fecha_liberacion_br: '',
            archivador_numero: '',
            posicion_archivo_fisico: ''
        },
        maquiladoresLista: [],

        abrirModalEnviar(id, opNumber) {
            this.activeOpId = id;
            this.activeOpNumber = opNumber;
            this.modalEnviar = true;
        },

        isOrderSelected(id) {
            return this.selectedOrders.some(o => o.id === id);
        },

        toggleOrderSelection(orderObj) {
            const idx = this.selectedOrders.findIndex(o => o.id === orderObj.id);
            if (idx >= 0) {
                this.selectedOrders.splice(idx, 1);
            } else {
                this.selectedOrders.push(orderObj);
            }
        },

        toggleAllVisible(checked) {
            if (!checked) {
                this.selectedOrders = [];
                return;
            }
            const list = [];
            document.querySelectorAll('.br-destroy-checkbox').forEach(cb => {
                const row = cb.closest('tr');
                if (row && row.style.display !== 'none') {
                    list.push({
                        id: parseInt(cb.dataset.id, 10),
                        lote: cb.dataset.lote || '',
                        op: cb.dataset.op || '',
                        producto: cb.dataset.producto || '',
                        ubicacion: cb.dataset.ubicacion || 'Sin ubicación física'
                    });
                }
            });
            this.selectedOrders = list;
        },

        abrirModalDestruccionMasiva() {
            if (this.selectedOrders.length === 0) {
                alert('Seleccione al menos un Batch Record en la tabla usando las casillas de la izquierda, o use el botón de destruir en la fila del lote.');
                return;
            }
            this.destruirTargets = [...this.selectedOrders];
            this.modalDestruirBr = true;
        },

        abrirModalDestruccionIndividual(orderObj) {
            this.destruirTargets = [orderObj];
            this.modalDestruirBr = true;
        },

        abrirModalLlegadaBr(id, opNumber, tamanoLote, fechaDestruccion, lote, producto) {
            this.activeOpId = id;
            this.activeOpNumber = opNumber || '';
            this.activeTamanoLote = tamanoLote || 0;
            this.activeFechaDestruccion = fechaDestruccion || '';
            this.activeLote = lote || '';
            this.activeProducto = producto || '';
            this.llegadaBrPosicion = '';
            this.llegadaBrArchivador = null;
            this.llegadaBrSlot = 1;
            this.modalLlegadaBr = true;

            this.initLlegadaBrSelector();
        },

        initLlegadaBrSelector() {
            this.archiveLoading = true;
            fetch('/api/archive-locations/occupied', {
                headers: { 'Accept': 'application/json' }
            })
            .then(r => r.json())
            .then(data => {
                this.archiveLoading = false;
                if (data && data.occupied) {
                    this.archiveOccupiedMap = data.occupied;
                }
                if (!this.llegadaBrPosicion) {
                    this.sugerirPrimerSlotLibre();
                }
            })
            .catch(err => {
                this.archiveLoading = false;
                console.error('Error cargando slots ocupados:', err);
                if (!this.llegadaBrPosicion) {
                    this.sugerirPrimerSlotLibre();
                }
            });
        },

        getArchivadoresNivel() {
            const list = [];
            const base = (this.llegadaBrNivel - 1) * 42;
            const isVisible = (this.llegadaBrCara === 'VISIBLE');
            for (let i = 0; i < 21; i++) {
                const num = base + (i * 2 + (isVisible ? 1 : 2));
                list.push(num);
            }
            return list;
        },

        isSlotOccupied(archNum, slot) {
            const key = `${archNum}_${slot}`;
            const occ = this.archiveOccupiedMap[key];
            if (!occ) return false;
            if (this.activeLote && occ.lote && occ.lote.toUpperCase().trim() === this.activeLote.toUpperCase().trim()) {
                return false;
            }
            if (this.activeOpId && occ.order_id == this.activeOpId) {
                return false;
            }
            return true;
        },

        getSlotTooltip(archNum, slot) {
            const key = `${archNum}_${slot}`;
            const occ = this.archiveOccupiedMap[key];
            if (this.isSlotOccupied(archNum, slot)) {
                return `OCUPADO: Lote ${occ.lote} (OP: ${occ.op || 'N/A'})`;
            }
            if (occ) {
                return `ASIGNADO A ESTA ORDEN: Slot ${slot}`;
            }
            return `DISPONIBLE: Archivador #${archNum} · Slot ${slot}`;
        },

        getSlotClass(archNum, slot) {
            const isSelected = (this.llegadaBrArchivador === archNum && this.llegadaBrSlot === slot);
            if (isSelected) {
                return 'bg-emerald-400 text-slate-950 font-black ring-2 ring-emerald-300 shadow-[0_0_12px_#10B981] scale-110 z-10';
            }
            if (this.isSlotOccupied(archNum, slot)) {
                return 'bg-red-950/80 text-red-400 border border-red-700/60 opacity-60 cursor-not-allowed';
            }
            return 'bg-slate-800 text-slate-300 hover:bg-cyan-600 hover:text-white font-bold cursor-pointer';
        },

        seleccionarSlot(archNum, slot) {
            if (this.isSlotOccupied(archNum, slot)) {
                const key = `${archNum}_${slot}`;
                const occ = this.archiveOccupiedMap[key];
                if (window.Swal) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Slot Ocupado',
                        text: `El Slot ${slot} del Archivador #${archNum} ya está ocupado por el lote ${occ.lote}. Seleccione un slot disponible.`,
                        confirmButtonColor: '#005889'
                    });
                } else {
                    alert(`El Slot ${slot} del Archivador #${archNum} ya está ocupado por el lote ${occ.lote}.`);
                }
                return;
            }

            this.llegadaBrArchivador = archNum;
            this.llegadaBrSlot = slot;
            this.llegadaBrNivel = Math.ceil(archNum / 42);
            this.llegadaBrCara = (archNum % 2 !== 0) ? 'VISIBLE' : 'POSTERIOR';
            this.llegadaBrPosicion = `RACK 1 · NIVEL 0${this.llegadaBrNivel} · ARCHIVADOR #${archNum} · SLOT ${slot}`;
        },

        sugerirPrimerSlotLibre() {
            for (let n = 1; n <= 5; n++) {
                const base = (n - 1) * 42;
                // Primero impares (frente)
                for (let i = 0; i < 21; i++) {
                    const arch = base + (i * 2 + 1);
                    for (let s = 1; s <= 4; s++) {
                        if (!this.isSlotOccupied(arch, s)) {
                            this.llegadaBrNivel = n;
                            this.llegadaBrCara = 'VISIBLE';
                            this.seleccionarSlot(arch, s);
                            return;
                        }
                    }
                }
                // Luego pares (atrás)
                for (let i = 0; i < 21; i++) {
                    const arch = base + (i * 2 + 2);
                    for (let s = 1; s <= 4; s++) {
                        if (!this.isSlotOccupied(arch, s)) {
                            this.llegadaBrNivel = n;
                            this.llegadaBrCara = 'POSTERIOR';
                            this.seleccionarSlot(arch, s);
                            return;
                        }
                    }
                }
            }
        },

        abrirModalRevisionDt(id, opNumber) {
            this.activeOpId = id;
            this.activeOpNumber = opNumber;
            this.fechaCierreProduccion = '{{ date('Y-m-d') }}';
            this.modalRevisionDt = true;
        },

        abrirModalRevisionQa(id, opNumber) {
            this.activeOpId = id;
            this.activeOpNumber = opNumber;
            this.fechaCierreCalidad = '{{ date('Y-m-d') }}';
            this.modalRevisionQa = true;
        },

        abrirModalEditar(opOrId) {
            this.verMaquetaEdicion = false;
            let opId = (typeof opOrId === 'object' && opOrId !== null) ? opOrId.id : opOrId;
            let opObj = (typeof opOrId === 'object' && opOrId !== null) ? opOrId : {};

            this.formEditar = {
                id: opId,
                op: opObj.op || '',
                lote: opObj.lote || '',
                producto_nombre: opObj.producto_nombre || '',
                maquilador_id: opObj.maquilador_id || '',
                tamano_lote: opObj.tamano_lote || 0,
                observaciones: opObj.observaciones || '',
                fecha_fabricacion: opObj.fecha_fabricacion || '',
                fecha_vencimiento: opObj.fecha_vencimiento || '',
                fecha_llegada_br: opObj.fecha_llegada_br ? String(opObj.fecha_llegada_br).substring(0, 10) : '',
                fecha_revision_dt: opObj.fecha_revision_dt ? String(opObj.fecha_revision_dt).substring(0, 10) : '',
                fecha_liberacion_br: opObj.fecha_liberacion_br ? String(opObj.fecha_liberacion_br).substring(0, 10) : '',
                archivador_numero: '',
                posicion_archivo_fisico: opObj.posicion_archivo_fisico || ''
            };

            fetch(`/maquilas/${opId}/editar`, { headers: { 'Accept': 'application/json' } })
                .then(r => r.json())
                .then(data => {
                    if (data.success) {
                        this.maquiladoresLista = data.maquiladores || [];
                        if (data.order) {
                            this.formEditar.op = data.order.op || this.formEditar.op;
                            this.formEditar.lote = data.order.lote || this.formEditar.lote;
                            this.formEditar.producto_nombre = data.order.producto_nombre || this.formEditar.producto_nombre;
                            this.formEditar.maquilador_id = data.order.maquilador_id || this.formEditar.maquilador_id;
                            this.formEditar.tamano_lote = data.order.tamano_lote || this.formEditar.tamano_lote;
                            this.formEditar.observaciones = data.order.observaciones || this.formEditar.observaciones;
                            this.formEditar.fecha_fabricacion = data.order.fecha_fabricacion || this.formEditar.fecha_fabricacion;
                            this.formEditar.fecha_vencimiento = data.order.fecha_vencimiento || this.formEditar.fecha_vencimiento;
                            this.formEditar.fecha_revision_dt = data.order.fecha_revision_dt ? String(data.order.fecha_revision_dt).substring(0, 10) : this.formEditar.fecha_revision_dt;
                            this.formEditar.fecha_liberacion_br = data.order.fecha_liberacion_br ? String(data.order.fecha_liberacion_br).substring(0, 10) : this.formEditar.fecha_liberacion_br;
                            this.formEditar.posicion_archivo_fisico = data.order.posicion_archivo_fisico || this.formEditar.posicion_archivo_fisico;
                        }
                        if (data.archive_location) {
                            this.formEditar.archivador_numero = data.archive_location.archivador_numero || '';
                        }
                    }
                })
                .catch(err => console.error(err));

            this.modalEditar = true;
        },

        confirmarEliminar(id, op, lote) {
            if (window.Swal) {
                Swal.fire({
                    title: '¿Eliminar Orden de Producción?',
                    text: `¿Está seguro de eliminar la OP #${op} (Lote: ${lote})? Esta acción no se puede deshacer y liberará la ubicación asignada en el archivo físico.`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#DC2626',
                    cancelButtonColor: '#64748B',
                    confirmButtonText: 'Sí, eliminar',
                    cancelButtonText: 'Cancelar'
                }).then((result) => {
                    if (result.isConfirmed) {
                        this.eliminarOrden(id);
                    }
                });
            } else {
                if (confirm(`¿Está seguro de eliminar la OP #${op} (Lote: ${lote})?`)) {
                    this.eliminarOrden(id);
                }
            }
        },

        eliminarOrden(id) {
            fetch(`/maquilas/${id}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                }
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    if (window.Swal) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Orden Eliminada',
                            text: data.message || 'La orden de producción fue eliminada con éxito.',
                            confirmButtonColor: '#005889'
                        }).then(() => location.reload());
                    } else {
                        alert(data.message || 'Orden eliminada');
                        location.reload();
                    }
                } else {
                    if (window.Swal) {
                        Swal.fire('Error', data.message || 'No se pudo eliminar la orden.', 'error');
                    } else {
                        alert(data.message || 'Error al eliminar');
                    }
                }
            })
            .catch(err => {
                console.error(err);
                alert('Error al eliminar la orden de producción.');
            });
        },

        guardarEdicion() {
            fetch(`/maquilas/${this.formEditar.id}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(this.formEditar)
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    this.modalEditar = false;
                    if (window.Swal) {
                        Swal.fire('Actualizado', data.message, 'success').then(() => location.reload());
                    } else {
                        alert(data.message);
                        location.reload();
                    }
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(err => alert('Error al guardar: ' + err));
        }
    };
}
</script>
@endsection
