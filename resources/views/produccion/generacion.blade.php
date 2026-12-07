@extends('layouts.app')

@section('header_title', 'Producción — Generación de Órdenes de Producción')

@section('content')
<div class="w-full space-y-6" x-data="generacionOpApp()">

    <!-- Barra de Navegación del Módulo PRODUCCIÓN -->
    <div class="card-3d p-4 border border-slate-200/80 bg-white flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex items-center space-x-3">
            <div class="w-3 h-8 bg-gradient-to-b from-sky-500 to-aurofarma rounded-full shadow-3d-cyan"></div>
            <div>
                <h1 class="font-display text-2xl font-black text-slate-800 tracking-tight">Generación de Órdenes de Producción</h1>
                <p class="text-xs text-slate-500 font-medium">Órdenes aprobadas desde Planeación listas para asignar OP, ODM, Lote, Fechas y SDM por presentación</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('produccion.dashboard') }}"
               class="px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200">
                <i class="fas fa-chart-gantt mr-1"></i> Dashboard
            </a>
            <a href="{{ route('produccion.calendario') }}"
               class="px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-teal-50 text-teal-700 hover:bg-teal-100 border border-teal-200">
                <i class="fas fa-calendar-days mr-1"></i> Calendario
            </a>
            <a href="{{ route('produccion.planeacion') }}"
               class="px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200">
                <i class="fas fa-calendar-alt mr-1"></i> Planeación ({{ $stats['planeadas'] }})
            </a>
            <a href="{{ route('produccion.generacion') }}"
               class="px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-sky-600 text-white shadow-sm">
                <i class="fas fa-cogs mr-1"></i> Generación ({{ $stats['por_generar'] }})
            </a>
            <a href="{{ route('maquila.index') }}"
               class="px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-cyan-50 text-cyan-800 hover:bg-cyan-100 border border-cyan-200">
                <i class="fas fa-industry mr-1"></i> Control Órdenes
            </a>
        </div>
    </div>

    <!-- Alertas -->
    @if (session('error'))
        <div class="p-4 rounded-2xl bg-red-50 border border-red-200 text-red-800 shadow-sm flex items-center space-x-3">
            <i class="fas fa-exclamation-triangle text-red-600"></i>
            <span class="text-xs font-bold">{{ session('error') }}</span>
        </div>
    @endif
    @if (session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 shadow-sm flex items-center space-x-3">
            <i class="fas fa-check-circle text-emerald-600"></i>
            <span class="text-xs font-bold">{{ session('success') }}</span>
        </div>
    @endif
    @if ($errors->any())
        <div class="p-4 rounded-2xl bg-red-50 border border-red-200 text-red-800 shadow-sm">
            <p class="font-bold text-xs mb-1">Revise los datos para generar la OP:</p>
            <ul class="list-disc list-inside text-xs space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- KPIs de Generación -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="card-3d p-4 bg-white border border-sky-200">
            <p class="text-[10px] font-black uppercase tracking-wider text-sky-600">Listas para Generar OP</p>
            <p class="font-display text-2xl font-black text-slate-900 mt-1">{{ $stats['por_generar'] }}</p>
        </div>
        <a href="{{ route('produccion.planeacion') }}" class="card-3d p-4 bg-white border border-indigo-100 hover:border-indigo-300">
            <p class="text-[10px] font-black uppercase tracking-wider text-indigo-600">Aún en Planeación</p>
            <p class="font-display text-2xl font-black text-slate-900 mt-1">{{ $stats['planeadas'] }}</p>
        </a>
        <a href="{{ route('maquila.index', ['estado' => 'creada']) }}" class="card-3d p-4 bg-white border border-emerald-100 hover:border-emerald-300">
            <p class="text-[10px] font-black uppercase tracking-wider text-emerald-600">OPs Creadas en Control</p>
            <p class="font-display text-2xl font-black text-slate-900 mt-1">{{ $stats['op_creadas'] }}</p>
        </a>
    </div>

    <!-- Filtros -->
    <div class="card-3d p-4 border border-slate-200/80 bg-white">
        <form method="GET" action="{{ route('produccion.generacion') }}" class="flex flex-wrap items-center gap-3">
            <div class="relative flex-1 min-w-[220px]">
                <i class="fas fa-search absolute left-3 top-2.5 text-slate-400 text-xs"></i>
                <input type="text" name="buscar" value="{{ request('buscar') }}" placeholder="Buscar producto, ítem, presentación, maquilador..."
                       class="w-full pl-8 pr-3 py-2 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-bold text-slate-800">
            </div>
            <select name="maquilador_id" class="px-3 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-700">
                <option value="">Todos los Maquiladores</option>
                @foreach($maquiladores as $m)
                    <option value="{{ $m->id }}" {{ request('maquilador_id') == $m->id ? 'selected' : '' }}>{{ $m->nombre }}</option>
                @endforeach
            </select>
            <button type="submit" class="px-4 py-2 rounded-xl text-xs font-black uppercase bg-slate-900 text-white hover:bg-slate-800">
                Filtrar
            </button>
        </form>
    </div>

    <!-- Listado de Órdenes Listas para Generar -->
    <div class="card-3d border border-slate-200/80 bg-white overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left">
                <thead class="bg-slate-900 text-white text-[10px] font-black uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-3.5">Fecha Plan.</th>
                        <th class="px-4 py-3.5">Prioridad</th>
                        <th class="px-4 py-3.5">Producto & Forma</th>
                        <th class="px-4 py-3.5">Maquilador</th>
                        <th class="px-4 py-3.5">Tamaño Lote</th>
                        <th class="px-4 py-3.5">Vigencia</th>
                        <th class="px-4 py-3.5">Presentaciones</th>
                        <th class="px-4 py-3.5 text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white text-xs">
                    @forelse($ordenesPorGenerar as $ord)
                        @php
                            $orderPayload = [
                                'id' => $ord->id,
                                'producto_nombre' => $ord->producto_nombre,
                                'forma_farmaceutica' => $ord->forma_farmaceutica,
                                'maquilador' => $ord->maquilador->nombre ?? 'Sin Maquilador',
                                'tamano_lote' => $ord->tamano_lote,
                                'unidad_medida' => $ord->unidad_medida,
                                'vigencia_meses' => $ord->vigencia_meses ?: 24,
                                'prioridad' => strtoupper($ord->prioridad ?? 'MEDIA'),
                                'fecha_planeacion' => $ord->fecha_planeacion ? $ord->fecha_planeacion->format('Y-m-d') : '',
                                'observaciones' => $ord->observaciones ?? '',
                                'lote_sugerido' => $loteSuggestions[$ord->id] ?? '',
                                'odm_sugerido' => $nextOdmSuggestion,
                                'action_url' => route('produccion.generacion.generar_op', $ord->id),
                                'items' => $ord->items->map(fn($it) => [
                                    'id' => $it->id,
                                    'codigo_item' => $it->codigo_item,
                                    'presentacion' => $it->presentacion,
                                    'cantidad_programada' => $it->cantidad_programada,
                                    'unidad_medida' => $it->unidad_medida,
                                    'sdm' => $it->sdm ?? '',
                                ])->values()->all(),
                            ];
                        @endphp
                        <tr class="hover:bg-sky-50/40 transition-colors">
                            <td class="px-4 py-3.5 whitespace-nowrap font-mono font-bold text-slate-700">
                                {{ $ord->fecha_planeacion ? $ord->fecha_planeacion->format('Y-m-d') : '—' }}
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-lg text-[10px] font-black uppercase border {{ $ord->prioridad_badge_class }}">
                                    {{ strtoupper($ord->prioridad ?? 'MEDIA') }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5">
                                <p class="font-black text-slate-900 uppercase">{{ $ord->producto_nombre }}</p>
                                <p class="text-[10px] text-slate-500 font-semibold uppercase">{{ $ord->forma_farmaceutica ?: '—' }}</p>
                            </td>
                            <td class="px-4 py-3.5 font-bold text-slate-800">
                                {{ $ord->maquilador->nombre ?? 'Sin Maquilador' }}
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap font-mono font-black text-emerald-800">
                                {{ number_format((float)$ord->tamano_lote, 3) }} {{ $ord->unidad_medida }}
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap font-mono font-bold text-slate-700">
                                {{ $ord->vigencia_meses }} meses
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="flex flex-col gap-1">
                                    @foreach($ord->items as $it)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-[10px] font-bold text-slate-700">
                                            <strong class="font-mono text-cyan-800 mr-1">{{ $it->codigo_item }}</strong>
                                            {{ $it->presentacion }} · {{ number_format((float)$it->cantidad_programada, 0) }} {{ $it->unidad_medida }}
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap text-center">
                                @if(!auth()->user()->isQualityUser() || auth()->user()->isAdmin())
                                <div class="flex items-center justify-center gap-2">
                                    <button type="button"
                                            @click="abrirModalGenerar({{ \Illuminate\Support\Js::from($orderPayload) }})"
                                            class="px-4 py-2 rounded-xl text-[11px] font-black uppercase tracking-wider text-white bg-gradient-to-r from-[#005889] to-[#06B6D4] shadow-3d-button hover:shadow-3d-cyan transition-all">
                                        <i class="fas fa-file-signature mr-1"></i> Generar OP
                                    </button>
                                    <form action="{{ route('produccion.generacion.devolver', $ord->id) }}" method="POST"
                                          onsubmit="return confirm('¿Devolver esta orden a Planeación?');">
                                        @csrf
                                        <button type="submit" class="p-2 rounded-lg text-slate-400 hover:text-indigo-600 hover:bg-indigo-50" title="Devolver a Planeación">
                                            <i class="fas fa-undo text-xs"></i>
                                        </button>
                                    </form>
                                </div>
                                @else
                                    <span class="text-[10px] text-slate-400 font-bold">Solo lectura</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center text-slate-400 text-xs font-semibold">
                                No hay órdenes pendientes de generación. Envía órdenes desde <a href="{{ route('produccion.planeacion') }}" class="text-indigo-600 underline font-bold">Planeación</a> con el botón "Generar".
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($ordenesPorGenerar->hasPages())
            <div class="p-4 border-t border-slate-100">
                {{ $ordenesPorGenerar->links() }}
            </div>
        @endif
    </div>

    <!-- MODAL: Generar OP (Precargado con datos de Planeación + Datos de Emisión + SDM por presentación) -->
    <div x-show="modalAbierto" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/70 backdrop-blur-sm p-4 overflow-y-auto">
        <div @click.away="modalAbierto = false" class="bg-white rounded-3xl shadow-2xl border border-slate-200 w-full max-w-4xl overflow-hidden my-auto">
            <!-- Header Modal -->
            <div class="px-6 py-4 bg-gradient-to-r from-slate-900 via-[#003B5C] to-[#005889] text-white flex items-center justify-between">
                <div class="flex items-center space-x-3">
                    <div class="w-9 h-9 rounded-xl bg-cyan-500/20 border border-cyan-400/40 flex items-center justify-center text-cyan-300">
                        <i class="fas fa-file-invoice"></i>
                    </div>
                    <div>
                        <h3 class="font-display text-lg font-black tracking-tight">Generar Orden de Producción (OP CREADA)</h3>
                        <p class="text-[11px] text-cyan-200">Complete los datos oficiales de emisión y los números de SDM por presentación</p>
                    </div>
                </div>
                <button type="button" @click="modalAbierto = false" class="text-slate-300 hover:text-white p-1">
                    <i class="fas fa-times text-lg"></i>
                </button>
            </div>

            <form :action="ordenActual.action_url" method="POST" class="p-6 space-y-5 max-h-[82vh] overflow-y-auto">
                @csrf

                <!-- Resumen Precargado de Planeación -->
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                    <div class="col-span-2">
                        <span class="text-[10px] font-black uppercase text-slate-400 block">Producto</span>
                        <span class="font-black text-slate-900 uppercase" x-text="ordenActual.producto_nombre"></span>
                        <span class="block text-[10px] font-bold text-slate-500 uppercase" x-text="ordenActual.forma_farmaceutica || '—'"></span>
                    </div>
                    <div>
                        <span class="text-[10px] font-black uppercase text-slate-400 block">Maquilador</span>
                        <span class="font-bold text-slate-800" x-text="ordenActual.maquilador"></span>
                    </div>
                    <div>
                        <span class="text-[10px] font-black uppercase text-slate-400 block">Tamaño Lote / Vigencia</span>
                        <span class="font-mono font-black text-emerald-700" x-text="ordenActual.tamano_lote + ' ' + ordenActual.unidad_medida"></span>
                        <span class="block text-[10px] font-mono text-slate-500" x-text="ordenActual.vigencia_meses + ' meses · ' + ordenActual.prioridad"></span>
                    </div>
                </div>

                <!-- Campos Requeridos para Generar OP -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <!-- Fecha de creación de OP -->
                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                            Fecha Creación OP <span class="text-red-500">*</span>
                        </label>
                        <input type="date" name="fecha_creacion" required x-model="form.fecha_creacion"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-bold text-slate-800">
                    </div>

                    <!-- Número de OP -->
                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                            Número de OP <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="op" required x-model="form.op" placeholder="Ej: OP-2026-001"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-black text-slate-900 uppercase">
                    </div>

                    <!-- Número de ODM -->
                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                            Número de ODM <span class="text-red-500">*</span>
                        </label>
                        <div class="flex items-stretch rounded-xl overflow-hidden border border-slate-300 focus-within:border-cyan-500 bg-white">
                            <span class="inline-flex items-center px-2.5 bg-slate-100 text-slate-700 font-mono font-black text-xs border-r border-slate-300">ODM-</span>
                            <input type="text" name="numero_odm_valor" required x-model="form.numero_odm_valor" placeholder="2026-001"
                                   class="min-w-0 flex-1 px-2.5 py-2 text-xs font-mono font-black text-cyan-800 uppercase focus:outline-none">
                        </div>
                    </div>

                    <!-- Número de Lote -->
                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                            Número de Lote <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="lote" required x-model="form.lote" placeholder="Ej: 612AU01"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-mono font-black text-cyan-900 uppercase">
                    </div>

                    <!-- Fecha de Fabricación -->
                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                            Fecha Fabricación (AAAA-MM) <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="fecha_fabricacion" required pattern="\d{4}-\d{2}"
                               x-model="form.fecha_fabricacion" @input="calcularFechas()"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-mono font-bold text-center text-slate-800">
                    </div>

                    <!-- Fecha de Vencimiento -->
                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                            Fecha Vencimiento (AAAA-MM) <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="fecha_vencimiento" required pattern="\d{4}-\d{2}"
                               x-model="form.fecha_vencimiento" @input="calcularDestruccion()"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-cyan-50/60 focus:border-cyan-500 text-xs font-mono font-bold text-center text-slate-900">
                    </div>

                    <!-- Destrucción de BR -->
                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                            Destrucción de BR (+1 año)
                        </label>
                        <input type="text" name="fecha_destruccion_br" readonly x-model="form.fecha_destruccion_br"
                               class="w-full px-3 py-2 rounded-xl border border-amber-300 bg-amber-50 text-xs font-mono font-black text-amber-950 text-center cursor-not-allowed">
                    </div>

                    <!-- Observaciones -->
                    <div class="sm:col-span-2 lg:col-span-4">
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                            Observaciones
                        </label>
                        <textarea name="observaciones" rows="2" x-model="form.observaciones"
                                  class="w-full px-3 py-2 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-medium text-slate-800"></textarea>
                    </div>
                </div>

                <!-- Presentaciones con campo SDM por cada una -->
                <div class="space-y-2">
                    <h4 class="text-xs font-black uppercase tracking-wider text-slate-700 flex items-center">
                        <i class="fas fa-boxes text-emerald-600 mr-1.5"></i>
                        Presentaciones — Asigne el Número de SDM a cada presentación
                    </h4>
                    <div class="overflow-x-auto rounded-2xl border border-slate-200">
                        <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                            <thead class="bg-slate-900 text-white text-[10px] font-black uppercase">
                                <tr>
                                    <th class="px-3 py-2.5 text-cyan-300">Código Ítem</th>
                                    <th class="px-3 py-2.5">Presentación</th>
                                    <th class="px-3 py-2.5 text-right">Cantidad</th>
                                    <th class="px-3 py-2.5">Número de SDM</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 bg-white">
                                <template x-for="item in ordenActual.items" :key="item.id">
                                    <tr>
                                        <td class="px-3 py-2.5 font-mono font-black text-cyan-900" x-text="item.codigo_item"></td>
                                        <td class="px-3 py-2.5 font-bold text-slate-800 uppercase" x-text="item.presentacion"></td>
                                        <td class="px-3 py-2.5 font-mono font-bold text-right text-slate-700" x-text="item.cantidad_programada + ' ' + item.unidad_medida"></td>
                                        <td class="px-3 py-2.5">
                                            <input type="text" :name="'items[' + item.id + '][sdm]'"
                                                   x-model="item.sdm"
                                                   placeholder="Ej: SDM-001"
                                                   class="w-40 px-3 py-1.5 rounded-lg border border-slate-300 focus:border-cyan-500 font-mono text-xs font-black text-slate-800 uppercase">
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Footer Modal -->
                <div class="flex items-center justify-between pt-4 border-t border-slate-100">
                    <span class="text-xs text-slate-500 font-medium">
                        Al confirmar pasará a <strong class="text-slate-900">OP CREADA</strong> en <strong>Control Órdenes de Producción</strong>.
                    </span>
                    <div class="flex items-center space-x-2.5">
                        <button type="button" @click="modalAbierto = false"
                                class="px-4 py-2 rounded-xl text-xs font-black uppercase text-slate-600 hover:bg-slate-100">
                            Cancelar
                        </button>
                        <button type="submit"
                                class="px-6 py-2.5 rounded-xl text-xs font-black uppercase tracking-wider text-white bg-gradient-to-r from-[#005889] to-[#06B6D4] shadow-3d-button hover:shadow-3d-cyan">
                            <i class="fas fa-check-circle mr-1.5"></i> Confirmar y Generar OP
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function generacionOpApp() {
    return {
        modalAbierto: false,
        ordenActual: {
            id: null,
            producto_nombre: '',
            forma_farmaceutica: '',
            maquilador: '',
            tamano_lote: 0,
            unidad_medida: 'KG',
            vigencia_meses: 24,
            prioridad: 'MEDIA',
            action_url: '',
            items: []
        },
        form: {
            fecha_creacion: @json(date('Y-m-d')),
            op: '',
            numero_odm_valor: '',
            lote: '',
            fecha_fabricacion: @json(date('Y-m')),
            fecha_vencimiento: '',
            fecha_destruccion_br: '',
            observaciones: ''
        },

        abrirModalGenerar(payload) {
            this.ordenActual = JSON.parse(JSON.stringify(payload));
            this.form.fecha_creacion = @json(date('Y-m-d'));
            this.form.op = '';
            this.form.numero_odm_valor = payload.odm_sugerido || '';
            this.form.lote = payload.lote_sugerido || '';
            this.form.fecha_fabricacion = @json(date('Y-m'));
            this.form.observaciones = payload.observaciones || '';
            this.calcularFechas();
            this.modalAbierto = true;
        },

        calcularFechas() {
            if (!this.form.fecha_fabricacion) return;
            const parts = this.form.fecha_fabricacion.split('-');
            if (parts.length !== 2) return;
            const y = parseInt(parts[0], 10);
            const m = parseInt(parts[1], 10);
            const vig = parseInt(this.ordenActual.vigencia_meses, 10) || 24;
            if (isNaN(y) || isNaN(m)) return;

            const totalMonths = (y * 12) + (m - 1) + vig;
            const expY = Math.floor(totalMonths / 12);
            const expM = (totalMonths % 12) + 1;
            this.form.fecha_vencimiento = `${expY}-${String(expM).padStart(2, '0')}`;

            const destMonths = totalMonths + 12;
            const destY = Math.floor(destMonths / 12);
            const destM = (destMonths % 12) + 1;
            this.form.fecha_destruccion_br = `${destY}-${String(destM).padStart(2, '0')}`;
        },

        calcularDestruccion() {
            if (!this.form.fecha_vencimiento) return;
            const parts = this.form.fecha_vencimiento.split('-');
            if (parts.length < 2) return;
            const y = parseInt(parts[0], 10);
            const m = parseInt(parts[1], 10);
            if (isNaN(y) || isNaN(m)) return;
            this.form.fecha_destruccion_br = `${y + 1}-${String(m).padStart(2, '0')}`;
        }
    };
}
</script>
@endsection
