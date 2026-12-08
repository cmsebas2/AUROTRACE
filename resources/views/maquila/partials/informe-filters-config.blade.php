    <!-- 2. PANEL DE FILTROS MULTIDIMENSIONALES (NO IMPRIMIBLE) -->
    <form method="GET" action="{{ route('maquila.informe_br') }}"
          class="no-print bg-white p-4 rounded-2xl border border-slate-200 shadow-sm space-y-3">
        <input type="hidden" name="vista" value="{{ $vista }}">

        <div class="flex items-center justify-between">
            <span class="text-[11px] font-black uppercase tracking-wider text-slate-700 flex items-center">
                <i class="fas fa-filter text-cyan-600 mr-2"></i> Filtros Multidimensionales del Informe
            </span>
            @if($hasActiveFilters)
                <a href="{{ route('maquila.informe_br', ['vista' => $vista]) }}"
                   class="text-[11px] font-bold text-rose-600 hover:text-rose-800 flex items-center">
                    <i class="fas fa-times-circle mr-1"></i> Limpiar todos los filtros
                </a>
            @endif
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-3">
            <!-- Año -->
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1">Año</label>
                <select name="anio" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 bg-slate-50/50 focus:bg-white focus:border-cyan-500">
                    <option value="">Todos los Años</option>
                    @foreach($aniosDisponibles as $aOpt)
                        <option value="{{ $aOpt }}" {{ (string)$anioFiltro === (string)$aOpt ? 'selected' : '' }}>{{ $aOpt }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Criterio de Año -->
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1">Año Basado En</label>
                <select name="anio_base" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 bg-slate-50/50 focus:bg-white focus:border-cyan-500">
                    @foreach($anioBaseLabels as $baseKey => $baseLabel)
                        <option value="{{ $baseKey }}" {{ $anioBase === $baseKey ? 'selected' : '' }}>{{ $baseLabel }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Mes -->
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1">Mes</label>
                <select name="mes" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 bg-slate-50/50 focus:bg-white focus:border-cyan-500">
                    <option value="">Todos los Meses</option>
                    @foreach($mesesNombres as $mNum => $mNom)
                        <option value="{{ $mNum }}" {{ (string)$mesFiltro === (string)$mNum ? 'selected' : '' }}>{{ $mNum }} - {{ $mNom }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Maquilador -->
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1">Maquilador</label>
                <select name="maquilador_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 bg-slate-50/50 focus:bg-white focus:border-cyan-500">
                    <option value="">Todos los Maquiladores</option>
                    @foreach($maquiladores as $maq)
                        <option value="{{ $maq->id }}" {{ (string)$maquiladorId === (string)$maq->id ? 'selected' : '' }}>
                            {{ $maq->nombre }}
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Forma Farmacéutica -->
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1">Forma Farmacéutica</label>
                <select name="forma_farmaceutica" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 bg-slate-50/50 focus:bg-white focus:border-cyan-500">
                    <option value="">Todas las Formas</option>
                    @foreach($formasDisponibles as $fOpt)
                        <option value="{{ $fOpt }}" {{ mb_strtoupper($formaFiltro, 'UTF-8') === $fOpt ? 'selected' : '' }}>{{ $fOpt }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Producto -->
            <div class="sm:col-span-2 lg:col-span-2">
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1">Producto</label>
                <select name="producto" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 bg-slate-50/50 focus:bg-white focus:border-cyan-500">
                    <option value="">Todos los Productos ({{ $productosDisponibles->count() }})</option>
                    @foreach($productosDisponibles as $pOpt)
                        <option value="{{ $pOpt }}" {{ mb_strtoupper($productoFiltro, 'UTF-8') === $pOpt ? 'selected' : '' }}>{{ $pOpt }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Estado -->
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1">Estado del Ciclo</label>
                <select name="estado" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 bg-slate-50/50 focus:bg-white focus:border-cyan-500">
                    <option value="todos" {{ $estadoFiltro === 'todos' ? 'selected' : '' }}>Todos los Estados</option>
                    <option value="cerrado" {{ $estadoFiltro === 'cerrado' ? 'selected' : '' }}>BR CERRADO</option>
                    <option value="abierto" {{ $estadoFiltro === 'abierto' ? 'selected' : '' }}>BR ABIERTO</option>
                    <option value="revision" {{ $estadoFiltro === 'revision' ? 'selected' : '' }}>En Revisión (DT + QA)</option>
                    <option value="revision_dt" {{ $estadoFiltro === 'revision_dt' ? 'selected' : '' }}>BR REVISION DT</option>
                    <option value="revision_qa" {{ $estadoFiltro === 'revision_qa' ? 'selected' : '' }}>BR REVISION CALIDAD</option>
                    <option value="br_pendiente" {{ $estadoFiltro === 'br_pendiente' ? 'selected' : '' }}>OP TERMINADA - BR PENDIENTE</option>
                    <option value="produccion" {{ $estadoFiltro === 'produccion' ? 'selected' : '' }}>En Producción / Proceso</option>
                    <option value="para_destruccion" {{ $estadoFiltro === 'para_destruccion' ? 'selected' : '' }}>LISTOS PARA DESTRUCCIÓN (ICA)</option>
                    <option value="destruido" {{ $estadoFiltro === 'destruido' ? 'selected' : '' }}>BR DESTRUIDO</option>
                </select>
            </div>

            <!-- Archivo Físico -->
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-400 mb-1">Custodia Física</label>
                <select name="ubicacion" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 bg-slate-50/50 focus:bg-white focus:border-cyan-500">
                    <option value="todos" {{ $ubicacionFiltro === 'todos' ? 'selected' : '' }}>Todas</option>
                    <option value="con_ubicacion" {{ $ubicacionFiltro === 'con_ubicacion' ? 'selected' : '' }}>Con Ubicación 3D</option>
                    <option value="sin_ubicacion" {{ $ubicacionFiltro === 'sin_ubicacion' ? 'selected' : '' }}>Sin Ubicar</option>
                </select>
            </div>

            <!-- Búsqueda + Botón -->
            <div class="flex items-end gap-2">
                <div class="flex-1">
                    <label class="block text-[10px] font-black uppercase text-slate-400 mb-1">Búsqueda</label>
                    <input type="text" name="buscar" value="{{ $buscar }}" placeholder="Lote, OP, ODM..."
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-800 bg-slate-50/50 focus:bg-white focus:border-cyan-500">
                </div>
                <button type="submit"
                        class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-black uppercase tracking-wider hover:bg-[#005889] transition-all whitespace-nowrap shadow-sm">
                    <i class="fas fa-sync-alt mr-1"></i> Generar
                </button>
            </div>
        </div>
    </form>

    <!-- 3. PANEL DE PERSONALIZACIÓN / AJUSTE DE ESTRUCTURA DEL INFORME (NO IMPRIMIBLE) -->
    <div x-show="configOpen" x-cloak x-transition
         class="no-print bg-gradient-to-br from-slate-50 to-cyan-50/40 p-5 rounded-2xl border-2 border-cyan-200 shadow-sm space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-cyan-200/70 pb-3">
            <div>
                <h2 class="text-xs font-black uppercase tracking-wider text-slate-900 flex items-center">
                    <i class="fas fa-sliders-h text-cyan-600 mr-2"></i> Configurador de Estructura del Informe
                </h2>
                <p class="text-[11px] text-slate-600 mt-0.5">Ajusta qué secciones, columnas, título y firmas se muestran en pantalla y al exportar a PDF.</p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="text-[10px] font-black uppercase text-slate-400 mr-1">Plantillas:</span>
                <button type="button" @click="applyPreset('completo')" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:border-cyan-400 text-[11px] font-bold text-slate-700">Completo</button>
                <button type="button" @click="applyPreset('ejecutivo')" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:border-cyan-400 text-[11px] font-bold text-slate-700">Solo Resumen Ejecutivo</button>
                <button type="button" @click="applyPreset('maquilador')" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:border-cyan-400 text-[11px] font-bold text-slate-700">Auditoría Maquilador</button>
                <button type="button" @click="applyPreset('anual')" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:border-cyan-400 text-[11px] font-bold text-slate-700">Informe Anual</button>
                <button type="button" @click="resetPrefs()" class="px-2.5 py-1 rounded-lg bg-rose-50 border border-rose-200 hover:bg-rose-100 text-[11px] font-bold text-rose-700">Restaurar</button>
            </div>
        </div>

        <!-- Textos del Membrete -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div class="md:col-span-2">
                <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Título Personalizado (Opcional)</label>
                <input type="text" x-model="customTitle" @input="savePrefs()" placeholder="{{ $defaultTitulo }}"
                       class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-800">
            </div>
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Código / Referencia Documento</label>
                <input type="text" x-model="docCode" @input="savePrefs()" placeholder="INF-MAQ-BR-001"
                       class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-mono font-bold text-slate-800">
            </div>
            <div>
                <label class="block text-[10px] font-black uppercase text-slate-500 mb-1">Nota / Observación de Alcance</label>
                <input type="text" x-model="customNote" @input="savePrefs()" placeholder="Ej: Auditoría Interna ICA 2026"
                       class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-800">
            </div>
        </div>

        <!-- Secciones y Columnas -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div class="bg-white p-4 rounded-xl border border-slate-200">
                <h3 class="text-[11px] font-black uppercase tracking-wider text-slate-700 mb-2.5">Secciones a Incluir en el Informe</h3>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-xs">
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="sections.kpis" @change="savePrefs()" class="rounded text-cyan-600 focus:ring-cyan-500">
                        <span class="font-semibold text-slate-700">KPIs Ejecutivos</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="sections.graficos" @change="savePrefs()" class="rounded text-cyan-600 focus:ring-cyan-500">
                        <span class="font-semibold text-slate-700">Gráficos Visuales</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="sections.anios" @change="savePrefs()" class="rounded text-cyan-600 focus:ring-cyan-500">
                        <span class="font-semibold text-slate-700">Resumen por Año</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="sections.maquiladores" @change="savePrefs()" class="rounded text-cyan-600 focus:ring-cyan-500">
                        <span class="font-semibold text-slate-700">Por Maquilador</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="sections.formas" @change="savePrefs()" class="rounded text-cyan-600 focus:ring-cyan-500">
                        <span class="font-semibold text-slate-700">Forma Farmacéutica</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="sections.productos" @change="savePrefs()" class="rounded text-cyan-600 focus:ring-cyan-500">
                        <span class="font-semibold text-slate-700">Por Producto</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="sections.destruccion" @change="savePrefs()" class="rounded text-cyan-600 focus:ring-cyan-500">
                        <span class="font-semibold text-slate-700">Retención / ICA</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="sections.detalle" @change="savePrefs()" class="rounded text-cyan-600 focus:ring-cyan-500">
                        <span class="font-semibold text-slate-700">Detalle Lote a Lote</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="sections.firmas" @change="savePrefs()" class="rounded text-cyan-600 focus:ring-cyan-500">
                        <span class="font-semibold text-slate-700">Bloque de Firmas</span>
                    </label>
                </div>
            </div>

            <div class="bg-white p-4 rounded-xl border border-slate-200">
                <h3 class="text-[11px] font-black uppercase tracking-wider text-slate-700 mb-2.5">Columnas del Detalle Lote a Lote</h3>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-xs">
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="cols.anio" @change="savePrefs()" class="rounded text-indigo-600">
                        <span class="font-semibold text-slate-700">Año / Fab.</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="cols.op" @change="savePrefs()" class="rounded text-indigo-600">
                        <span class="font-semibold text-slate-700">OP / ODM</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="cols.forma" @change="savePrefs()" class="rounded text-indigo-600">
                        <span class="font-semibold text-slate-700">Forma Farm.</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="cols.maquilador" @change="savePrefs()" class="rounded text-indigo-600">
                        <span class="font-semibold text-slate-700">Maquilador</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="cols.tamano" @change="savePrefs()" class="rounded text-indigo-600">
                        <span class="font-semibold text-slate-700">Tam. Lote</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="cols.unidades" @change="savePrefs()" class="rounded text-indigo-600">
                        <span class="font-semibold text-slate-700">Unid. Prog./Rec.</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="cols.rendimiento" @change="savePrefs()" class="rounded text-indigo-600">
                        <span class="font-semibold text-slate-700">Rendimiento %</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="cols.lead_time" @change="savePrefs()" class="rounded text-indigo-600">
                        <span class="font-semibold text-slate-700">Lead Time</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="cols.vencimiento" @change="savePrefs()" class="rounded text-indigo-600">
                        <span class="font-semibold text-slate-700">Vencimiento</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="cols.destruccion" @change="savePrefs()" class="rounded text-indigo-600">
                        <span class="font-semibold text-slate-700">Destrucción ICA</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="cols.ubicacion" @change="savePrefs()" class="rounded text-indigo-600">
                        <span class="font-semibold text-slate-700">Ubicación 3D</span>
                    </label>
                    <label class="flex items-center space-x-2 cursor-pointer select-none">
                        <input type="checkbox" x-model="cols.estado" @change="savePrefs()" class="rounded text-indigo-600">
                        <span class="font-semibold text-slate-700">Estado</span>
                    </label>
                </div>
            </div>
        </div>
    </div>
