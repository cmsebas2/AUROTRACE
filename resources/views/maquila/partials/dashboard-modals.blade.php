    <!-- MODAL 1: Enviar OP a Maquilador (Paso 2) -->
    <div x-show="modalEnviar" x-cloak style="display: none;"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
        <div @click.away="modalEnviar = false" 
             class="w-full max-w-md card-3d p-6 bg-white border border-slate-200 rounded-3xl shadow-2xl space-y-4">
            
            <div class="flex items-center space-x-3">
                <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center">
                    <i class="fas fa-paper-plane text-base"></i>
                </div>
                <div>
                    <h3 class="font-display text-base font-black text-slate-900">Enviar OP a Maquilador</h3>
                    <p class="text-xs text-slate-500">OP: <strong x-text="activeOpNumber"></strong></p>
                </div>
            </div>

            <form :action="'/maquilas/' + activeOpId + '/enviar-maquilador'" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5">
                        Fecha de Envío a Maquila <span class="text-red-500">*</span>
                    </label>
                    <input type="date" name="fecha_envio_maquila" required value="{{ date('Y-m-d') }}"
                           class="w-full px-4 py-2.5 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-bold text-slate-800">
                </div>

                <div class="p-3 bg-amber-50 rounded-xl border border-amber-200 text-xs text-amber-800">
                    Al confirmar, el estado cambiará a <strong>OP EN PRODUCCION</strong>.
                </div>

                <div class="flex items-center justify-end space-x-2 pt-2">
                    <button type="button" @click="modalEnviar = false" 
                            class="px-4 py-2 rounded-xl text-xs font-bold text-slate-500 hover:bg-slate-100">
                        Cancelar
                    </button>
                    <button type="submit" 
                            class="px-5 py-2 rounded-xl text-xs font-black uppercase tracking-wider text-white bg-amber-600 hover:bg-amber-700 shadow-md">
                        Confirmar Envío
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Paso 4: Llegada de Batch Record se gestiona en pantalla dedicada: route('maquila.llegada_br_form', $op->id) -->

    <!-- MODAL 3: Revisión DT & Producción (Paso 5) -->
    <div x-show="modalRevisionDt" x-cloak style="display: none;"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
        <div @click.away="modalRevisionDt = false" 
             class="w-full max-w-lg card-3d p-6 bg-white border border-slate-200 rounded-3xl shadow-2xl space-y-4">
            
            <div class="flex items-center space-x-3">
                <div class="w-10 h-10 rounded-xl bg-indigo-100 text-indigo-600 flex items-center justify-center">
                    <i class="fas fa-user-check text-base"></i>
                </div>
                <div>
                    <h3 class="font-display text-base font-black text-slate-900">Revisión Dirección Técnica & Producción</h3>
                    <p class="text-xs text-slate-500">OP: <strong x-text="activeOpNumber"></strong></p>
                </div>
            </div>

            <form :action="'/maquilas/' + activeOpId + '/revision-dt'" method="POST" class="space-y-4">
                @csrf
                
                <div>
                    <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5">
                        Decisión del Director Técnico / Producción <span class="text-red-500">*</span>
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="p-3 rounded-xl border border-slate-300 flex items-center space-x-2 cursor-pointer hover:border-emerald-500">
                            <input type="radio" name="estado_br_dt" value="CERRADO" checked class="text-emerald-600">
                            <span class="text-xs font-black text-emerald-800">CERRAR BATCH RECORD</span>
                        </label>
                        <label class="p-3 rounded-xl border border-slate-300 flex items-center space-x-2 cursor-pointer hover:border-red-500">
                            <input type="radio" name="estado_br_dt" value="ABIERTO" class="text-red-600">
                            <span class="text-xs font-black text-red-800">DEJAR ABIERTO (OBS.)</span>
                        </label>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5">
                        Fecha de Cierre por Producción <span class="text-red-500">*</span>
                    </label>
                    <input type="date" name="fecha_revision_dt" x-model="fechaCierreProduccion" required
                           class="w-full px-4 py-2.5 rounded-xl border border-slate-300 focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10 text-xs font-bold text-slate-800">
                </div>

                <div>
                    <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5">
                        Comentarios u Observaciones Técnicas <span class="text-red-500">*</span>
                    </label>
                    <textarea name="comentario_dt" rows="3" required placeholder="Dictamen técnico sobre rendimiento, balance de materia, controles en proceso..."
                              class="w-full px-4 py-2.5 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-medium text-slate-800"></textarea>
                </div>

                <div class="p-3 bg-indigo-50 rounded-xl border border-indigo-200 text-xs text-indigo-800">
                    Al confirmar, el expediente avanzará a <strong>BR REVISION CALIDAD</strong> para la verificación final.
                </div>

                <div class="flex items-center justify-end space-x-2 pt-2">
                    <button type="button" @click="modalRevisionDt = false" 
                            class="px-4 py-2 rounded-xl text-xs font-bold text-slate-500 hover:bg-slate-100">
                        Cancelar
                    </button>
                    <button type="submit" 
                            class="px-5 py-2 rounded-xl text-xs font-black uppercase tracking-wider text-white bg-indigo-600 hover:bg-indigo-700 shadow-md">
                        Guardar Dictamen DT
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 4: Revisión Aseguramiento de Calidad (QA) & Liberación (Paso 6) -->
    <div x-show="modalRevisionQa" x-cloak style="display: none;"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
        <div @click.away="modalRevisionQa = false" 
             class="w-full max-w-lg card-3d p-6 bg-white border border-slate-200 rounded-3xl shadow-2xl space-y-4">
            
            <div class="flex items-center space-x-3">
                <div class="w-10 h-10 rounded-xl bg-cyan-100 text-cyan-600 flex items-center justify-center">
                    <i class="fas fa-shield-alt text-base"></i>
                </div>
                <div>
                    <h3 class="font-display text-base font-black text-slate-900">Revisión Aseguramiento de Calidad (QA)</h3>
                    <p class="text-xs text-slate-500">OP: <strong x-text="activeOpNumber"></strong></p>
                </div>
            </div>

            <form :action="'/maquilas/' + activeOpId + '/revision-calidad'" method="POST" class="space-y-4">
                @csrf
                
                <!-- Verificación de Certificados de Análisis -->
                <div class="space-y-2.5 p-3.5 rounded-2xl bg-slate-50 border border-slate-200">
                    <span class="text-[11px] font-black uppercase tracking-wider text-slate-700 block">Certificados y Pruebas Analíticas</span>
                    
                    <!-- Físico-Químico -->
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-700">Certificado Físico-Químico:</span>
                        <div class="flex items-center space-x-3 text-xs">
                            <label><input type="radio" name="certificado_fisicoquimico" value="SI" checked> Sí</label>
                            <label><input type="radio" name="certificado_fisicoquimico" value="NO"> No</label>
                            <label><input type="radio" name="certificado_fisicoquimico" value="NO_APLICA"> N/A</label>
                        </div>
                    </div>

                    <!-- Microbiológico -->
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-700">Certificado Microbiológico:</span>
                        <div class="flex items-center space-x-3 text-xs">
                            <label><input type="radio" name="certificado_microbiologico" value="SI" checked> Sí</label>
                            <label><input type="radio" name="certificado_microbiologico" value="NO"> No</label>
                            <label><input type="radio" name="certificado_microbiologico" value="NO_APLICA"> N/A</label>
                        </div>
                    </div>

                    <!-- Endotoxinas -->
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-700">Certificado de Endotoxinas:</span>
                        <div class="flex items-center space-x-3 text-xs">
                            <label><input type="radio" name="certificado_endotoxinas" value="SI"> Sí</label>
                            <label><input type="radio" name="certificado_endotoxinas" value="NO"> No</label>
                            <label><input type="radio" name="certificado_endotoxinas" value="NO_APLICA" checked> N/A</label>
                        </div>
                    </div>
                </div>

                <!-- Liberar BR -->
                <div class="p-3 rounded-xl border border-slate-200 bg-emerald-50/40 flex items-center justify-between">
                    <div>
                        <span class="text-xs font-black text-slate-800 block">Liberar Batch Record / Lote</span>
                        <span class="text-[10px] text-slate-500">Habilita la disposición comercial del lote</span>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="liberar_br" value="1" checked class="sr-only peer">
                        <div class="w-9 h-5 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-emerald-600"></div>
                    </label>
                </div>

                <!-- Decisión Calidad -->
                <div>
                    <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5">
                        Decisión de Aseguramiento de Calidad <span class="text-red-500">*</span>
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="p-3 rounded-xl border border-slate-300 flex items-center space-x-2 cursor-pointer hover:border-emerald-500">
                            <input type="radio" name="estado_br_calidad" value="CERRADO" checked class="text-emerald-600">
                            <span class="text-xs font-black text-emerald-800">CERRAR BATCH RECORD</span>
                        </label>
                        <label class="p-3 rounded-xl border border-slate-300 flex items-center space-x-2 cursor-pointer hover:border-red-500">
                            <input type="radio" name="estado_br_calidad" value="ABIERTO" class="text-red-600">
                            <span class="text-xs font-black text-red-800">DEJAR ABIERTO (OBS.)</span>
                        </label>
                    </div>
                </div>

                <!-- Fecha de Cierre por Calidad -->
                <div>
                    <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5">
                        Fecha de Cierre por Calidad <span class="text-red-500">*</span>
                    </label>
                    <input type="date" name="fecha_liberacion_br" x-model="fechaCierreCalidad" required
                           class="w-full px-4 py-2.5 rounded-xl border border-slate-300 focus:border-cyan-500 focus:ring-4 focus:ring-cyan-500/10 text-xs font-bold text-slate-800">
                </div>

                <div>
                    <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1.5">
                        Observaciones de Calidad
                    </label>
                    <textarea name="observaciones_calidad" rows="2" placeholder="Dictamen analítico de liberación, números de COAs..."
                              class="w-full px-4 py-2 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-medium text-slate-800"></textarea>
                </div>

                <div class="p-3 bg-slate-100 rounded-xl text-[11px] text-slate-600 font-medium">
                    <strong>Regla de Resolución:</strong> Si Dirección Técnica y Calidad marcan <em>CERRADO</em>, el BR se declara <strong>BR CERRADO</strong>. Si cualquiera marca <em>ABIERTO</em>, el estado final será <strong>BR ABIERTO</strong>.
                </div>

                <div class="flex items-center justify-end space-x-2 pt-2">
                    <button type="button" @click="modalRevisionQa = false" 
                            class="px-4 py-2 rounded-xl text-xs font-bold text-slate-500 hover:bg-slate-100">
                        Cancelar
                    </button>
                    <button type="submit" 
                            class="px-5 py-2 rounded-xl text-xs font-black uppercase tracking-wider text-white bg-cyan-600 hover:bg-cyan-700 shadow-md">
                        Dictaminar Calidad & Liberar
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL EDITAR: Editar Expediente / Orden de Maquila -->
    <div x-show="modalEditar" x-cloak style="display: none;"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4 overflow-y-auto">
        <div @click.away="modalEditar = false" 
             class="w-full max-w-xl card-3d p-6 bg-white border border-slate-200 rounded-3xl shadow-2xl space-y-4 my-8">
            
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center space-x-3">
                    <div class="w-10 h-10 rounded-2xl bg-cyan-50 border border-cyan-200 text-cyan-700 flex items-center justify-center font-black">
                        <i class="fas fa-edit text-base"></i>
                    </div>
                    <div>
                        <h3 class="font-display text-base font-black text-slate-900">Editar Expediente / Orden de Maquila</h3>
                        <p class="text-xs text-slate-500">Modificación protegida por Audit Trail</p>
                    </div>
                </div>
                <button @click="modalEditar = false" class="text-slate-400 hover:text-red-500">
                    <i class="fas fa-times text-lg"></i>
                </button>
            </div>

            <form @submit.prevent="guardarEdicion()" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                            # Número de OP <span class="text-red-500">*</span>
                        </label>
                        <input type="text" x-model="formEditar.op" required
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-black uppercase text-slate-900">
                    </div>

                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                            # Número de Lote Físico <span class="text-red-500">*</span>
                        </label>
                        <input type="text" x-model="formEditar.lote" required
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-black uppercase text-slate-900">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                        Nombre del Producto Farmacéutico <span class="text-red-500">*</span>
                    </label>
                    <input type="text" x-model="formEditar.producto_nombre" required
                           class="w-full px-3 py-2 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-bold uppercase text-slate-900">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                            Maquilador Asignado <span class="text-red-500">*</span>
                        </label>
                        <select x-model="formEditar.maquilador_id" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-900">
                            <template x-for="maq in maquiladoresLista" :key="maq.id">
                                <option :value="maq.id" x-text="maq.nombre" :selected="maq.id == formEditar.maquilador_id"></option>
                            </template>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                            Tamaño Lote / Cantidad Programada
                        </label>
                        <input type="number" step="any" x-model="formEditar.tamano_lote"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-bold text-slate-900">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[10px] font-black text-slate-700 uppercase tracking-wider mb-1">
                            Fecha Fabricación (AAAA-MM)
                        </label>
                        <input type="text" x-model="formEditar.fecha_fabricacion" placeholder="YYYY-MM"
                               class="w-full px-2.5 py-1.5 rounded-xl border border-slate-300 text-xs font-medium">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black text-slate-700 uppercase tracking-wider mb-1">
                            Fecha Vencimiento (AAAA-MM)
                        </label>
                        <input type="text" x-model="formEditar.fecha_vencimiento" placeholder="YYYY-MM"
                               class="w-full px-2.5 py-1.5 rounded-xl border border-slate-300 text-xs font-medium">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black text-indigo-800 uppercase tracking-wider mb-1">
                            Fecha Cierre Producción
                        </label>
                        <input type="date" x-model="formEditar.fecha_revision_dt"
                               class="w-full px-2.5 py-1.5 rounded-xl border border-indigo-200 bg-indigo-50/30 text-xs font-bold">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black text-emerald-800 uppercase tracking-wider mb-1">
                            Fecha Cierre Calidad
                        </label>
                        <input type="date" x-model="formEditar.fecha_liberacion_br"
                               class="w-full px-2.5 py-1.5 rounded-xl border border-emerald-200 bg-emerald-50/30 text-xs font-bold">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                        Ubicación del Expediente Físico (R 1)
                    </label>
                    <input type="text" x-model="formEditar.posicion_archivo_fisico" name="posicion_archivo_fisico" id="posicion_archivo_fisico"
                           placeholder="Ej: R 1 N 1 A 123 S 1"
                           class="w-full px-3 py-2 rounded-xl border border-slate-300 focus:border-cyan-500 text-xs font-bold uppercase text-cyan-900">
                </div>

                <div class="pt-1">
                    <button type="button" @click="verMaquetaEdicion = !verMaquetaEdicion" class="text-xs font-bold text-cyan-600 hover:underline flex items-center space-x-1">
                        <i class="fas fa-archive text-xs"></i>
                        <span x-text="verMaquetaEdicion ? 'Ocultar Seleccionador' : 'Mostrar Seleccionador de Ubicación'"></span>
                    </button>
                </div>

                <!-- Modulo de Ubicación embebido en Modal -->
                <div x-show="verMaquetaEdicion" x-transition class="pt-2 border-t border-slate-100">
                    @include('maquila.partials.archivo-3d', [
                        'targetPosition' => '',
                        'order' => (object)['lote' => '', 'id' => null]
                    ])
                </div>

                <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-100">
                    <button type="button" @click="modalEditar = false"
                            class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-600 hover:bg-slate-50">
                        Cancelar
                    </button>
                    <button type="submit"
                            class="px-4 py-2 rounded-xl bg-[#005889] text-white text-xs font-bold hover:bg-[#004066]">
                        Guardar Cambios
                    </button>
                </div>
            </form>
        </div>
    </div>

