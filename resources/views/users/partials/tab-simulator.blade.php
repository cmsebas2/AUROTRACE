    <!-- ======================================================================= -->
    <!-- PESTAÑA 3: SIMULADOR & MAPA DE ACCESOS DE LA PÁGINA (AUROTRACE)         -->
    <!-- ======================================================================= -->
    <div x-show="tab === 'simulator'" x-cloak style="display: none;" class="space-y-6">
        <div class="bg-white p-6 rounded-3xl border border-slate-200/80 shadow-sm space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-4">
                <div>
                    <span class="px-2.5 py-1 rounded-full bg-cyan-50 text-cyan-700 text-[10px] font-black uppercase tracking-wider border border-cyan-200">
                        Diagnóstico de Permisos en Vivo
                    </span>
                    <h2 class="font-display text-xl font-black text-slate-900 mt-1">
                        Simulador de Acceso por Usuario en AUROTRACE
                    </h2>
                    <p class="text-xs text-slate-500">
                        Seleccione cualquier usuario para inspeccionar qué apartados del menú lateral y qué acciones del flujo EBR tiene habilitadas.
                    </p>
                </div>

                <div class="flex items-center space-x-3">
                    <label class="text-xs font-black uppercase text-slate-500">Inspeccionar Usuario:</label>
                    <select x-model.number="simulatorUserId"
                            class="rounded-2xl border border-slate-300 px-4 py-2.5 text-xs font-extrabold text-slate-800 bg-slate-50 focus:ring-cyan-500">
                        <template x-for="u in usersList" :key="u.id">
                            <option :value="u.id" x-text="u.name + ' (' + u.role + ')'"></option>
                        </template>
                    </select>
                    <template x-if="simulatedUser">
                        <button type="button"
                                @click="openUserPermissionsModal(simulatedUser)"
                                class="px-4 py-2.5 rounded-2xl bg-cyan-500 hover:bg-cyan-600 text-white text-xs font-black uppercase tracking-wider shadow-sm transition">
                            <i class="fas fa-sliders mr-1"></i>Modificar sus Permisos
                        </button>
                    </template>
                </div>
            </div>

            <template x-if="simulatedUser">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <!-- Vista Previa del Menú Lateral (Sidebar) de ese Usuario -->
                    <div class="lg:col-span-4 bg-slate-900 text-white rounded-3xl p-5 border border-slate-800 space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                            <div>
                                <div class="text-[10px] font-black uppercase tracking-widest text-cyan-400">Simulación Menú Lateral</div>
                                <div class="text-sm font-black mt-0.5" x-text="simulatedUser.name"></div>
                                <div class="text-[10px] text-slate-400 font-mono" x-text="simulatedUser.role"></div>
                            </div>
                            <span class="px-2.5 py-1 rounded-full text-[10px] font-black"
                                  :class="simulatedUser.is_active ? 'bg-emerald-500/20 text-emerald-300' : 'bg-red-500/20 text-red-300'"
                                  x-text="simulatedUser.is_active ? 'CUENTA ACTIVA' : 'CUENTA INACTIVA'"></span>
                        </div>

                        <div class="space-y-2 text-xs">
                            <template x-for="nav in simulatedSidebarItems" :key="nav.label">
                                <div class="flex items-center justify-between px-3.5 py-2.5 rounded-xl border transition"
                                     :class="nav.allowed ? 'bg-slate-800/90 border-cyan-500/30 text-white' : 'bg-slate-900/40 border-slate-800 text-slate-500 line-through'">
                                    <div class="flex items-center space-x-2.5">
                                        <i class="fas w-4 text-center" :class="[nav.icon, nav.allowed ? 'text-cyan-400' : 'text-slate-600']"></i>
                                        <div>
                                            <div class="font-bold text-xs" x-text="nav.label"></div>
                                            <div class="text-[10px] font-mono text-slate-400" x-text="nav.route"></div>
                                        </div>
                                    </div>
                                    <span class="px-2 py-0.5 rounded text-[9px] font-black uppercase"
                                          :class="nav.allowed ? 'bg-emerald-500/20 text-emerald-300' : 'bg-slate-800 text-slate-500'"
                                          x-text="nav.allowed ? 'VISIBLE' : 'OCULTO'"></span>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Desglose de Capacidades en los 9 Módulos -->
                    <div class="lg:col-span-8 grid grid-cols-1 md:grid-cols-2 gap-4">
                        @foreach($permissionCatalog as $modKey => $module)
                            <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50/60 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center space-x-2">
                                        <i class="fas {{ $module['icon'] }} text-cyan-600 text-xs"></i>
                                        <span class="text-xs font-black uppercase text-slate-800">{{ $module['title'] }}</span>
                                    </div>
                                    <span class="font-mono text-[10px] text-slate-400">{{ $module['route_label'] }}</span>
                                </div>
                                <div class="space-y-1.5">
                                    @foreach($module['permissions'] as $permKey => $permMeta)
                                        <div class="flex items-center justify-between px-2.5 py-1.5 rounded-xl bg-white border border-slate-200/80 text-[11px]">
                                            <span class="font-semibold text-slate-700 truncate pr-2">{{ $permMeta['label'] }}</span>
                                            <span class="px-2 py-0.5 rounded text-[9px] font-black uppercase flex-shrink-0"
                                                  :class="simulatedUser.effective_perms.includes('{{ $permKey }}') ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-400'"
                                                  x-text="simulatedUser.effective_perms.includes('{{ $permKey }}') ? 'AUTORIZADO' : 'BLOQUEADO'">
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </template>
        </div>
    </div>
