    <!-- VISTA 2: TARJETAS VISUALES (MODO ALTERNATIVO) -->
    <div x-show="viewMode === 'tarjetas'" x-cloak class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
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
            $ubicacionCorta = $op->posicion_archivo_fisico
                ? trim(preg_replace('/\s+/', ' ', preg_replace(['/RACK\s*/i', '/NIVEL\s*0?/i', '/ARCHIVADOR\s*#?/i', '/SLOT\s*/i', '/\s*·\s*/'], ['R ', 'N ', 'A ', 'S ', ' '], $op->posicion_archivo_fisico)))
                : null;
            $aptoDest = $op->estado !== 'BR DESTRUIDO' && !empty($op->fecha_destruccion_br) && $op->fecha_destruccion_br <= $cutoffDestruccion;
            $searchBlob = mb_strtolower(
                ($op->lote ?? '') . ' ' . ($op->op ?? '') . ' ' . ($op->numero_odm ?? '') . ' ' .
                ($op->producto_nombre ?? '') . ' ' . ($op->forma_farmaceutica ?? '') . ' ' .
                ($op->maquilador->nombre ?? '') . ' ' . ($op->posicion_archivo_fisico ?? '') . ' ' .
                ($op->items ? $op->items->pluck('presentacion')->join(' ') . ' ' . $op->items->pluck('codigo_item')->join(' ') : ''),
                'UTF-8'
            );
        @endphp
        <div data-search="{{ $searchBlob }}"
             x-show="!search.trim() || ($el.dataset.search || '').includes(search.trim().toLowerCase())"
             class="card-3d bg-white rounded-2xl border {{ $aptoDest ? 'border-amber-300 bg-amber-50/20' : 'border-slate-200/90' }} p-4 flex flex-col justify-between gap-3 hover:shadow-md transition-all">

            <!-- Cabecera Tarjeta -->
            <div class="flex items-start justify-between gap-2">
                <div class="flex items-center gap-2">
                    @if($op->estado !== 'BR DESTRUIDO')
                        <input type="checkbox"
                               class="br-destroy-checkbox-card rounded border-slate-300 text-rose-600 focus:ring-rose-500 cursor-pointer"
                               :checked="isOrderSelected({{ $op->id }})"
                               @change="toggleOrderSelection({ id: {{ $op->id }}, lote: '{{ addslashes($op->lote ?? '') }}', op: '{{ addslashes($op->op ?? '') }}', producto: '{{ addslashes($op->producto_nombre ?? '') }}', ubicacion: '{{ addslashes($op->posicion_archivo_fisico ?? 'Sin ubicación física') }}' })">
                    @endif
                    <div>
                        <a href="{{ route('maquila.show', $op->id) }}"
                           class="font-mono font-black text-cyan-900 bg-cyan-50 px-2 py-0.5 rounded-md border border-cyan-200 text-xs inline-block">
                            {{ $op->lote }}
                        </a>
                        <span class="ml-1.5 font-mono text-[10px] text-slate-400">OP {{ $op->op ?: '—' }}</span>
                    </div>
                </div>
                <span class="px-2 py-0.5 rounded-lg text-[10px] font-black uppercase border {{ $op->estado_badge_class }}">
                    {{ $op->estado_label }}
                </span>
            </div>

            <!-- Cuerpo Tarjeta -->
            <div class="space-y-2.5">
                <div>
                    <h3 class="font-bold text-slate-900 text-sm leading-snug">{{ $op->producto_nombre }}</h3>
                    <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500 mt-0.5">
                        <span class="font-semibold text-slate-700"><i class="fas fa-industry text-slate-400 mr-1"></i>{{ $op->maquilador->nombre ?? 'Sin Maquilador' }}</span>
                        @if($op->forma_farmaceutica)
                            <span class="text-slate-300">·</span>
                            <span>{{ $op->forma_farmaceutica }}</span>
                        @endif
                    </div>
                </div>

                @if($op->items && $op->items->isNotEmpty())
                    <div class="flex flex-wrap gap-1">
                        @foreach($op->items->take(3) as $item)
                            <span class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 text-[10px] font-semibold text-slate-700">
                                {{ $item->presentacion ?? $item->codigo_item }}
                            </span>
                        @endforeach
                        @if($op->items->count() > 3)
                            <span class="px-1.5 py-0.5 rounded bg-cyan-50 text-cyan-800 text-[10px] font-bold">+{{ $op->items->count() - 3 }}</span>
                        @endif
                    </div>
                @endif

                <!-- Progreso Entregas + Rendimiento -->
                <div class="bg-slate-50 rounded-xl p-2.5 border border-slate-100">
                    <div class="flex items-center justify-between text-[11px] font-mono">
                        <span class="text-slate-500">Entregadas: <strong class="text-slate-900">{{ number_format($entregadoTotal) }}</strong> / {{ number_format($teoricoTotal) }}</span>
                        <span class="font-black {{ !is_null($rendValor) && $rendValor >= 90 && $rendValor <= 110 ? 'text-emerald-700' : 'text-amber-700' }}">
                            {{ !is_null($rendValor) ? number_format($rendValor, 1) . '%' : '—' }}
                        </span>
                    </div>
                    <div class="w-full bg-slate-200/70 rounded-full h-1.5 mt-1.5 overflow-hidden">
                        <div class="h-1.5 rounded-full {{ $pctEntrega >= 95 ? 'bg-emerald-500' : ($pctEntrega > 0 ? 'bg-cyan-500' : 'bg-slate-300') }}"
                             style="width: {{ $pctEntrega }}%"></div>
                    </div>
                </div>

                <div class="flex items-center justify-between text-[11px] font-mono text-slate-500">
                    <span>
                        @if($op->estado === 'BR DESTRUIDO')
                            <span class="text-rose-600 font-bold">Retirado ({{ $op->acta_destruccion_numero ?? 'Destruido' }})</span>
                        @elseif($ubicacionCorta)
                            <span class="text-cyan-800 font-bold"><i class="fas fa-map-marker-alt text-cyan-500 mr-1"></i>{{ $ubicacionCorta }}</span>
                        @else
                            <span class="italic text-slate-400">Sin ubicación 3D</span>
                        @endif
                    </span>
                    @if($aptoDest)
                        <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[9px] font-black uppercase">Destrucción ICA</span>
                    @elseif($op->fecha_vencimiento)
                        <span>Venc: {{ $op->fecha_vencimiento }}</span>
                    @endif
                </div>
            </div>

            <!-- Pie de Acciones Tarjeta -->
            <div class="pt-2.5 border-t border-slate-100 flex items-center justify-between gap-1.5">
                <div>
                    @if(!auth()->user()->hasRole(['calidad', 'CALIDAD']))
                        @if($op->estado === 'OP CREADA' || $op->estado === 'borrador')
                            <button @click="abrirModalEnviar({{ $op->id }}, '{{ $op->op }}')"
                                    class="px-2.5 py-1.5 rounded-lg text-[10px] font-black uppercase text-white bg-amber-500 hover:bg-amber-600 inline-flex items-center gap-1">
                                <i class="fas fa-paper-plane"></i> Enviar
                            </button>
                        @elseif(in_array($op->estado, ['OP EN PRODUCCION', 'enviada_a_maquila', 'en_proceso', 'entrega_parcial']))
                            <a href="{{ route('maquila.recepcion', $op->id) }}"
                               class="px-2.5 py-1.5 rounded-lg text-[10px] font-black uppercase text-white bg-[#005889] hover:bg-cyan-600 inline-flex items-center gap-1">
                                <i class="fas fa-truck-loading"></i> Recibir
                            </a>
                        @elseif($op->estado === 'OP TERMINADA - BR PENDIENTE' || $op->estado === 'completada_pendiente_liquidacion')
                            <a href="{{ route('maquila.llegada_br_form', $op->id) }}"
                               class="px-2.5 py-1.5 rounded-lg text-[10px] font-black uppercase text-white bg-purple-600 hover:bg-purple-700 inline-flex items-center gap-1">
                                <i class="fas fa-file-medical"></i> Llegada BR
                            </a>
                        @elseif($op->estado === 'BR REVISION DT')
                            <button @click="abrirModalRevisionDt({{ $op->id }}, '{{ $op->op }}')"
                                    class="px-2.5 py-1.5 rounded-lg text-[10px] font-black uppercase text-white bg-indigo-600 hover:bg-indigo-700 inline-flex items-center gap-1">
                                <i class="fas fa-user-check"></i> Rev. DT
                            </button>
                        @endif
                    @endif
                    @if($op->estado === 'BR REVISION CALIDAD')
                        <button @click="abrirModalRevisionQa({{ $op->id }}, '{{ $op->op }}')"
                                class="px-2.5 py-1.5 rounded-lg text-[10px] font-black uppercase text-white bg-cyan-600 hover:bg-cyan-700 inline-flex items-center gap-1">
                            <i class="fas fa-shield-alt"></i> Dictamen QA
                        </button>
                    @endif
                </div>

                <div class="inline-flex items-center gap-1">
                    <a href="{{ route('maquila.show', $op->id) }}"
                       class="px-2.5 py-1.5 rounded-lg text-[10px] font-black uppercase text-slate-700 bg-slate-100 hover:bg-slate-900 hover:text-white transition-all"
                       title="Ver Radar 360°">
                        Radar 360°
                    </a>
                    @if(!auth()->user()->hasRole(['calidad', 'CALIDAD']))
                        @if($op->estado !== 'BR DESTRUIDO')
                            <button type="button"
                                    @click="abrirModalDestruccionIndividual({ id: {{ $op->id }}, lote: '{{ addslashes($op->lote ?? '') }}', op: '{{ addslashes($op->op ?? '') }}', producto: '{{ addslashes($op->producto_nombre ?? '') }}', ubicacion: '{{ addslashes($op->posicion_archivo_fisico ?? 'Sin ubicación física') }}' })"
                                    class="w-7 h-7 rounded-lg text-rose-600 bg-rose-50 hover:bg-rose-600 hover:text-white border border-rose-200 inline-flex items-center justify-center transition-all"
                                    title="Destruir BR">
                                <i class="fas fa-fire-alt text-[10px]"></i>
                            </button>
                        @endif
                        <a href="{{ route('maquila.edit', $op->id) }}"
                           class="w-7 h-7 rounded-lg text-slate-600 bg-white hover:bg-cyan-600 hover:text-white border border-slate-200 inline-flex items-center justify-center transition-all"
                           title="Editar">
                            <i class="fas fa-pen text-[10px]"></i>
                        </a>
                        @if(auth()->user()->isAdmin() || auth()->user()->hasRole(['admin', 'ADMIN', 'Administrador']))
                            <button type="button"
                                    @click="confirmarEliminar({{ $op->id }}, '{{ addslashes($op->op ?? '') }}', '{{ addslashes($op->lote ?? '') }}')"
                                    class="w-7 h-7 rounded-lg text-red-600 bg-red-50 hover:bg-red-600 hover:text-white border border-red-200 inline-flex items-center justify-center transition-all"
                                    title="Eliminar">
                                <i class="fas fa-trash-alt text-[10px]"></i>
                            </button>
                        @endif
                    @endif
                </div>
            </div>
        </div>
        @empty
        <div class="col-span-full bg-white rounded-2xl border border-slate-200 p-12 text-center text-slate-400">
            <i class="fas fa-folder-open text-2xl mb-2 text-slate-300"></i>
            <p class="text-sm font-bold text-slate-600">No se encontraron órdenes de maquila</p>
        </div>
        @endforelse
    </div>