<!-- MODAL REGISTRO LLEGADA BR -->
<div x-show="modalLlegadaBr" x-cloak class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
    <div @click.away="modalLlegadaBr = false" class="bg-white rounded-3xl max-w-4xl w-full p-6 shadow-2xl space-y-4 border border-slate-100 animate-scale-up my-8 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
                <h3 class="font-display font-black text-lg text-slate-900">Recepcionar Expediente Físico (BR)</h3>
                <p class="text-xs text-slate-500">Asigne la posición exacta dentro del Archivo Central (RACK 1)</p>
            </div>
            <button @click="modalLlegadaBr = false" class="text-slate-400 hover:text-slate-600">
                <i class="fas fa-times text-lg"></i>
            </button>
        </div>

        <div class="p-4 rounded-2xl bg-cyan-50 border border-cyan-100 space-y-2">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-cyan-800 uppercase">Orden de Producción / Lote Target:</span>
                <span class="font-mono text-xs font-black text-cyan-950 bg-cyan-200/60 px-2 py-0.5 rounded-md" x-text="'OP #' + (llegadaBrOrder.op_number || '') + ' · LOTE: ' + (llegadaBrOrder.lote || '')"></span>
            </div>
            <p class="text-[11px] text-cyan-700">El expediente físico pasará a estado <strong>ALMACENADO / DISPONIBLE</strong> una vez guardada la posición.</p>
        </div>

        <!-- Maqueta Interactiva embebida -->
        <div class="pt-2">
            @include('maquila.partials.archivo-3d', [
                'targetPosition' => '',
                'order' => (object)['lote' => '', 'id' => null]
            ])
        </div>

        <form @submit.prevent="guardarLlegadaBrAjax()" class="space-y-4 pt-2 border-t border-slate-100">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">Posición Física Confirmada</label>
                    <input type="text" x-model="llegadaBrPosicion" required readonly
                           class="w-full px-3 py-2 rounded-xl bg-slate-100 border border-slate-300 text-xs font-mono font-bold text-cyan-900">
                </div>
                <div>
                    <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">Observaciones de Recepción</label>
                    <input type="text" x-model="llegadaBrObs" placeholder="Ej: Recibido folio completo sin novedades"
                           class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs">
                </div>
            </div>

            <div class="flex items-center justify-end space-x-2 pt-2">
                <button type="button" @click="modalLlegadaBr = false"
                        class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-600 hover:bg-slate-50">
                    Cancelar
                </button>
                <button type="submit" :disabled="guardandoLlegada"
                        class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-cyan-600 to-blue-600 text-white text-xs font-bold shadow-lg hover:from-cyan-500 hover:to-blue-500 transition-all flex items-center space-x-2">
                    <i class="fas" :class="guardandoLlegada ? 'fa-spinner fa-spin' : 'fa-check-circle'"></i>
                    <span x-text="guardandoLlegada ? 'Guardando...' : 'Confirmar Recepción e Iniciar Custodia'"></span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Destrucción de Batch Records (Individual o Masiva) -->
