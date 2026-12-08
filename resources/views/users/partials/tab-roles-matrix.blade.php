    <!-- ======================================================================= -->
    <!-- PESTAÑA 2: ROLES BPM & MATRIZ DE PERMISOS POR MÓDULO (MAKER / CHECKER)  -->
    <!-- ======================================================================= -->
    <div x-show="tab === 'matrix'" x-cloak style="display: none;" class="space-y-6">

        <!-- Selector de Modo de Visualización -->
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-base font-black text-slate-900">Arquitectura de Permisos Basada en Roles (RBAC · 21 CFR Part 11)</h2>
                <p class="text-xs text-slate-500 font-medium">Configure qué opciones, pantallas y firmas electrónicas puede ejecutar cada Rol en los 9 módulos de AUROTRACE.</p>
            </div>

            <div class="flex items-center space-x-2 bg-slate-100 p-1 rounded-xl border border-slate-200">
                <button type="button"
                        @click="matrixViewMode = 'modular'"
                        :class="matrixViewMode === 'modular' ? 'bg-slate-900 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                        class="px-3.5 py-1.5 rounded-lg text-xs font-extrabold transition">
                    <i class="fas fa-grip mr-1.5"></i>Configurador por Rol y Módulo
                </button>
                <button type="button"
                        @click="matrixViewMode = 'table'"
                        :class="matrixViewMode === 'table' ? 'bg-slate-900 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                        class="px-3.5 py-1.5 rounded-lg text-xs font-extrabold transition">
                    <i class="fas fa-table-cells mr-1.5"></i>Matriz Global Cruzada
                </button>
            </div>
        </div>

        <!-- MODO 2A: CONFIGURADOR MODULAR POR ROL (TARJETAS DE LOS 9 MÓDULOS) -->
        <div x-show="matrixViewMode === 'modular'" class="grid grid-cols-1 lg:grid-cols-12 gap-6">

            <!-- Columna Izquierda: Lista de Roles BPM -->
            <div class="lg:col-span-4 space-y-3">
                <div class="bg-white p-4 rounded-3xl border border-slate-200/80 shadow-sm space-y-3">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <span class="text-xs font-black uppercase tracking-wider text-slate-700">Perfiles / Roles BPM</span>
                        <button type="button"
                                @click="openCreateRoleModal()"
                                class="text-xs font-extrabold text-cyan-600 hover:text-cyan-800">
                            + Crear Rol
                        </button>
                    </div>

                    <div class="space-y-2 max-h-[620px] overflow-y-auto pr-1">
                        <template x-for="r in rolesList" :key="r.id">
                            <div @click="selectRoleForModular(r.id)"
                                 class="p-3.5 rounded-2xl border transition-all cursor-pointer flex items-center justify-between"
                                 :class="selectedRoleId === r.id ? 'bg-slate-900 text-white border-slate-900 shadow-md' : 'bg-slate-50/70 hover:bg-slate-100 text-slate-800 border-slate-200'">
                                <div class="min-w-0 pr-2">
                                    <div class="text-xs font-black uppercase tracking-wide truncate" x-text="r.name"></div>
                                    <div class="text-[10px] mt-1 flex items-center space-x-2"
                                         :class="selectedRoleId === r.id ? 'text-cyan-300' : 'text-slate-500'">
                                        <span><i class="fas fa-key mr-1"></i><span x-text="r.perm_names.length"></span> permisos</span>
                                        <span>•</span>
                                        <span><i class="fas fa-user mr-1"></i><span x-text="r.users_count"></span> usuario(s)</span>
                                    </div>
                                </div>
                                <i class="fas fa-chevron-right text-xs"
                                   :class="selectedRoleId === r.id ? 'text-cyan-400' : 'text-slate-300'"></i>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <!-- Columna Derecha: Los 9 Módulos del Rol Seleccionado -->
            <div class="lg:col-span-8">
                <template x-if="currentSelectedRole">
                    <form :action="'/users/roles/' + currentSelectedRole.id + '/sync-single'" method="POST" class="space-y-5">
                        @csrf

                        <!-- Cabecera del Rol Seleccionado + Plantillas Rápidas -->
                        <div class="bg-white p-5 rounded-3xl border border-slate-200/80 shadow-sm space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-4">
                                <div>
                                    <div class="flex items-center space-x-2">
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-cyan-50 text-cyan-700 border border-cyan-200">
                                            Editando Rol BPM
                                        </span>
                                        <span class="text-xs font-bold text-slate-400" x-text="selectedRolePerms.length + ' de ' + totalPermissionsCount + ' permisos activos'"></span>
                                    </div>
                                    <h3 class="font-display text-xl font-black text-slate-900 mt-1" x-text="currentSelectedRole.name"></h3>
                                </div>

                                <div class="flex items-center space-x-2">
                                    <button type="submit"
                                            class="px-5 py-2.5 rounded-2xl bg-gradient-to-r from-[#005889] to-[#06B6D4] hover:opacity-95 text-white text-xs font-black uppercase tracking-wider shadow-3d-button transition flex items-center space-x-2">
                                        <i class="fas fa-floppy-disk"></i>
                                        <span>Guardar Permisos del Rol</span>
                                    </button>
                                </div>
                            </div>

                            <!-- Preajustes / Plantillas Recomendadas -->
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400 mr-1">Cargar Plantilla Rápida:</span>
                                <button type="button" @click="applyPresetToRole('ALL')" class="px-2.5 py-1 rounded-lg text-[10px] font-extrabold bg-slate-100 hover:bg-slate-200 text-slate-700 transition">
                                    Acceso Total (36/36)
                                </button>
                                <button type="button" @click="applyPresetToRole('QA_DIRECTOR')" class="px-2.5 py-1 rounded-lg text-[10px] font-extrabold bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 transition">
                                    Director / Coord. Calidad QA
                                </button>
                                <button type="button" @click="applyPresetToRole('QA_INSPECTOR')" class="px-2.5 py-1 rounded-lg text-[10px] font-extrabold bg-teal-50 hover:bg-teal-100 text-teal-700 border border-teal-200 transition">
                                    Inspector de Calidad
                                </button>
                                <button type="button" @click="applyPresetToRole('ANALISTA_PROD')" class="px-2.5 py-1 rounded-lg text-[10px] font-extrabold bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 transition">
                                    Analista de Producción / Maquilas
                                </button>
                                <button type="button" @click="applyPresetToRole('OPERARIO_EBR')" class="px-2.5 py-1 rounded-lg text-[10px] font-extrabold bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 transition">
                                    Operario EBR (Maker)
                                </button>
                                <button type="button" @click="applyPresetToRole('NONE')" class="px-2.5 py-1 rounded-lg text-[10px] font-extrabold bg-red-50 hover:bg-red-100 text-red-600 transition">
                                    Desmarcar Todo
                                </button>
                            </div>
                        </div>

                        <!-- Tarjetas de los 9 Módulos del Sistema -->
                        <div class="space-y-4">
                            @foreach($permissionCatalog as $modKey => $module)
                                @php
                                    $modPermKeys = array_keys($module['permissions']);
                                @endphp
                                <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">
                                    <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200/80 flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex items-center space-x-3">
                                            <div class="w-8 h-8 rounded-xl bg-slate-900 text-cyan-400 flex items-center justify-center text-xs">
                                                <i class="fas {{ $module['icon'] }}"></i>
                                            </div>
                                            <div>
                                                <div class="flex items-center space-x-2">
                                                    <h4 class="text-xs font-black uppercase tracking-wider text-slate-900">{{ $module['title'] }}</h4>
                                                    <span class="px-2 py-0.5 rounded bg-slate-200/70 text-slate-600 font-mono text-[10px] font-bold">{{ $module['route_label'] }}</span>
                                                </div>
                                                <p class="text-[11px] text-slate-500 font-medium">{{ $module['description'] }}</p>
                                            </div>
                                        </div>

                                        <div class="flex items-center space-x-2">
                                            <button type="button"
                                                    @click="toggleModuleInRole({{ json_encode($modPermKeys) }}, true)"
                                                    class="text-[10px] font-extrabold text-cyan-700 hover:underline">
                                                Marcar módulo
                                            </button>
                                            <span class="text-slate-300">|</span>
                                            <button type="button"
                                                    @click="toggleModuleInRole({{ json_encode($modPermKeys) }}, false)"
                                                    class="text-[10px] font-bold text-slate-400 hover:text-slate-600">
                                                Quitar
                                            </button>
                                        </div>
                                    </div>

                                    <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-3">
                                        @foreach($module['permissions'] as $permKey => $permMeta)
                                            <label class="flex items-start space-x-3 p-3 rounded-2xl border transition cursor-pointer"
                                                   :class="selectedRolePerms.includes('{{ $permKey }}') ? 'bg-cyan-50/40 border-cyan-300 shadow-sm' : 'bg-white hover:bg-slate-50 border-slate-200'">
                                                <input type="checkbox"
                                                       name="permission_names[]"
                                                       value="{{ $permKey }}"
                                                       x-model="selectedRolePerms"
                                                       class="mt-0.5 h-4 w-4 rounded border-slate-300 text-cyan-600 focus:ring-cyan-500">
                                                <div class="flex-1 min-w-0">
                                                    <div class="flex items-center justify-between gap-1">
                                                        <span class="text-xs font-extrabold text-slate-800 leading-snug">{{ $permMeta['label'] }}</span>
                                                        <span class="px-1.5 py-0.5 rounded text-[8px] font-black uppercase flex-shrink-0
                                                            {{ $permMeta['type'] === 'MAKER' ? 'bg-blue-100 text-blue-800' : '' }}
                                                            {{ $permMeta['type'] === 'CHECKER' ? 'bg-emerald-100 text-emerald-800' : '' }}
                                                            {{ $permMeta['type'] === 'FIRMA_CFR21' ? 'bg-purple-100 text-purple-800' : '' }}
                                                            {{ $permMeta['type'] === 'ADMIN' ? 'bg-rose-100 text-rose-800' : '' }}
                                                            {{ $permMeta['type'] === 'LECTURA' ? 'bg-slate-100 text-slate-700' : '' }}">
                                                            {{ $permMeta['type'] }}
                                                        </span>
                                                    </div>
                                                    <p class="text-[11px] text-slate-500 mt-1 leading-relaxed">{{ $permMeta['desc'] }}</p>
                                                    <span class="inline-block mt-1 font-mono text-[9px] text-slate-400">{{ $permKey }}</span>
                                                </div>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </form>
                </template>
            </div>
        </div>

        <!-- MODO 2B: MATRIZ GLOBAL CRUZADA (TABLA COMPARATIVA TODOS LOS ROLES) -->
        <div x-show="matrixViewMode === 'table'" style="display: none;">
            <form action="{{ route('users.roles.sync') }}" method="POST" class="space-y-4">
                @csrf
                <div class="bg-white rounded-3xl shadow-sm overflow-x-auto border border-slate-200">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-900 text-white">
                            <tr>
                                <th class="px-4 py-3.5 text-left font-black uppercase tracking-wider sticky left-0 bg-slate-900 z-10 min-w-[280px]">
                                    Módulo / Permiso del Sistema
                                </th>
                                @foreach($roles as $role)
                                    <th class="px-3 py-3.5 text-center font-black uppercase tracking-wider text-cyan-300 min-w-[110px]">
                                        {{ $role->name }}
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 bg-white">
                            @foreach($permissionCatalog as $modKey => $module)
                                <tr class="bg-slate-100/90">
                                    <td colspan="{{ $roles->count() + 1 }}" class="px-4 py-2 font-black text-[11px] uppercase tracking-wider text-slate-800">
                                        <i class="fas {{ $module['icon'] }} text-cyan-600 mr-2"></i>{{ $module['title'] }}
                                        <span class="text-slate-400 font-mono ml-2">({{ $module['route_label'] }})</span>
                                    </td>
                                </tr>
                                @foreach($module['permissions'] as $permKey => $permMeta)
                                    @php
                                        $permModel = $permissions[$permKey] ?? null;
                                    @endphp
                                    @if($permModel)
                                        <tr class="hover:bg-slate-50 transition">
                                            <td class="px-4 py-3 sticky left-0 bg-white z-10 border-r border-slate-100">
                                                <div class="font-bold text-slate-800">{{ $permMeta['label'] }}</div>
                                                <div class="text-[10px] text-slate-400 font-mono">{{ $permKey }}</div>
                                            </td>
                                            @foreach($roles as $role)
                                                <td class="px-3 py-3 text-center">
                                                    <input type="checkbox"
                                                           name="permissions[{{ $role->id }}][]"
                                                           value="{{ $permModel->id }}"
                                                           class="h-4 w-4 text-cyan-600 focus:ring-cyan-500 border-slate-300 rounded cursor-pointer"
                                                           {{ $role->permissions->contains('id', $permModel->id) ? 'checked' : '' }}>
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endif
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="px-6 py-3 rounded-2xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-black uppercase tracking-wider shadow-lg transition flex items-center space-x-2">
                        <i class="fas fa-check-double"></i>
                        <span>Sincronizar Matriz Global (21 CFR Part 11)</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
