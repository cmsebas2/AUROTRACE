@extends('layouts.app')

@section('header_title', 'Producción — Planeación de Producción')

@section('content')
<div class="w-full space-y-6" x-data="planeacionProduccionApp()">

    <!-- Barra de Navegación del Módulo PRODUCCIÓN -->
    <div class="card-3d p-4 border border-slate-200/80 bg-white flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="flex items-center space-x-3">
            <div class="w-3 h-8 bg-gradient-to-b from-indigo-500 to-cyan-600 rounded-full shadow-3d-cyan"></div>
            <div>
                <h1 class="font-display text-2xl font-black text-slate-800 tracking-tight">Planeación de Producción</h1>
                <p class="text-xs text-slate-500 font-medium">Mapeo maestro de lotes por maquilador, prioridad y cálculo automático de tamaño de lote (L / KG)</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('produccion.dashboard') }}"
               class="px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition-all">
                <i class="fas fa-chart-gantt mr-1"></i> Dashboard
            </a>
            <a href="{{ route('produccion.calendario') }}"
               class="px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-teal-50 text-teal-700 hover:bg-teal-100 border border-teal-200 transition-all">
                <i class="fas fa-calendar-days mr-1"></i> Calendario
            </a>
            <a href="{{ route('produccion.planeacion') }}"
               class="px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-indigo-600 text-white shadow-sm">
                <i class="fas fa-calendar-alt mr-1"></i> Planeación ({{ $stats['total'] }})
            </a>
            <a href="{{ route('produccion.generacion') }}"
               class="px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-sky-50 text-sky-700 hover:bg-sky-100 border border-sky-200 transition-all">
                <i class="fas fa-cogs mr-1"></i> Generación ({{ $stats['en_generacion'] }})
            </a>
            <a href="{{ route('maquila.index') }}"
               class="px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider bg-cyan-50 text-cyan-800 hover:bg-cyan-100 border border-cyan-200 transition-all">
                <i class="fas fa-industry mr-1"></i> Control Órdenes
            </a>
            @if(!auth()->user()->isQualityUser() || auth()->user()->isAdmin())
            <button type="button" @click="mostrarFormulario = !mostrarFormulario"
                    class="px-4 py-2 rounded-xl text-xs font-black uppercase tracking-wider text-white bg-gradient-to-r from-[#005889] to-[#06B6D4] shadow-3d-button hover:shadow-3d-cyan transition-all">
                <i class="fas mr-1.5" :class="mostrarFormulario ? 'fa-chevron-up' : 'fa-plus'"></i>
                <span x-text="mostrarFormulario ? 'Ocultar Formulario' : 'Nueva Planeación'"></span>
            </button>
            @endif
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
            <p class="font-bold text-xs mb-1">Por favor revise los campos requeridos:</p>
            <ul class="list-disc list-inside text-xs space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- KPIs de Planeación -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
        <div class="card-3d p-4 bg-white border border-indigo-100">
            <p class="text-[10px] font-black uppercase tracking-wider text-indigo-600">Órdenes Planeadas</p>
            <p class="font-display text-2xl font-black text-slate-900 mt-1">{{ $stats['total'] }}</p>
        </div>
        <div class="card-3d p-4 bg-white border border-red-100">
            <p class="text-[10px] font-black uppercase tracking-wider text-red-600">Prioridad Crítica / Alta</p>
            <p class="font-display text-2xl font-black text-slate-900 mt-1">{{ $stats['critica'] }} / {{ $stats['alta'] }}</p>
        </div>
        <div class="card-3d p-4 bg-white border border-emerald-100">
            <p class="text-[10px] font-black uppercase tracking-wider text-emerald-600">Volumen Planeado (KG)</p>
            <p class="font-display text-2xl font-black text-slate-900 mt-1">{{ number_format($stats['total_kg'], 2) }} <span class="text-xs text-slate-500">KG</span></p>
        </div>
        <div class="card-3d p-4 bg-white border border-cyan-100">
            <p class="text-[10px] font-black uppercase tracking-wider text-cyan-600">Volumen Planeado (L)</p>
            <p class="font-display text-2xl font-black text-slate-900 mt-1">{{ number_format($stats['total_l'], 2) }} <span class="text-xs text-slate-500">L</span></p>
        </div>
        <a href="{{ route('produccion.generacion') }}" class="card-3d p-4 bg-sky-50/70 border border-sky-200 hover:border-sky-400">
            <p class="text-[10px] font-black uppercase tracking-wider text-sky-700">Listas en Generación</p>
            <p class="font-display text-2xl font-black text-sky-900 mt-1">{{ $stats['en_generacion'] }}</p>
        </a>
    </div>

    <!-- Formulario de Nueva Planeación / Edición -->
    @if(!auth()->user()->isQualityUser() || auth()->user()->isAdmin())
    <div x-show="mostrarFormulario" x-transition x-ref="formPlaneacion" class="space-y-4">
        <form :action="editandoId ? '{{ url('/produccion/planeacion') }}/' + editandoId : '{{ route('produccion.planeacion.store') }}'"
              method="POST" class="space-y-5">
            @csrf
            <template x-if="editandoId">
                <input type="hidden" name="_method" value="PUT">
            </template>
            <input type="hidden" name="_edit_id" :value="editandoId || ''">

            <!-- Bloque 1: Datos de Planeación -->
            <div class="card-3d p-6 border bg-white space-y-5"
                 :class="editandoId ? 'border-amber-300 ring-2 ring-amber-400/20' : 'border-slate-200/80'">
                <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-100">
                    <div class="flex items-center space-x-3">
                        <div class="w-10 h-10 rounded-xl flex items-center justify-center text-white shadow-3d-cyan"
                             :class="editandoId ? 'bg-gradient-to-br from-amber-500 to-orange-600' : 'bg-gradient-to-br from-indigo-500 to-cyan-600'">
                            <i class="fas text-lg" :class="editandoId ? 'fa-pen-to-square' : 'fa-calendar-plus'"></i>
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h2 class="font-display text-lg font-black text-slate-900 tracking-tight"
                                    x-text="editandoId ? ('Editar Planeación #' + editandoId) : 'Registrar Nueva Planeación'"></h2>
                                <span x-show="editandoId" x-cloak
                                      class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-amber-100 text-amber-800 border border-amber-300">
                                    Modo Edición
                                </span>
                            </div>
                            <p class="text-xs text-slate-500">Ingrese las presentaciones primero para autocompletar producto, forma farmacéutica, vigencia y tamaño de lote (L / KG)</p>
                        </div>
                    </div>

                    <button x-show="editandoId" x-cloak type="button" @click="cancelarEdicion()"
                            class="px-3.5 py-1.5 rounded-xl text-xs font-black uppercase tracking-wider bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 transition-all">
                        <i class="fas fa-times mr-1"></i> Cancelar Edición
                    </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <!-- 1. Fecha de Planeación -->
                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5">
                            Fecha de Planeación <span class="text-red-500">*</span>
                        </label>
                        <input type="date" name="fecha_planeacion" required x-model="fechaPlaneacion"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-cyan-500 focus:ring-4 focus:ring-cyan-500/10 text-xs font-bold text-slate-800">
                    </div>

                    <!-- 1B. Fecha Estimada de Producción -->
                    <div>
                        <label class="block text-xs font-black text-teal-800 uppercase tracking-wider mb-1.5 flex items-center gap-1">
                            <i class="fas fa-calendar-check text-teal-600 text-[11px]"></i>
                            <span>Fecha Est. Producción</span>
                        </label>
                        <input type="date" name="fecha_estimada_produccion" x-model="fechaEstimadaProduccion"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-teal-300 bg-teal-50/30 focus:border-teal-500 focus:ring-4 focus:ring-teal-500/10 text-xs font-bold text-slate-800">
                        <p class="text-[10px] text-teal-700 font-semibold mt-1">Se refleja como hito en el Calendario</p>
                    </div>

                    <!-- 2. Prioridad -->
                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5">
                            Prioridad <span class="text-red-500">*</span>
                        </label>
                        <select name="prioridad" required x-model="prioridad"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-cyan-500 focus:ring-4 focus:ring-cyan-500/10 text-xs font-black text-slate-800 uppercase">
                            <option value="CRITICA">CRÍTICA (Urgente)</option>
                            <option value="ALTA">ALTA</option>
                            <option value="MEDIA">MEDIA</option>
                            <option value="BAJA">BAJA</option>
                        </select>
                    </div>

                    <!-- 3. Producto a Planificar -->
                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5">
                            Producto a Planificar <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="producto_nombre" required x-model="productoNombre"
                               placeholder="Se autocompleta al ingresar el código de ítem..."
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-cyan-500 focus:ring-4 focus:ring-cyan-500/10 text-xs font-bold text-slate-800 uppercase">
                        <input type="hidden" name="producto_id" x-model="productoId">
                    </div>

                    <!-- 4. Forma Farmacéutica -->
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5">
                            Forma Farmacéutica
                        </label>
                        <input type="text" name="forma_farmaceutica" x-model="formaFarmaceutica"
                               placeholder="Ej: SOLUCIÓN INYECTABLE, POLVO ORAL..."
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-cyan-500 focus:ring-4 focus:ring-cyan-500/10 text-xs font-bold text-slate-800 uppercase">
                    </div>

                    <!-- 5. Tamaño de Lote (Únicamente L y KG - Calculado automáticamente) -->
                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5 flex items-center justify-between">
                            <span>Tamaño de Lote <span class="text-red-500">*</span></span>
                            <span x-show="calculoAutoActivo" class="text-[9px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-black">AUTO</span>
                        </label>
                        <div class="relative flex items-stretch">
                            <input type="number" step="0.001" min="0.001" name="tamano_lote" required
                                   x-model="tamanoLote"
                                   @input="calculoManualOverride = true"
                                   class="w-2/3 px-3 py-2.5 rounded-l-xl border border-slate-300 focus:border-cyan-500 text-xs font-mono font-black text-slate-900">
                            <select name="tamano_lote_unidad" x-model="tamanoLoteUnidad"
                                    class="w-1/3 px-2 py-2.5 rounded-r-xl border border-l-0 border-slate-300 bg-slate-50 text-xs font-black text-slate-800 uppercase">
                                <option value="KG">KG</option>
                                <option value="L">L</option>
                            </select>
                        </div>
                        <p x-show="resumenCalculo" x-text="resumenCalculo" class="text-[10px] text-emerald-700 font-semibold mt-1 leading-tight"></p>
                        <p x-show="alertaCalculo" x-text="alertaCalculo" class="text-[10px] text-amber-700 font-semibold mt-1 leading-tight"></p>
                    </div>

                    <!-- 6. Vigencia (Meses) -->
                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5">
                            Vigencia (Meses) <span class="text-red-500">*</span>
                        </label>
                        <input type="number" name="vigencia_meses" required min="1" max="120" x-model="vigenciaMeses"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-mono font-bold text-slate-800 text-center">
                    </div>

                    <!-- 7. Maquilador -->
                    <div class="sm:col-span-2 lg:col-span-2">
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5">
                            Maquilador <span class="text-red-500">*</span>
                        </label>
                        <select name="maquilador_id" required x-model="maquiladorId"
                                class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-bold text-slate-800">
                            <option value="">-- Seleccione Laboratorio Maquilador --</option>
                            @foreach($maquiladores as $m)
                                <option value="{{ $m->id }}">
                                    {{ $m->nombre }}
                                    @if($m->certificado_bpm_ica_vigente_hasta && \Carbon\Carbon::parse($m->certificado_bpm_ica_vigente_hasta)->isPast())
                                        (⚠ BPM VENCIDO)
                                    @endif
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <!-- 8. Observaciones -->
                    <div class="sm:col-span-2 lg:col-span-2">
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5">
                            Observaciones de Planeación
                        </label>
                        <input type="text" name="observaciones" x-model="observaciones"
                               placeholder="Notas para reunión de planeación, urgencia comercial, etc."
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-medium text-slate-800">
                    </div>
                </div>
            </div>

            <!-- Bloque 2: Presentaciones del Producto (Igual a /maquilas/crear, con cálculo automático de lote) -->
            <div class="card-3d p-6 border border-slate-200/80 bg-white space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-100">
                    <div class="flex items-center space-x-3">
                        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-[#028838] to-emerald-500 flex items-center justify-center text-white">
                            <i class="fas fa-boxes text-lg"></i>
                        </div>
                        <div>
                            <h3 class="font-display text-base font-black text-slate-900 tracking-tight">Presentaciones del Producto</h3>
                            <p class="text-xs text-slate-500">Ingrese el código de Ítem para arrastrar la presentación y calcular automáticamente el tamaño de lote en L o KG</p>
                        </div>
                    </div>

                    <button type="button" @click="agregarFila()"
                            class="inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-black uppercase tracking-wider text-cyan-700 bg-cyan-50 hover:bg-cyan-100 border border-cyan-200 transition-all">
                        <i class="fas fa-plus mr-1.5"></i> Agregar Presentación
                    </button>
                </div>

                <div class="overflow-x-auto rounded-2xl border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-left">
                        <thead class="bg-slate-900 text-white text-[10px] font-black uppercase tracking-wider">
                            <tr>
                                <th class="px-4 py-3 text-cyan-300"># Ítem (Código)</th>
                                <th class="px-4 py-3">Presentación / Referencia Completa</th>
                                <th class="px-4 py-3">Cantidad Programada</th>
                                <th class="px-4 py-3">Unidad Medida</th>
                                <th class="px-4 py-3">Aporte al Lote</th>
                                <th class="px-4 py-3 text-center">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            <template x-for="(fila, index) in filas" :key="index">
                                <tr class="hover:bg-slate-50/80">
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="relative">
                                            <input type="text" :name="'items[' + index + '][codigo_item]'"
                                                   x-model="fila.codigo_item"
                                                   @input.debounce.250ms="buscarItem(fila, index)"
                                                   @change="buscarItem(fila, index)"
                                                   @blur="buscarItem(fila, index)"
                                                   @keydown.enter.prevent="buscarItem(fila, index)"
                                                   placeholder="Ej: A11000"
                                                   required
                                                   class="w-36 px-3 py-1.5 rounded-lg border border-slate-300 focus:border-cyan-500 font-mono text-xs font-black text-cyan-900 uppercase">
                                            <span x-show="fila.cargando" class="absolute right-2 top-2 text-cyan-600">
                                                <i class="fas fa-spinner fa-spin text-xs"></i>
                                            </span>
                                        </div>
                                        <span x-show="fila.noEncontrado" class="text-[10px] text-amber-600 font-bold block mt-0.5" style="display:none;">
                                            <i class="fas fa-exclamation-circle text-[9px]"></i> Ítem no registrado
                                        </span>
                                    </td>

                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <input type="text" :name="'items[' + index + '][presentacion]'"
                                               x-model="fila.presentacion"
                                               @input="recalcularTamanoLote()"
                                               required
                                               readonly
                                               placeholder="Se autocompleta con el ítem..."
                                               class="w-full min-w-[240px] px-3 py-1.5 rounded-lg border border-slate-300 bg-slate-100 text-slate-800 font-bold text-xs uppercase cursor-not-allowed">
                                    </td>

                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <input type="number" step="0.001" min="0.001" :name="'items[' + index + '][cantidad_programada]'"
                                               x-model="fila.cantidad_programada"
                                               @input="calculoManualOverride = false; recalcularTamanoLote()"
                                               required
                                               class="w-32 px-3 py-1.5 rounded-lg border border-slate-300 focus:border-cyan-500 text-xs font-mono font-black text-slate-900 text-right">
                                    </td>

                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <select :name="'items[' + index + '][unidad_medida]'"
                                                x-model="fila.unidad_medida"
                                                class="px-3 py-1.5 rounded-lg border border-slate-300 focus:border-cyan-500 text-xs font-bold text-slate-800">
                                            <option value="UND">UND</option>
                                            <option value="KG">KG</option>
                                            <option value="L">L</option>
                                            <option value="FRASCOS">FRASCOS</option>
                                            <option value="CAJAS">CAJAS</option>
                                            <option value="BOLSAS">BOLSAS</option>
                                            <option value="JERINGAS">JERINGAS</option>
                                        </select>
                                    </td>

                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <span class="font-mono text-xs font-bold"
                                              :class="fila.aporteTexto ? 'text-emerald-700' : 'text-slate-400'"
                                              x-text="fila.aporteTexto || '—'"></span>
                                    </td>

                                    <td class="px-4 py-3 whitespace-nowrap text-center">
                                        <button type="button" @click="eliminarFila(index)" :disabled="filas.length <= 1"
                                                class="p-1.5 text-slate-400 hover:text-red-600 disabled:opacity-30">
                                            <i class="fas fa-trash-alt text-xs"></i>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-slate-100">
                    <span class="text-xs text-slate-500 font-medium">
                        <i class="fas fa-info-circle text-indigo-500 mr-1.5"></i>
                        <span x-show="!editandoId">La orden se guardará en estado <strong class="text-indigo-700">PLANEADA</strong> y no aparecerá en Control Órdenes de Producción hasta que sea generada.</span>
                        <span x-show="editandoId" x-cloak>Está modificando la planeación <strong class="text-amber-700" x-text="'#' + editandoId"></strong>. Los cambios quedarán registrados en el Audit Trail.</span>
                    </span>
                    <div class="flex items-center gap-2">
                        <button x-show="editandoId" x-cloak type="button" @click="cancelarEdicion()"
                                class="px-4 py-2.5 rounded-xl text-xs font-black uppercase tracking-wider bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-300 transition-all">
                            Cancelar
                        </button>
                        <button type="submit"
                                :class="editandoId ? 'from-amber-500 to-orange-600' : 'from-indigo-600 to-cyan-600'"
                                class="px-6 py-2.5 rounded-xl text-xs font-black uppercase tracking-wider text-white bg-gradient-to-r shadow-3d-button hover:shadow-3d-cyan transition-all">
                            <i class="fas fa-save mr-1.5"></i>
                            <span x-text="editandoId ? 'Guardar Cambios' : 'Guardar Planeación'"></span>
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>
    @endif

    <!-- Filtros del Listado de Planeación -->
    <div class="card-3d p-4 border border-slate-200/80 bg-white">
        <form method="GET" action="{{ route('produccion.planeacion') }}" class="flex flex-wrap items-center gap-3">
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
            <select name="prioridad" class="px-3 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-700">
                <option value="">Todas las Prioridades</option>
                <option value="CRITICA" {{ request('prioridad') == 'CRITICA' ? 'selected' : '' }}>CRÍTICA</option>
                <option value="ALTA" {{ request('prioridad') == 'ALTA' ? 'selected' : '' }}>ALTA</option>
                <option value="MEDIA" {{ request('prioridad') == 'MEDIA' ? 'selected' : '' }}>MEDIA</option>
                <option value="BAJA" {{ request('prioridad') == 'BAJA' ? 'selected' : '' }}>BAJA</option>
            </select>
            <button type="submit" class="px-4 py-2 rounded-xl text-xs font-black uppercase bg-slate-900 text-white hover:bg-slate-800">
                Filtrar
            </button>
            @if(request()->hasAny(['buscar', 'maquilador_id', 'prioridad']))
                <a href="{{ route('produccion.planeacion') }}" class="px-3 py-2 rounded-xl text-xs font-bold text-slate-500 hover:text-slate-800">Limpiar</a>
            @endif
        </form>
    </div>

    <!-- Tabla de Órdenes Planeadas -->
    <div class="card-3d border border-slate-200/80 bg-white overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left">
                <thead class="bg-slate-900 text-white text-[10px] font-black uppercase tracking-wider">
                    <tr>
                        <th class="px-4 py-3.5">Fecha Plan. / Est. Prod.</th>
                        <th class="px-4 py-3.5">Prioridad</th>
                        <th class="px-4 py-3.5">Producto & Forma Farmacéutica</th>
                        <th class="px-4 py-3.5">Maquilador</th>
                        <th class="px-4 py-3.5">Tamaño Lote</th>
                        <th class="px-4 py-3.5">Vigencia</th>
                        <th class="px-4 py-3.5">Presentaciones</th>
                        <th class="px-4 py-3.5">Observaciones</th>
                        <th class="px-4 py-3.5 text-center">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white text-xs">
                    @forelse($ordenesPlaneadas as $ord)
                        <tr class="hover:bg-indigo-50/30 transition-colors">
                            <td class="px-4 py-3.5 whitespace-nowrap font-mono font-bold text-slate-700">
                                <div>{{ $ord->fecha_planeacion ? $ord->fecha_planeacion->format('Y-m-d') : ($ord->fecha_creacion ? $ord->fecha_creacion->format('Y-m-d') : '—') }}</div>
                                @if($ord->fecha_estimada_produccion)
                                    <div class="mt-1 inline-flex items-center px-1.5 py-0.5 rounded bg-teal-50 text-teal-800 border border-teal-200 text-[10px] font-black" title="Fecha Estimada de Producción">
                                        <i class="fas fa-calendar-check mr-1 text-[9px]"></i>
                                        Est: {{ $ord->fecha_estimada_produccion->format('Y-m-d') }}
                                    </div>
                                @endif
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
                            <td class="px-4 py-3.5 text-[11px] text-slate-600 max-w-[200px]">
                                {{ $ord->observaciones ?: '—' }}
                            </td>
                            <td class="px-4 py-3.5 whitespace-nowrap text-center">
                                @if(!auth()->user()->isQualityUser() || auth()->user()->isAdmin())
                                <div class="flex items-center justify-center gap-2">
                                    @php
                                        $editPayload = [
                                            'id' => $ord->id,
                                            'fecha_planeacion' => $ord->fecha_planeacion ? $ord->fecha_planeacion->format('Y-m-d') : ($ord->fecha_creacion ? $ord->fecha_creacion->format('Y-m-d') : date('Y-m-d')),
                                            'fecha_estimada_produccion' => $ord->fecha_estimada_produccion ? $ord->fecha_estimada_produccion->format('Y-m-d') : '',
                                            'prioridad' => strtoupper($ord->prioridad ?? 'MEDIA'),
                                            'producto_nombre' => $ord->producto_nombre ?? '',
                                            'producto_id' => $ord->producto_id ?? '',
                                            'forma_farmaceutica' => $ord->forma_farmaceutica ?? '',
                                            'tamano_lote' => (float) $ord->tamano_lote,
                                            'unidad_medida' => strtoupper($ord->unidad_medida ?? 'KG'),
                                            'vigencia_meses' => (int) ($ord->vigencia_meses ?? 24),
                                            'maquilador_id' => (string) ($ord->maquilador_id ?? ''),
                                            'observaciones' => $ord->observaciones ?? '',
                                            'items' => $ord->items->map(fn ($it) => [
                                                'codigo_item' => $it->codigo_item,
                                                'presentacion' => $it->presentacion,
                                                'cantidad_programada' => (float) $it->cantidad_programada,
                                                'unidad_medida' => $it->unidad_medida ?: 'UND',
                                            ])->values()->all(),
                                        ];
                                    @endphp
                                    <button type="button"
                                            data-order='@json($editPayload)'
                                            @click="editarOrden(JSON.parse($el.dataset.order))"
                                            class="px-3 py-1.5 rounded-xl text-[11px] font-black uppercase tracking-wider text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-300 transition-all"
                                            title="Editar esta planeación">
                                        <i class="fas fa-edit mr-1"></i> Editar
                                    </button>
                                    <form action="{{ route('produccion.planeacion.enviar_generacion', $ord->id) }}" method="POST"
                                          onsubmit="return confirm('¿Enviar esta orden planeada al módulo de Generación?');">
                                        @csrf
                                        <button type="submit"
                                                class="px-3.5 py-1.5 rounded-xl text-[11px] font-black uppercase tracking-wider text-white bg-gradient-to-r from-sky-600 to-cyan-600 hover:from-sky-500 hover:to-cyan-500 shadow-sm transition-all">
                                            <i class="fas fa-arrow-right mr-1"></i> Generar
                                        </button>
                                    </form>
                                    <form action="{{ route('produccion.planeacion.destroy', $ord->id) }}" method="POST"
                                          onsubmit="return confirm('¿Eliminar esta planeación?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="p-1.5 rounded-lg text-slate-400 hover:text-red-600 hover:bg-red-50" title="Eliminar planeación">
                                            <i class="fas fa-trash-alt text-xs"></i>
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
                            <td colspan="9" class="px-6 py-12 text-center text-slate-400 text-xs font-semibold">
                                No hay órdenes en Planeación. Usa el formulario superior para registrar una nueva planeación.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($ordenesPlaneadas->hasPages())
            <div class="p-4 border-t border-slate-100">
                {{ $ordenesPlaneadas->links() }}
            </div>
        @endif
    </div>
</div>

<script>
function planeacionProduccionApp() {
    return {
        mostrarFormulario: {{ $errors->any() ? 'true' : 'true' }},
        editandoId: @json(old('_edit_id') ? (int) old('_edit_id') : null),
        fechaPlaneacion: @json(old('fecha_planeacion', date('Y-m-d'))),
        fechaEstimadaProduccion: @json(old('fecha_estimada_produccion', '')),
        prioridad: @json(old('prioridad', 'MEDIA')),
        productoNombre: @json(old('producto_nombre', '')),
        productoId: @json(old('producto_id', '')),
        formaFarmaceutica: @json(old('forma_farmaceutica', '')),
        vigenciaMeses: @json(old('vigencia_meses', 24)),
        tamanoLote: @json(old('tamano_lote', '')),
        tamanoLoteUnidad: @json(old('tamano_lote_unidad', 'KG')),
        maquiladorId: @json((string) old('maquilador_id', '')),
        observaciones: @json(old('observaciones', '')),
        calculoAutoActivo: false,
        calculoManualOverride: {{ old('_edit_id') ? 'true' : 'false' }},
        resumenCalculo: '',
        alertaCalculo: '',
        filas: (@json(old('items')) && Array.isArray(@json(old('items'))) && @json(old('items')).length > 0)
            ? @json(old('items')).map(it => ({
                codigo_item: it.codigo_item || '',
                presentacion: it.presentacion || '',
                cantidad_programada: it.cantidad_programada || '',
                unidad_medida: it.unidad_medida || 'UND',
                cargando: false,
                noEncontrado: false,
                aporteTexto: ''
            }))
            : [{
                codigo_item: '',
                presentacion: '',
                cantidad_programada: '',
                unidad_medida: 'UND',
                cargando: false,
                noEncontrado: false,
                aporteTexto: ''
            }],

        init() {
            this.recalcularTamanoLote();
        },

        editarOrden(ord) {
            this.editandoId = ord.id;
            this.fechaPlaneacion = ord.fecha_planeacion || '{{ date('Y-m-d') }}';
            this.fechaEstimadaProduccion = ord.fecha_estimada_produccion || '';
            this.prioridad = ord.prioridad || 'MEDIA';
            this.productoNombre = ord.producto_nombre || '';
            this.productoId = ord.producto_id || '';
            this.formaFarmaceutica = ord.forma_farmaceutica || '';
            this.vigenciaMeses = ord.vigencia_meses || 24;
            this.tamanoLote = ord.tamano_lote || '';
            this.tamanoLoteUnidad = ord.unidad_medida || 'KG';
            this.maquiladorId = String(ord.maquilador_id || '');
            this.observaciones = ord.observaciones || '';
            this.calculoManualOverride = true;

            if (Array.isArray(ord.items) && ord.items.length > 0) {
                this.filas = ord.items.map(it => ({
                    codigo_item: it.codigo_item || '',
                    presentacion: it.presentacion || '',
                    cantidad_programada: it.cantidad_programada || '',
                    unidad_medida: it.unidad_medida || 'UND',
                    cargando: false,
                    noEncontrado: false,
                    aporteTexto: ''
                }));
            } else {
                this.filas = [{
                    codigo_item: '',
                    presentacion: '',
                    cantidad_programada: '',
                    unidad_medida: 'UND',
                    cargando: false,
                    noEncontrado: false,
                    aporteTexto: ''
                }];
            }

            this.mostrarFormulario = true;
            this.recalcularTamanoLote();

            this.$nextTick(() => {
                if (this.$refs.formPlaneacion) {
                    this.$refs.formPlaneacion.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        },

        cancelarEdicion() {
            this.editandoId = null;
            this.fechaPlaneacion = '{{ date('Y-m-d') }}';
            this.fechaEstimadaProduccion = '';
            this.prioridad = 'MEDIA';
            this.productoNombre = '';
            this.productoId = '';
            this.formaFarmaceutica = '';
            this.vigenciaMeses = 24;
            this.tamanoLote = '';
            this.tamanoLoteUnidad = 'KG';
            this.maquiladorId = '';
            this.observaciones = '';
            this.calculoManualOverride = false;
            this.filas = [{
                codigo_item: '',
                presentacion: '',
                cantidad_programada: '',
                unidad_medida: 'UND',
                cargando: false,
                noEncontrado: false,
                aporteTexto: ''
            }];
            this.recalcularTamanoLote();
        },

        agregarFila() {
            this.filas.push({
                codigo_item: '',
                presentacion: '',
                cantidad_programada: '',
                unidad_medida: 'UND',
                cargando: false,
                noEncontrado: false,
                aporteTexto: ''
            });
        },

        eliminarFila(index) {
            if (this.filas.length > 1) {
                this.filas.splice(index, 1);
                this.calculoManualOverride = false;
                this.recalcularTamanoLote();
            }
        },

        /**
         * Extrae peso o volumen por unidad desde el texto de la presentación.
         * Soporta formatos como: "Frasco x 50 mL", "Caja 4 x 12 mL", "Sobre x 250 GR", "Bolsa x 12.5 KG", "Garrafa x 4000 ML".
         * Devuelve { valueInBase, baseUnit: 'L' | 'KG' } o null si no contiene unidad de masa/volumen.
         */
        parsePresentacion(texto) {
            if (!texto) return null;
            const clean = texto.toUpperCase().replace(/,/g, '.');

            // 1. Multipack: ej. "CAJA 4 X 12 ML" o "10 X 25 G"
            const multiRegex = /(\d+(?:\.\d+)?)\s*[X×]\s*(\d+(?:\.\d+)?)\s*(ML|LT|LITROS?|L|KG|KILOS?|GR|G|MG)\b/;
            const mMulti = clean.match(multiRegex);
            if (mMulti) {
                const factor = parseFloat(mMulti[1]);
                const qty = parseFloat(mMulti[2]);
                const unit = mMulti[3];
                return this.convertToBase(factor * qty, unit);
            }

            // 2. Simple: ej. "FRASCO X 50 ML", "SOBRE X 250 GR", "BOLSA X 12.5 KG"
            const simpleRegex = /(\d+(?:\.\d+)?)\s*(ML|LT|LITROS?|L|KG|KILOS?|GR|G|MG)\b/;
            const mSimple = clean.match(simpleRegex);
            if (mSimple) {
                const qty = parseFloat(mSimple[1]);
                const unit = mSimple[2];
                return this.convertToBase(qty, unit);
            }

            return null;
        },

        convertToBase(val, unit) {
            if (isNaN(val) || val <= 0) return null;
            if (unit === 'ML') return { value: val / 1000, unit: 'L' };
            if (unit === 'L' || unit === 'LT' || unit.startsWith('LITRO')) return { value: val, unit: 'L' };
            if (unit === 'MG') return { value: val / 1000000, unit: 'KG' };
            if (unit === 'G' || unit === 'GR') return { value: val / 1000, unit: 'KG' };
            if (unit === 'KG' || unit.startsWith('KILO')) return { value: val, unit: 'KG' };
            return null;
        },

        recalcularTamanoLote() {
            let totalL = 0;
            let totalKG = 0;
            let filasSinUnidad = 0;
            let filasCalculadas = 0;

            for (const fila of this.filas) {
                const cant = parseFloat(fila.cantidad_programada);
                const parsed = this.parsePresentacion(fila.presentacion);

                if (parsed && !isNaN(cant) && cant > 0) {
                    const aporte = parsed.value * cant;
                    fila.aporteTexto = `${aporte.toFixed(3).replace(/\.?0+$/, '')} ${parsed.unit}`;
                    if (parsed.unit === 'L') totalL += aporte;
                    if (parsed.unit === 'KG') totalKG += aporte;
                    filasCalculadas++;
                } else {
                    fila.aporteTexto = (fila.presentacion && !parsed) ? 'Manual' : '';
                    if (fila.presentacion && !parsed) filasSinUnidad++;
                }
            }

            this.alertaCalculo = '';
            this.resumenCalculo = '';

            if (filasCalculadas > 0) {
                if (totalL > 0 && totalKG > 0) {
                    this.alertaCalculo = `Se detectaron presentaciones mixtas (${totalL.toFixed(3)} L y ${totalKG.toFixed(3)} KG). Verifique el total y la unidad.`;
                    this.calculoAutoActivo = false;
                } else {
                    const unit = totalL > 0 ? 'L' : 'KG';
                    const total = totalL > 0 ? totalL : totalKG;
                    this.calculoAutoActivo = true;
                    this.resumenCalculo = `Suma automática: ${total.toFixed(3).replace(/\.?0+$/, '')} ${unit}`;
                    if (!this.calculoManualOverride) {
                        this.tamanoLote = Number(total.toFixed(3));
                        this.tamanoLoteUnidad = unit;
                    }
                    if (filasSinUnidad > 0) {
                        this.alertaCalculo = `${filasSinUnidad} presentación(es) sin peso/volumen en su descripción; ajuste el total si es necesario.`;
                    }
                }
            } else {
                this.calculoAutoActivo = false;
                if (filasSinUnidad > 0) {
                    this.alertaCalculo = 'Presentación sin peso/volumen explícito (ej. Sobres o Millones). Ingrese el tamaño de lote manualmente en L o KG.';
                }
            }
        },

        buscarItem(fila, index) {
            const codigo = fila.codigo_item ? fila.codigo_item.trim() : '';
            if (!codigo) {
                fila.noEncontrado = false;
                fila.cargando = false;
                return;
            }

            fila.cargando = true;
            fila.noEncontrado = false;

            fetch(`/maquilas/item-lookup/${encodeURIComponent(codigo)}`, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
                .then(r => {
                    if (!r.ok) {
                        return fetch(`/api/maquilas/item-lookup/${encodeURIComponent(codigo)}`, {
                            headers: { 'Accept': 'application/json' }
                        }).then(r2 => r2.json());
                    }
                    return r.json();
                })
                .then(data => {
                    fila.cargando = false;
                    if (data && data.found) {
                        fila.presentacion = data.referencia_completa || data.presentacion || data.descripcion || fila.presentacion;
                        fila.unidad_medida = data.unidad || fila.unidad_medida || 'UND';
                        fila.noEncontrado = false;

                        if (data.producto_nombre && !this.productoNombre) {
                            this.productoNombre = data.producto_nombre;
                            this.productoId = data.producto_id || '';
                        }
                        if (data.forma_farmaceutica && !this.formaFarmaceutica) {
                            this.formaFarmaceutica = data.forma_farmaceutica;
                        }
                        if (data.vigencia_meses) {
                            this.vigenciaMeses = data.vigencia_meses;
                        }

                        this.calculoManualOverride = false;
                        this.recalcularTamanoLote();
                    } else {
                        fila.noEncontrado = true;
                    }
                })
                .catch(err => {
                    fila.cargando = false;
                    console.error('Error buscando ítem:', err);
                });
        }
    };
}
</script>
@endsection