<div x-show="modalDestruirBr" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
    <div @click.away="modalDestruirBr = false" class="bg-white rounded-3xl shadow-2xl border border-slate-200 max-w-2xl w-full overflow-hidden max-h-[90vh] flex flex-col">
        <div class="bg-gradient-to-r from-rose-700 to-red-800 px-6 py-4 flex items-center justify-between text-white">
            <div class="flex items-center space-x-3">
                <div class="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center">
                    <i class="fas fa-fire-alt text-lg"></i>
                </div>
                <div>
                    <h3 class="font-display text-base font-black tracking-tight">Mandar a Destruir Batch Records</h3>
                    <p class="text-[11px] text-rose-100">Se generará Acta de Destrucción, se liberará la ubicación física y se conservará el lote en Auditoría</p>
                </div>
            </div>
            <button type="button" @click="modalDestruirBr = false" class="text-white/80 hover:text-white">
                <i class="fas fa-times text-lg"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('maquila.destruir_br') }}" class="p-6 space-y-4 overflow-y-auto">
            @csrf
            <template x-for="item in destruirTargets" :key="item.id">
                <input type="hidden" name="order_ids[]" :value="item.id">
            </template>

            <!-- Resumen de Batch Records a destruir -->
            <div class="bg-rose-50/70 border border-rose-200 rounded-2xl p-4">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-black uppercase tracking-wider text-rose-900">
                        Batch Records Seleccionados (<span x-text="destruirTargets.length"></span>)
                    </span>
                    <span class="text-[10px] font-bold text-rose-700">Se retirarán de su ubicación física</span>
                </div>
                <div class="max-h-40 overflow-y-auto divide-y divide-rose-200/70 bg-white rounded-xl border border-rose-200 text-xs">
                    <template x-for="item in destruirTargets" :key="item.id">
                        <div class="px-3 py-2 flex items-center justify-between gap-3">
                            <div>
                                <span class="font-mono font-black text-slate-900" x-text="item.lote"></span>
                                <span class="text-slate-400 mx-1">·</span>
                                <span class="font-bold text-slate-700" x-text="item.op"></span>
                                <span class="block text-[11px] text-slate-500" x-text="item.producto"></span>
                            </div>
                            <span class="font-mono text-[11px] font-bold text-rose-700 bg-rose-50 px-2 py-0.5 rounded border border-rose-200 whitespace-nowrap" x-text="item.ubicacion"></span>
                        </div>
                    </template>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                        Fecha de Destrucción <span class="text-red-500">*</span>
                    </label>
                    <input type="date" name="fecha_destruccion" required value="{{ date('Y-m-d') }}"
                           class="w-full px-3.5 py-2 rounded-xl border border-slate-300 focus:border-rose-500 focus:ring-2 focus:ring-rose-500/20 text-xs font-bold text-slate-800">
                </div>
                <div>
                    <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                        N° Acta de Destrucción <span class="text-slate-400 font-normal">(Opcional, auto si vacío)</span>
                    </label>
                    <input type="text" name="acta_numero" placeholder="Ej: ACTA-DEST-{{ date('Y') }}-0001"
                           class="w-full px-3.5 py-2 rounded-xl border border-slate-300 focus:border-rose-500 focus:ring-2 focus:ring-rose-500/20 text-xs font-mono font-bold uppercase text-slate-800">
                </div>
            </div>

            <div>
                <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                    Método de Destrucción
                </label>
                <input type="text" name="metodo_destruccion" value="INCINERACIÓN / TRITURACIÓN CERTIFICADA"
                       class="w-full px-3.5 py-2 rounded-xl border border-slate-300 focus:border-rose-500 focus:ring-2 focus:ring-rose-500/20 text-xs font-bold text-slate-800 uppercase">
            </div>

            <div>
                <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                    Motivo / Justificación <span class="text-red-500">*</span>
                </label>
                <textarea name="motivo" rows="2" required
                          class="w-full px-3.5 py-2 rounded-xl border border-slate-300 focus:border-rose-500 focus:ring-2 focus:ring-rose-500/20 text-xs font-medium text-slate-800">Cumplimiento de periodo de retención documental (+1 año post-vencimiento según normativa ICA).</textarea>
            </div>

            <div>
                <label class="block text-xs font-black text-slate-700 uppercase tracking-wider mb-1">
                    Observaciones Adicionales
                </label>
                <input type="text" name="observaciones" placeholder="Empresa gestora, número de remisión o notas adicionales..."
                       class="w-full px-3.5 py-2 rounded-xl border border-slate-300 focus:border-rose-500 focus:ring-2 focus:ring-rose-500/20 text-xs text-slate-800">
            </div>

            <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-amber-900 flex items-start space-x-2">
                <i class="fas fa-shield-alt text-amber-600 mt-0.5"></i>
                <span>
                    <strong>Garantía 21 CFR Part 11:</strong> Esta acción retira los expedientes del archivo físico (liberando los slots en el mapa 3D), cambia su estado a <strong>BR DESTRUIDO</strong>, genera el <strong>Acta de Destrucción</strong> imprimible y conserva el lote en la base de datos y en <strong>Audit Logs</strong>.
                </span>
            </div>

            <div class="flex items-center justify-end space-x-3 pt-2 border-t border-slate-100">
                <button type="button" @click="modalDestruirBr = false"
                        class="px-4 py-2 rounded-xl border border-slate-300 text-xs font-bold text-slate-600 hover:bg-slate-50">
                    Cancelar
                </button>
                <button type="submit"
                        class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-rose-600 to-red-700 text-white text-xs font-black uppercase tracking-wider shadow-lg hover:from-rose-500 hover:to-red-600 transition-all flex items-center space-x-2">
                    <i class="fas fa-file-signature"></i>
                    <span>Confirmar Destrucción y Generar Acta</span>
                </button>
            </div>
        </form>
    </div>
</div>
