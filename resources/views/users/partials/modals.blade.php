    <!-- ======================================================================= -->
    <!-- MODAL 1: CREAR / EDITAR PERFIL DE USUARIO                               -->
    <!-- ======================================================================= -->
    <div x-show="showUserModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto" style="display: none;">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div x-show="showUserModal" x-transition.opacity class="fixed inset-0 bg-slate-900/75 backdrop-blur-sm" @click="showUserModal = false"></div>

            <div x-show="showUserModal"
                 x-transition
                 class="relative bg-white rounded-3xl shadow-2xl max-w-xl w-full overflow-hidden border border-slate-200 z-10">
                <form :action="editMode ? '/users/' + userForm.id : '{{ route('users.store') }}'" method="POST">
                    @csrf
                    <template x-if="editMode">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    <div class="px-6 py-5 bg-slate-900 text-white flex items-center justify-between">
                        <div>
                            <span class="text-[10px] font-mono uppercase tracking-widest text-cyan-400">Credencial Electrónica 21 CFR Part 11</span>
                            <h3 class="text-lg font-black mt-0.5" x-text="editMode ? 'Editar Perfil de Usuario Autorizado' : 'Registrar Nuevo Usuario en Planta'"></h3>
                        </div>
                        <button type="button" @click="showUserModal = false" class="text-slate-400 hover:text-white">
                            <i class="fas fa-times text-lg"></i>
                        </button>
                    </div>

                    <div class="p-6 space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-black uppercase text-slate-700 mb-1">Nombre Completo del Funcionario *</label>
                                <input type="text" name="name" x-model="userForm.name" required placeholder="Ej. Dra. Constanza Pérez / Juan Operario"
                                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-semibold focus:ring-cyan-500 focus:border-cyan-500">
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-xs font-black uppercase text-slate-700 mb-1">Correo o Identificador de Acceso (Login) *</label>
                                <input type="text" name="email" x-model="userForm.email" required placeholder="Ej. analista@aurofarma.com o simplemente: analista"
                                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-semibold focus:ring-cyan-500 focus:border-cyan-500">
                                <p class="text-[11px] text-slate-400 mt-1">Si escribe solo el usuario sin <code>@</code>, el sistema asignará automáticamente <code>@aurofarma.com</code>.</p>
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-xs font-black uppercase text-slate-700 mb-1">Rol Oficial BPM (Segregación Maker / Checker) *</label>
                                <select name="role" x-model="userForm.role" required
                                        class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-sm font-bold text-slate-800 focus:ring-cyan-500 focus:border-cyan-500">
                                    <option value="" disabled>Seleccione el Rol Regulatorio...</option>
                                    <template x-for="r in rolesList" :key="r.id">
                                        <option :value="r.name" x-text="r.name + ' (' + r.perm_names.length + ' permisos base)'"></option>
                                    </template>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-black uppercase text-slate-700 mb-1">Área Operativa</label>
                                <select name="area" x-model="userForm.area"
                                        class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-bold text-slate-700">
                                    <option value="">Automática según Rol</option>
                                    <option value="PLANTA DE MANUFACTURA EBR">PLANTA DE MANUFACTURA EBR</option>
                                    <option value="ASEGURAMIENTO DE CALIDAD (QA)">ASEGURAMIENTO DE CALIDAD (QA)</option>
                                    <option value="DIRECCIÓN TÉCNICA & PLANTA">DIRECCIÓN TÉCNICA & PLANTA</option>
                                    <option value="PLANEACIÓN & MAQUILAS">PLANEACIÓN & MAQUILAS</option>
                                    <option value="CUSTODIA ARCHIVO FÍSICO 3D">CUSTODIA ARCHIVO FÍSICO 3D</option>
                                    <option value="SISTEMAS & GOBIERNO IAM">SISTEMAS & GOBIERNO IAM</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-black uppercase text-slate-700 mb-1">Nivel de Firma CFR 21</label>
                                <select name="signature_level" x-model="userForm.signature_level"
                                        class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-bold text-slate-700">
                                    <option value="">Automático según Rol</option>
                                    <option value="MAKER / EJECUTOR EN PLANTA">MAKER / EJECUTOR EN PLANTA</option>
                                    <option value="CHECKER / VERIFICADOR QA">CHECKER / VERIFICADOR QA</option>
                                    <option value="LIBERADOR / APROBADOR DT">LIBERADOR / APROBADOR DT</option>
                                    <option value="SUPERUSUARIO / CUSTODIO CFR 21">SUPERUSUARIO / CUSTODIO CFR 21</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-black uppercase text-slate-700 mb-1"
                                       x-text="editMode ? 'Nueva Contraseña (Opcional)' : 'Contraseña de Acceso *'"></label>
                                <input type="password" name="password" :required="!editMode" minlength="6"
                                       placeholder="Mínimo 6 caracteres"
                                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:ring-cyan-500">
                            </div>

                            <div>
                                <label class="block text-xs font-black uppercase text-slate-700 mb-1">PIN / Clave Firma CFR 21 (Opcional)</label>
                                <input type="password" name="pin_firma" minlength="4"
                                       placeholder="Vacío = misma contraseña"
                                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:ring-cyan-500">
                            </div>
                        </div>
                    </div>

                    <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex items-center justify-end space-x-3">
                        <button type="button" @click="showUserModal = false" class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700 hover:bg-slate-100">
                            Cancelar
                        </button>
                        <button type="submit" class="px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-black uppercase tracking-wider shadow-md">
                            <i class="fas fa-save mr-1.5"></i>Guardar Usuario
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- MODAL 2: CONFIGURADOR DE PERMISOS INDIVIDUALES POR USUARIO (OVERRIDES)  -->
    <!-- ======================================================================= -->
    <div x-show="showUserPermsModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto" style="display: none;">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div x-show="showUserPermsModal" x-transition.opacity class="fixed inset-0 bg-slate-900/75 backdrop-blur-sm" @click="showUserPermsModal = false"></div>

            <div x-show="showUserPermsModal"
                 x-transition
                 class="relative bg-white rounded-3xl shadow-2xl max-w-5xl w-full overflow-hidden border border-slate-200 z-10 max-h-[90vh] flex flex-col">
                <template x-if="permModalUser">
                    <form :action="'/users/' + permModalUser.id + '/permissions'" method="POST" class="flex flex-col max-h-[90vh]">
                        @csrf

                        <!-- Header -->
                        <div class="px-6 py-4 bg-slate-900 text-white flex flex-wrap items-center justify-between gap-4 flex-shrink-0">
                            <div>
                                <div class="flex items-center space-x-2">
                                    <span class="px-2 py-0.5 rounded bg-cyan-500/20 text-cyan-300 font-mono text-[10px] font-black uppercase">
                                        Permisos Granulares por Usuario
                                    </span>
                                    <span class="text-xs text-slate-300 font-bold" x-text="permModalSelected.length + ' de ' + totalPermissionsCount + ' permisos activos'"></span>
                                </div>
                                <h3 class="text-lg font-black mt-0.5">
                                    Permisos de: <span class="text-cyan-400" x-text="permModalUser.name"></span>
                                </h3>
                            </div>

                            <div class="flex items-center space-x-2">
                                <button type="button" @click="permModalSelected = [...allPermissionKeys]" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-[11px] font-bold text-cyan-300">
                                    Habilitar Todos
                                </button>
                                <button type="button" @click="resetUserPermsToRole()" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-[11px] font-bold text-slate-300">
                                    Restaurar a su Rol Base
                                </button>
                                <button type="button" @click="showUserPermsModal = false" class="text-slate-400 hover:text-white ml-2">
                                    <i class="fas fa-times text-lg"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Selector de Rol Base dentro del Modal -->
                        <div class="px-6 py-3 bg-slate-100 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3 flex-shrink-0">
                            <div class="flex items-center space-x-3">
                                <label class="text-xs font-black uppercase text-slate-700">Rol Base del Usuario:</label>
                                <select name="role" x-model="permModalUser.role" @change="onPermModalRoleChange()"
                                        class="rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-extrabold text-slate-900 bg-white">
                                    <template x-for="r in rolesList" :key="r.id">
                                        <option :value="r.name" x-text="r.name"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="text-[11px] text-slate-600 font-medium">
                                Puede marcar o desmarcar cualquier permiso específico para este usuario sin alterar a los demás usuarios del mismo rol.
                            </div>
                        </div>

                        <!-- Cuerpo Scrollable con los 9 Módulos -->
                        <div class="p-6 overflow-y-auto space-y-4 flex-1">
                            @foreach($permissionCatalog as $modKey => $module)
                                @php
                                    $modPermKeys = array_keys($module['permissions']);
                                @endphp
                                <div class="rounded-2xl border border-slate-200 overflow-hidden">
                                    <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                                        <div class="flex items-center space-x-2">
                                            <i class="fas {{ $module['icon'] }} text-cyan-600 text-xs"></i>
                                            <span class="text-xs font-black uppercase text-slate-800">{{ $module['title'] }}</span>
                                            <span class="text-[10px] font-mono text-slate-400">{{ $module['route_label'] }}</span>
                                        </div>
                                        <div class="space-x-2">
                                            <button type="button" @click="toggleModuleInUserModal({{ json_encode($modPermKeys) }}, true)" class="text-[10px] font-extrabold text-cyan-700 hover:underline">Activar módulo</button>
                                            <span class="text-slate-300">|</span>
                                            <button type="button" @click="toggleModuleInUserModal({{ json_encode($modPermKeys) }}, false)" class="text-[10px] font-bold text-slate-400 hover:text-slate-600">Quitar módulo</button>
                                        </div>
                                    </div>
                                    <div class="p-3.5 grid grid-cols-1 md:grid-cols-2 gap-2.5 bg-white">
                                        @foreach($module['permissions'] as $permKey => $permMeta)
                                            <label class="flex items-start space-x-2.5 p-2.5 rounded-xl border transition cursor-pointer"
                                                   :class="permModalSelected.includes('{{ $permKey }}') ? 'bg-cyan-50/50 border-cyan-300' : 'border-slate-200 hover:bg-slate-50'">
                                                <input type="checkbox"
                                                       name="effective_permissions[]"
                                                       value="{{ $permKey }}"
                                                       x-model="permModalSelected"
                                                       class="mt-0.5 h-4 w-4 rounded border-slate-300 text-cyan-600 focus:ring-cyan-500">
                                                <div class="flex-1 min-w-0">
                                                    <div class="flex items-center justify-between">
                                                        <span class="text-xs font-bold text-slate-800">{{ $permMeta['label'] }}</span>
                                                        <span class="text-[8px] font-black uppercase px-1.5 py-0.5 rounded bg-slate-100 text-slate-600">{{ $permMeta['type'] }}</span>
                                                    </div>
                                                    <p class="text-[10px] text-slate-500 mt-0.5">{{ $permMeta['desc'] }}</p>
                                                </div>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <!-- Footer -->
                        <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3 flex-shrink-0">
                            <input type="text" name="reason" placeholder="Justificación de auditoría (Opcional - 21 CFR Part 11)..."
                                   class="flex-1 min-w-[240px] rounded-xl border border-slate-300 px-3 py-2 text-xs">
                            <div class="flex items-center space-x-2">
                                <button type="button" @click="showUserPermsModal = false" class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700">
                                    Cancelar
                                </button>
                                <button type="submit" class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-[#005889] to-[#06B6D4] text-white text-xs font-black uppercase tracking-wider shadow-md">
                                    <i class="fas fa-check mr-1.5"></i>Guardar Permisos del Usuario
                                </button>
                            </div>
                        </div>
                    </form>
                </template>
            </div>
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- MODAL 3: DESBLOQUEO DE CUENTA & RESET DE CONTRASEÑA / FIRMA CFR 21      -->
    <!-- ======================================================================= -->
    <div x-show="showSecurityModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto" style="display: none;">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div x-show="showSecurityModal" x-transition.opacity class="fixed inset-0 bg-slate-900/75 backdrop-blur-sm" @click="showSecurityModal = false"></div>

            <div x-show="showSecurityModal"
                 x-transition
                 class="relative bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden border border-slate-200 z-10">
                <template x-if="securityUser">
                    <form :action="'/users/' + securityUser.id + '/unlock'" method="POST">
                        @csrf
                        <div class="px-6 py-4 bg-amber-500 text-slate-900 flex items-center justify-between">
                            <div>
                                <span class="text-[10px] font-black uppercase tracking-widest">Custodia de Seguridad CFR 21</span>
                                <h3 class="text-base font-black">Credenciales & Desbloqueo</h3>
                            </div>
                            <button type="button" @click="showSecurityModal = false" class="text-slate-900/70 hover:text-slate-900">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>

                        <div class="p-6 space-y-4">
                            <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200 text-xs">
                                <div class="font-black text-slate-800" x-text="securityUser.name"></div>
                                <div class="text-slate-500 font-mono" x-text="securityUser.email"></div>
                                <div class="mt-1 text-[11px] font-bold text-amber-700">
                                    Intentos fallidos actuales: <span x-text="securityUser.failed_login_attempts"></span>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-black uppercase text-slate-700 mb-1">Nueva Contraseña de Acceso (Opcional)</label>
                                <input type="password" name="new_password" minlength="6" placeholder="Dejar vacío para solo desbloquear intentos"
                                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
                            </div>

                            <div>
                                <label class="block text-xs font-black uppercase text-slate-700 mb-1">Nuevo PIN de Firma Electrónica CFR 21 (Opcional)</label>
                                <input type="password" name="new_pin" minlength="4" placeholder="Dejar vacío para sincronizar con contraseña"
                                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm">
                            </div>

                            <template x-if="!securityUser.is_active">
                                <label class="flex items-center space-x-2 text-xs font-bold text-emerald-700 cursor-pointer">
                                    <input type="checkbox" name="restore_account" value="1" checked class="rounded text-emerald-600">
                                    <span>Reactivar también esta cuenta inactiva</span>
                                </label>
                            </template>

                            <div>
                                <label class="block text-xs font-black uppercase text-slate-700 mb-1">Motivo para el Audit Trail</label>
                                <input type="text" name="reason" placeholder="Ej. Restablecimiento solicitado por el operario..."
                                       class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs">
                            </div>
                        </div>

                        <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex justify-end space-x-2">
                            <button type="button" @click="showSecurityModal = false" class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700">
                                Cancelar
                            </button>
                            <button type="submit" class="px-5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-black uppercase">
                                Aplicar y Auditar
                            </button>
                        </div>
                    </form>
                </template>
            </div>
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- MODAL 4: CREAR NUEVO ROL BPM                                            -->
    <!-- ======================================================================= -->
    <div x-show="showRoleModal" x-cloak class="fixed inset-0 z-50 overflow-y-auto" style="display: none;">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div x-show="showRoleModal" x-transition.opacity class="fixed inset-0 bg-slate-900/75 backdrop-blur-sm" @click="showRoleModal = false"></div>

            <div x-show="showRoleModal"
                 x-transition
                 class="relative bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden border border-slate-200 z-10">
                <form action="{{ route('users.roles.store') }}" method="POST">
                    @csrf
                    <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
                        <div>
                            <span class="text-[10px] font-mono uppercase tracking-widest text-cyan-400">Arquitectura RBAC</span>
                            <h3 class="text-base font-black">Crear Nuevo Rol BPM</h3>
                        </div>
                        <button type="button" @click="showRoleModal = false" class="text-slate-400 hover:text-white">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>

                    <div class="p-6 space-y-4">
                        <div>
                            <label class="block text-xs font-black uppercase text-slate-700 mb-1">Nombre del Rol / Cargo en Planta *</label>
                            <input type="text" name="name" required placeholder="Ej. SUPERVISOR DE ENVASE / JEFE DE ALMACÉN"
                                   class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm font-bold uppercase">
                        </div>

                        <div>
                            <label class="block text-xs font-black uppercase text-slate-700 mb-1">Descripción Operativa</label>
                            <input type="text" name="description" placeholder="Ej. Responsable de línea de acondicionamiento y codificado"
                                   class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-xs">
                        </div>

                        <div>
                            <label class="block text-xs font-black uppercase text-slate-700 mb-1">Clonar Permisos Iniciales Desde (Opcional)</label>
                            <select name="clone_from" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs font-bold text-slate-700">
                                <option value="">Iniciar con 0 permisos (Configurar luego)</option>
                                <template x-for="r in rolesList" :key="r.id">
                                    <option :value="r.id" x-text="r.name + ' (' + r.perm_names.length + ' permisos)'"></option>
                                </template>
                            </select>
                        </div>
                    </div>

                    <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex justify-end space-x-2">
                        <button type="button" @click="showRoleModal = false" class="px-4 py-2 rounded-xl border border-slate-300 bg-white text-xs font-bold text-slate-700">
                            Cancelar
                        </button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-cyan-500 hover:bg-cyan-600 text-white text-xs font-black uppercase">
                            Crear Rol Oficial
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- DRAWER LATERAL DE AUDITORÍA FORENSE (DETALLE DEL EVENTO)                -->
    <!-- ======================================================================= -->
    <div x-show="openDrawer" x-cloak class="fixed inset-0 overflow-hidden z-50" style="display: none;">
        <div class="absolute inset-0 overflow-hidden">
            <div x-show="openDrawer" x-transition.opacity class="absolute inset-0 bg-slate-900/40 backdrop-blur-xs" @click="openDrawer = false"></div>
            <div class="fixed inset-y-0 right-0 max-w-full flex">
                <div x-show="openDrawer"
                     x-transition:enter="transform transition ease-in-out duration-300"
                     x-transition:enter-start="translate-x-full"
                     x-transition:enter-end="translate-x-0"
                     x-transition:leave="transform transition ease-in-out duration-300"
                     x-transition:leave-start="translate-x-0"
                     x-transition:leave-end="translate-x-full"
                     class="w-screen max-w-md">
                    <div class="h-full flex flex-col bg-white shadow-2xl overflow-y-scroll">
                        <template x-if="activeAudit">
                            <div>
                                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between" :style="`background-color: ${activeAudit.style.bg}`">
                                    <div class="flex items-center space-x-3">
                                        <span class="text-2xl" :style="`color: ${activeAudit.style.color}`" x-text="activeAudit.style.icon"></span>
                                        <h2 class="text-base font-black text-slate-800 uppercase tracking-tight" x-text="activeAudit.action"></h2>
                                    </div>
                                    <button @click="openDrawer = false" class="text-slate-400 hover:text-slate-600">
                                        <i class="fas fa-times text-lg"></i>
                                    </button>
                                </div>

                                <div class="p-6 space-y-6">
                                    <div class="grid grid-cols-2 gap-4">
                                        <div>
                                            <div class="text-[10px] font-black text-slate-400 uppercase tracking-wider mb-1">Módulo</div>
                                            <span class="px-2 py-1 rounded text-xs font-bold" :class="activeAudit.module.color" x-text="activeAudit.module.name"></span>
                                        </div>
                                        <div>
                                            <div class="text-[10px] font-black text-slate-400 uppercase tracking-wider mb-1">Sello de Tiempo</div>
                                            <div class="text-xs font-bold text-slate-800 font-mono" x-text="activeAudit.date"></div>
                                        </div>
                                        <div>
                                            <div class="text-[10px] font-black text-slate-400 uppercase tracking-wider mb-1">Firma / Ejecutor</div>
                                            <div class="text-xs font-bold text-slate-800" x-text="activeAudit.user"></div>
                                        </div>
                                        <div>
                                            <div class="text-[10px] font-black text-slate-400 uppercase tracking-wider mb-1">IP de Terminal</div>
                                            <div class="text-xs font-bold text-slate-800 font-mono" x-text="activeAudit.ip"></div>
                                        </div>
                                    </div>

                                    <hr class="border-slate-100">

                                    <div>
                                        <div class="text-[10px] font-black text-slate-400 uppercase tracking-wider mb-2">Narrativa del Evento</div>
                                        <div class="bg-slate-50 rounded-2xl p-4 text-xs sm:text-sm text-slate-700 leading-relaxed border border-slate-200/80" x-text="activeAudit.description"></div>
                                        <template x-if="activeAudit.reason">
                                            <div class="mt-2 text-xs italic text-slate-500 border-l-2 border-cyan-500 pl-2">Justificación: <span x-text="activeAudit.reason"></span></div>
                                        </template>
                                    </div>

                                    <template x-if="activeAudit.old && Object.keys(activeAudit.old).length > 0">
                                        <div>
                                            <div class="text-[10px] font-black text-slate-400 uppercase tracking-wider mb-2">Comparativa Antes / Después</div>
                                            <div class="space-y-2.5">
                                                <template x-for="(val, key) in activeAudit.new" :key="key">
                                                    <template x-if="activeAudit.old[key] !== undefined && activeAudit.old[key] !== val">
                                                        <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-xs">
                                                            <div class="text-xs font-bold text-slate-800 mb-1.5" x-text="key"></div>
                                                            <div class="flex items-center space-x-2 text-xs font-mono">
                                                                <div class="flex-1 bg-red-50 text-red-700 p-2 rounded line-through overflow-hidden text-ellipsis" x-text="typeof activeAudit.old[key] === 'object' ? JSON.stringify(activeAudit.old[key]) : activeAudit.old[key]"></div>
                                                                <div class="text-slate-400">&rarr;</div>
                                                                <div class="flex-1 bg-emerald-50 text-emerald-700 p-2 rounded overflow-hidden text-ellipsis" x-text="typeof val === 'object' ? JSON.stringify(val) : val"></div>
                                                            </div>
                                                        </div>
                                                    </template>
                                                </template>
                                            </div>
                                        </div>
                                    </template>

                                    <div x-data="{ showRaw: false }" class="border border-slate-200 rounded-2xl overflow-hidden">
                                        <button type="button" @click="showRaw = !showRaw" class="w-full bg-slate-50 px-4 py-3 flex justify-between items-center hover:bg-slate-100 transition">
                                            <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">Evidencia Técnica (JSON)</span>
                                            <span class="text-slate-400" x-text="showRaw ? '▲' : '▼'"></span>
                                        </button>
                                        <div x-show="showRaw" class="p-4 bg-slate-900 text-emerald-400 font-mono text-[10px] overflow-x-auto">
                                            <pre x-text="JSON.stringify(activeAudit.new, null, 2)"></pre>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>
