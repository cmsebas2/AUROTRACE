@extends('layouts.app')

@section('header_title', 'Gobierno de Identidad, Roles & Permisos (IAM · 21 CFR Part 11)')

@section('content')
@php
    // Preparar datos enriquecidos para Alpine.js (Reactividad instantánea en Modales, Configurador Modular y Simulador)
    $usersJson = $users->map(function ($u) use ($auditStatsByUser) {
        $meta = $u->getProfileBadgeMeta();
        $custom = $u->getCustomPermissionArrays();
        $rolePerms = $u->getRolePermissionNames();
        $effectivePerms = $u->getEffectivePermissionNames();
        $stats = $auditStatsByUser[$u->id] ?? ['events' => 0, 'signatures' => 0];
        $shortUser = explode('@', $u->email)[0] ?? $u->email;

        return [
            'id'                    => $u->id,
            'name'                  => $u->name,
            'email'                 => $u->email,
            'short_user'            => $shortUser,
            'role'                  => $u->role,
            'area'                  => $meta['area'],
            'raw_area'              => $u->area ?? '',
            'signature_level'       => $meta['level'],
            'raw_signature_level'   => $u->signature_level ?? '',
            'badge_bg'              => $meta['badge_bg'],
            'avatar_bg'             => $meta['avatar_bg'],
            'icon'                  => $meta['icon'],
            'is_active'             => !$u->trashed(),
            'is_admin'              => $u->isAdmin(),
            'failed_login_attempts' => (int) ($u->failed_login_attempts ?? 0),
            'last_login'            => $u->last_login_at ? $u->last_login_at->format('Y-m-d H:i') : 'Nunca',
            'password_changed'      => $u->password_changed_at ? $u->password_changed_at->format('Y-m-d') : 'Estándar',
            'role_perms'            => array_values($rolePerms),
            'custom_grant'          => array_values($custom['grant']),
            'custom_revoke'         => array_values($custom['revoke']),
            'effective_perms'       => array_values($effectivePerms),
            'events_count'          => $stats['events'],
            'signatures_count'      => $stats['signatures'],
        ];
    })->values();

    $rolesJson = $roles->map(function ($r) use ($users) {
        $permNames = $r->permissions->pluck('name')->values()->all();
        $upperName = mb_strtoupper(trim($r->name));
        if (in_array($upperName, ['ADMIN', 'ADMINISTRADOR', 'SUPERADMIN', 'DIRECCION TECNICA', 'DIRECCIÓN TÉCNICA', 'DIRECTOR TECNICO Y DE PRODUCCION'])) {
            $permNames = array_keys(\App\Models\User::flatPermissionCatalog());
        }
        $userCount = $users->filter(fn($u) => mb_strtoupper(trim($u->role)) === $upperName)->count();

        return [
            'id'          => $r->id,
            'name'        => $r->name,
            'description' => $r->description ?? 'Perfil operativo regulado bajo protocolo 21 CFR Part 11.',
            'perm_names'  => $permNames,
            'users_count' => $userCount,
            'is_protected'=> in_array($upperName, ['ADMIN', 'OPERARIO', 'CALIDAD', 'DIRECTOR TECNICO Y DE PRODUCCION']),
        ];
    })->values();

    $initialRoleId = request('role_id') ?: ($roles->first()->id ?? null);
@endphp

<div class="w-full space-y-6 pb-16" x-data="iamGovernanceApp()">

    <!-- Notificaciones de Éxito / Error -->
    @if(session('success'))
        <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center justify-between shadow-sm">
            <div class="flex items-center space-x-3">
                <div class="w-8 h-8 rounded-xl bg-emerald-500 text-white flex items-center justify-center shadow-sm">
                    <i class="fas fa-check text-sm"></i>
                </div>
                <div>
                    <p class="text-xs font-black uppercase tracking-wider text-emerald-700">Operación IAM Registrada en Audit Trail</p>
                    <p class="text-sm font-semibold">{{ session('success') }}</p>
                </div>
            </div>
        </div>
    @endif

    @if($errors->any())
        <div class="p-4 rounded-2xl bg-red-50 border border-red-200 text-red-800 shadow-sm">
            <div class="flex items-center space-x-2 mb-1">
                <i class="fas fa-triangle-exclamation text-red-600"></i>
                <span class="text-xs font-black uppercase tracking-wider">Alerta de Validación IAM</span>
            </div>
            <ul class="list-disc pl-6 text-xs font-semibold space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- 1. HERO HEADER 3D (Gobierno de Identidad & Seguridad 21 CFR Part 11) -->
    <div class="relative overflow-hidden rounded-3xl bg-slate-900 text-white p-6 sm:p-8 shadow-2xl border border-slate-800">
        <div class="absolute -top-24 -right-24 w-96 h-96 bg-cyan-500/15 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute -bottom-24 -left-24 w-96 h-96 bg-blue-600/15 rounded-full blur-3xl pointer-events-none"></div>

        <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
            <div class="space-y-2.5">
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="px-3 py-1 rounded-full bg-cyan-500/20 text-cyan-300 font-mono text-[10px] font-black uppercase tracking-widest border border-cyan-500/30">
                        <i class="fas fa-fingerprint mr-1.5"></i>21 CFR Part 11 · IAM Core
                    </span>
                    <span class="px-3 py-1 rounded-full bg-emerald-500/20 text-emerald-300 text-[10px] font-extrabold border border-emerald-500/30 flex items-center">
                        <span class="w-2 h-2 rounded-full bg-emerald-400 mr-2 animate-pulse"></span>
                        Segregación Maker / Checker Activa
                    </span>
                    <span class="px-3 py-1 rounded-full bg-slate-800 text-slate-300 text-[10px] font-bold border border-slate-700">
                        9 Módulos · {{ $kpis['total_permissions'] }} Permisos Granulares
                    </span>
                </div>
                <h1 class="font-display text-2xl sm:text-3xl font-black text-white tracking-tight">
                    Centro de Control de Usuarios, Roles y Permisos
                </h1>
                <p class="text-xs sm:text-sm text-slate-300 font-medium max-w-3xl leading-relaxed">
                    Administre las credenciales del personal de planta, configure permisos granulares por rol o de forma individual por usuario para cada apartado de <strong>AUROTRACE</strong>, supervise firmas electrónicas y audite la bitácora inmutable.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button type="button"
                        @click="openCreateRoleModal()"
                        class="px-4 py-2.5 rounded-2xl text-xs font-extrabold uppercase tracking-wider text-cyan-300 bg-slate-800/90 hover:bg-slate-800 border border-cyan-500/30 transition-all flex items-center space-x-2 shadow-sm">
                    <i class="fas fa-shield-halved text-xs"></i>
                    <span>+ Nuevo Rol BPM</span>
                </button>

                <button type="button"
                        @click="openCreateUserModal()"
                        class="px-5 py-3 rounded-2xl text-xs font-black uppercase tracking-wider text-slate-900 bg-gradient-to-r from-cyan-400 to-cyan-300 hover:from-cyan-300 hover:to-cyan-200 shadow-3d-cyan transition-all flex items-center space-x-2">
                    <i class="fas fa-user-plus text-sm"></i>
                    <span>+ Nuevo Usuario Autorizado</span>
                </button>
            </div>
        </div>
    </div>

    <!-- 2. TARJETAS KPIs EJECUTIVOS IAM -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
        <!-- KPI 1: Usuarios Activos -->
        <div class="card-3d p-5 relative overflow-hidden">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Personal Autorizado</span>
                <div class="w-9 h-9 rounded-xl bg-cyan-50 text-cyan-600 flex items-center justify-center">
                    <i class="fas fa-users text-sm"></i>
                </div>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <span class="font-display text-3xl font-black text-slate-800">{{ $kpis['active_users'] }}</span>
                <span class="text-xs font-bold text-emerald-600">Activos</span>
                @if($kpis['inactive_users'] > 0)
                    <span class="text-[11px] font-semibold text-slate-400">/ {{ $kpis['inactive_users'] }} Inactivos</span>
                @endif
            </div>
            <p class="mt-2 text-[11px] text-slate-500 font-medium">De {{ $kpis['total_users'] }} cuentas totales en BD</p>
        </div>

        <!-- KPI 2: Roles BPM -->
        <div class="card-3d p-5 relative overflow-hidden cursor-pointer" @click="tab = 'matrix'">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Roles BPM Oficiales</span>
                <div class="w-9 h-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center">
                    <i class="fas fa-user-tag text-sm"></i>
                </div>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <span class="font-display text-3xl font-black text-slate-800">{{ $kpis['total_roles'] }}</span>
                <span class="text-xs font-bold text-indigo-600">Perfiles</span>
            </div>
            <p class="mt-2 text-[11px] text-slate-500 font-medium">Maker · Checker QA · DT · Admin</p>
        </div>

        <!-- KPI 3: Permisos Granulares -->
        <div class="card-3d p-5 relative overflow-hidden cursor-pointer" @click="tab = 'matrix'">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Permisos del ERP</span>
                <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                    <i class="fas fa-key text-sm"></i>
                </div>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <span class="font-display text-3xl font-black text-slate-800">{{ $kpis['total_permissions'] }}</span>
                <span class="text-xs font-bold text-emerald-600">En 9 Módulos</span>
            </div>
            <p class="mt-2 text-[11px] text-slate-500 font-medium">Por Rol + Permisos Individuales</p>
        </div>

        <!-- KPI 4: Firmas Electrónicas CFR 21 -->
        <div class="card-3d p-5 relative overflow-hidden cursor-pointer" @click="tab = 'audit'">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Firmas CFR 21</span>
                <div class="w-9 h-9 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center">
                    <i class="fas fa-file-signature text-sm"></i>
                </div>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <span class="font-display text-3xl font-black text-slate-800">{{ number_format($kpis['total_signatures']) }}</span>
                <span class="text-xs font-bold text-purple-600">Sellos</span>
            </div>
            <p class="mt-2 text-[11px] text-slate-500 font-medium">{{ number_format($kpis['total_audits']) }} eventos en Audit Trail</p>
        </div>

        <!-- KPI 5: Estado de Seguridad / Bloqueos -->
        <div class="card-3d p-5 relative overflow-hidden">
            <div class="flex items-center justify-between">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Seguridad de Acceso</span>
                <div class="w-9 h-9 rounded-xl {{ $kpis['locked_users'] > 0 ? 'bg-red-50 text-red-600' : 'bg-amber-50 text-amber-600' }} flex items-center justify-center">
                    <i class="fas {{ $kpis['locked_users'] > 0 ? 'fa-lock' : 'fa-shield-check' }} text-sm"></i>
                </div>
            </div>
            <div class="mt-3 flex items-baseline gap-2">
                <span class="font-display text-3xl font-black {{ $kpis['locked_users'] > 0 ? 'text-red-600' : 'text-slate-800' }}">{{ $kpis['locked_users'] }}</span>
                <span class="text-xs font-bold {{ $kpis['locked_users'] > 0 ? 'text-red-600' : 'text-emerald-600' }}">
                    {{ $kpis['locked_users'] > 0 ? 'Con Intentos Fallidos' : 'Sin Bloqueos' }}
                </span>
            </div>
            <p class="mt-2 text-[11px] text-slate-500 font-medium">Monitoreo de credenciales activo</p>
        </div>
    </div>

    <!-- 3. NAVEGACIÓN POR PESTAÑAS PRINCIPALES -->
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
        <div class="flex flex-wrap items-center gap-2">
            <button type="button"
                    @click="tab = 'users'"
                    :class="tab === 'users' ? 'bg-slate-900 text-white shadow-md' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200'"
                    class="px-5 py-2.5 rounded-2xl text-xs font-black uppercase tracking-wider transition-all flex items-center space-x-2">
                <i class="fas fa-id-badge text-xs"></i>
                <span>1. Directorio de Usuarios</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-black"
                      :class="tab === 'users' ? 'bg-cyan-400 text-slate-900' : 'bg-slate-100 text-slate-700'">
                    {{ $kpis['total_users'] }}
                </span>
            </button>

            <button type="button"
                    @click="tab = 'matrix'"
                    :class="tab === 'matrix' ? 'bg-slate-900 text-white shadow-md' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200'"
                    class="px-5 py-2.5 rounded-2xl text-xs font-black uppercase tracking-wider transition-all flex items-center space-x-2">
                <i class="fas fa-sliders text-xs"></i>
                <span>2. Roles & Permisos por Módulo</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-black"
                      :class="tab === 'matrix' ? 'bg-cyan-400 text-slate-900' : 'bg-slate-100 text-slate-700'">
                    {{ $kpis['total_permissions'] }}
                </span>
            </button>

            <button type="button"
                    @click="tab = 'simulator'"
                    :class="tab === 'simulator' ? 'bg-slate-900 text-white shadow-md' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200'"
                    class="px-5 py-2.5 rounded-2xl text-xs font-black uppercase tracking-wider transition-all flex items-center space-x-2">
                <i class="fas fa-sitemap text-xs"></i>
                <span>3. Simulador & Mapa de Accesos</span>
            </button>

            <button type="button"
                    @click="tab = 'audit'"
                    :class="tab === 'audit' ? 'bg-slate-900 text-white shadow-md' : 'bg-white text-slate-600 hover:bg-slate-100 border border-slate-200'"
                    class="px-5 py-2.5 rounded-2xl text-xs font-black uppercase tracking-wider transition-all flex items-center space-x-2">
                <i class="fas fa-fingerprint text-xs"></i>
                <span>4. Audit Trail Forense (CFR 21)</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-black"
                      :class="tab === 'audit' ? 'bg-cyan-400 text-slate-900' : 'bg-slate-100 text-slate-700'">
                    {{ $audits->count() }}
                </span>
            </button>
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- PESTAÑA 1: DIRECTORIO DE USUARIOS, CREDENCIALES Y PERMISOS INDIVIDUALES -->
    <!-- ======================================================================= -->
    <div x-show="tab === 'users'" x-cloak class="space-y-4">

        <!-- Barra de Búsqueda y Filtros Instantáneos -->
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm flex flex-wrap items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-3 flex-1">
                <!-- Buscador -->
                <div class="relative min-w-[260px] flex-1 max-w-md">
                    <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text"
                           x-model="userFilters.search"
                           placeholder="Buscar por nombre, correo, usuario corto o rol..."
                           class="w-full pl-9 pr-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 focus:ring-2 focus:ring-cyan-500 focus:border-cyan-500">
                </div>

                <!-- Filtro por Rol -->
                <select x-model="userFilters.role"
                        class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700 focus:ring-cyan-500 focus:border-cyan-500">
                    <option value="">Todos los Roles BPM</option>
                    <template x-for="r in rolesList" :key="r.id">
                        <option :value="r.name" x-text="r.name"></option>
                    </template>
                </select>

                <!-- Filtro por Estado -->
                <select x-model="userFilters.status"
                        class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700 focus:ring-cyan-500 focus:border-cyan-500">
                    <option value="all">Todos los Estados</option>
                    <option value="active">Solo Activos</option>
                    <option value="inactive">Solo Inactivos (Baja Lógica)</option>
                    <option value="locked">Con Intentos Fallidos</option>
                </select>
            </div>

            <div class="flex items-center space-x-2 text-xs font-bold text-slate-500">
                <span>Mostrando <strong class="text-slate-900" x-text="filteredUsers.length"></strong> de {{ $users->count() }} usuarios</span>
                <template x-if="userFilters.search || userFilters.role || userFilters.status !== 'all'">
                    <button type="button"
                            @click="userFilters = {search: '', role: '', status: 'all'}"
                            class="text-cyan-600 hover:text-cyan-800 underline ml-2">
                        Limpiar filtros
                    </button>
                </template>
            </div>
        </div>

        <!-- Tabla Avanzada de Usuarios -->
        <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-900 text-white">
                        <tr>
                            <th class="px-5 py-3.5 text-left text-[10px] font-black uppercase tracking-wider">Identidad & Login</th>
                            <th class="px-5 py-3.5 text-left text-[10px] font-black uppercase tracking-wider">Rol BPM & Nivel CFR 21</th>
                            <th class="px-5 py-3.5 text-left text-[10px] font-black uppercase tracking-wider">Permisos Asignados</th>
                            <th class="px-5 py-3.5 text-left text-[10px] font-black uppercase tracking-wider">Actividad & Firmas</th>
                            <th class="px-5 py-3.5 text-left text-[10px] font-black uppercase tracking-wider">Seguridad & Estado</th>
                            <th class="px-5 py-3.5 text-right text-[10px] font-black uppercase tracking-wider">Gobierno & Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        <template x-for="u in filteredUsers" :key="u.id">
                            <tr class="hover:bg-slate-50/90 transition-colors" :class="!u.is_active ? 'opacity-65 bg-slate-50/50' : ''">
                                <!-- 1. Identidad & Login -->
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="flex items-center space-x-3.5">
                                        <div class="w-10 h-10 rounded-xl bg-gradient-to-br text-white font-display font-black text-xs flex items-center justify-center shadow-sm flex-shrink-0"
                                             :class="u.avatar_bg">
                                            <span x-text="u.name.substring(0, 2).toUpperCase()"></span>
                                        </div>
                                        <div>
                                            <div class="flex items-center space-x-2">
                                                <span class="text-sm font-extrabold text-slate-900" x-text="u.name"></span>
                                                <span class="text-[10px] font-mono text-slate-400" x-text="'#' + u.id"></span>
                                            </div>
                                            <div class="flex items-center space-x-2 mt-0.5">
                                                <span class="text-xs text-slate-500 font-medium" x-text="u.email"></span>
                                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[10px] font-bold border border-slate-200"
                                                      title="Usuario corto para Login y Firma Electrónica">
                                                    <i class="fas fa-terminal text-[8px] mr-1 text-cyan-600"></i><span x-text="u.short_user"></span>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- 2. Rol BPM & Nivel CFR 21 -->
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="flex flex-col items-start space-y-1">
                                        <span class="px-2.5 py-1 rounded-lg text-[10px] font-black uppercase tracking-wider border"
                                              :class="u.badge_bg">
                                            <i class="fas mr-1" :class="u.icon"></i>
                                            <span x-text="u.role"></span>
                                        </span>
                                        <span class="text-[10px] font-bold text-slate-500 uppercase tracking-tight" x-text="u.signature_level"></span>
                                        <span class="text-[10px] text-slate-400 font-medium" x-text="u.area"></span>
                                    </div>
                                </td>

                                <!-- 3. Permisos Efectivos -->
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="space-y-1.5">
                                        <div class="flex items-center space-x-2">
                                            <span class="text-xs font-extrabold text-slate-800" x-text="u.effective_perms.length + ' / ' + totalPermissionsCount + ' permisos'"></span>
                                            <template x-if="u.custom_grant.length > 0">
                                                <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[9px] font-black uppercase"
                                                      title="Permisos adicionales otorgados individualmente">
                                                    +<span x-text="u.custom_grant.length"></span> Especial
                                                </span>
                                            </template>
                                            <template x-if="u.custom_revoke.length > 0">
                                                <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[9px] font-black uppercase"
                                                      title="Permisos del rol restringidos individualmente">
                                                    -<span x-text="u.custom_revoke.length"></span> Restringido
                                                </span>
                                            </template>
                                        </div>
                                        <div class="w-36 h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                            <div class="h-full bg-gradient-to-r from-cyan-500 to-blue-600 rounded-full"
                                                 :style="`width: ${Math.min(100, Math.round((u.effective_perms.length / totalPermissionsCount) * 100))}%`"></div>
                                        </div>
                                        <div class="flex items-center space-x-2 pt-0.5">
                                            <button type="button"
                                                    @click="openUserPermissionsModal(u)"
                                                    class="text-[11px] font-extrabold text-cyan-600 hover:text-cyan-800 flex items-center space-x-1">
                                                <i class="fas fa-key text-[10px]"></i>
                                                <span>Dar / Quitar Permisos</span>
                                            </button>
                                            <span class="text-slate-300">|</span>
                                            <button type="button"
                                                    @click="simulatorUserId = u.id; tab = 'simulator'"
                                                    class="text-[11px] font-bold text-slate-500 hover:text-slate-800"
                                                    title="Simular qué ve este usuario en la página">
                                                Simular vista
                                            </button>
                                        </div>
                                    </div>
                                </td>

                                <!-- 4. Actividad & Firmas CFR 21 -->
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="flex items-center space-x-3">
                                        <div class="text-center px-2.5 py-1 rounded-xl bg-purple-50 border border-purple-100">
                                            <div class="text-xs font-black text-purple-700" x-text="u.signatures_count"></div>
                                            <div class="text-[9px] font-bold uppercase text-purple-500">Firmas</div>
                                        </div>
                                        <div class="text-center px-2.5 py-1 rounded-xl bg-slate-50 border border-slate-200">
                                            <div class="text-xs font-black text-slate-700" x-text="u.events_count"></div>
                                            <div class="text-[9px] font-bold uppercase text-slate-400">Eventos</div>
                                        </div>
                                    </div>
                                    <div class="mt-1.5 text-[10px] text-slate-500">
                                        Últ. acceso: <strong class="font-mono text-slate-700" x-text="u.last_login"></strong>
                                    </div>
                                </td>

                                <!-- 5. Seguridad & Estado -->
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="flex flex-col items-start space-y-1">
                                        <template x-if="u.is_active">
                                            <span class="px-2.5 py-0.5 inline-flex items-center text-[10px] font-black uppercase rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 mr-1.5"></span>Activo
                                            </span>
                                        </template>
                                        <template x-if="!u.is_active">
                                            <span class="px-2.5 py-0.5 inline-flex items-center text-[10px] font-black uppercase rounded-full bg-red-100 text-red-800 border border-red-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-red-500 mr-1.5"></span>Inactivo (SoftDelete)
                                            </span>
                                        </template>

                                        <template x-if="u.failed_login_attempts > 0">
                                            <span class="px-2 py-0.5 rounded bg-red-50 text-red-700 border border-red-200 text-[10px] font-bold">
                                                <i class="fas fa-triangle-exclamation mr-1"></i><span x-text="u.failed_login_attempts"></span> intento(s) fallido(s)
                                            </span>
                                        </template>
                                        <template x-if="u.failed_login_attempts === 0">
                                            <span class="text-[10px] text-slate-400 font-medium">
                                                <i class="fas fa-check-circle text-emerald-500 mr-1"></i>Firma CFR 21 Habilitada
                                            </span>
                                        </template>
                                    </div>
                                </td>

                                <!-- 6. Acciones -->
                                <td class="px-5 py-4 whitespace-nowrap text-right">
                                    <div class="inline-flex items-center space-x-1.5">
                                        <!-- Configurar Permisos Individuales -->
                                        <button type="button"
                                                @click="openUserPermissionsModal(u)"
                                                class="p-2 rounded-xl bg-cyan-50 text-cyan-700 hover:bg-cyan-100 border border-cyan-200 transition"
                                                title="Configurar Permisos de este Usuario">
                                            <i class="fas fa-user-lock text-xs"></i>
                                        </button>

                                        <!-- Editar Perfil -->
                                        <button type="button"
                                                @click="openEditUserModal(u)"
                                                class="p-2 rounded-xl bg-indigo-50 text-indigo-700 hover:bg-indigo-100 border border-indigo-200 transition"
                                                title="Editar Perfil, Rol y Área">
                                            <i class="fas fa-pen-to-square text-xs"></i>
                                        </button>

                                        <!-- Reset Contraseña / PIN / Desbloquear -->
                                        <button type="button"
                                                @click="openSecurityModal(u)"
                                                class="p-2 rounded-xl bg-amber-50 text-amber-700 hover:bg-amber-100 border border-amber-200 transition"
                                                title="Cambiar Contraseña, PIN Firma CFR 21 o Desbloquear">
                                            <i class="fas fa-key text-xs"></i>
                                        </button>

                                        <!-- Ver Auditoría del Usuario -->
                                        <a :href="'{{ route('users.index') }}?tab=audit&audit_user=' + u.id"
                                           class="p-2 rounded-xl bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition"
                                           title="Ver Historial de Auditoría y Firmas de este Usuario">
                                            <i class="fas fa-clock-rotate-left text-xs"></i>
                                        </a>

                                        <!-- Activar / Inactivar -->
                                        <form :action="'/users/' + u.id + '/toggle'" method="POST" class="inline">
                                            @csrf
                                            <button type="submit"
                                                    onclick="return confirm('¿Confirma cambiar el estado de acceso de este usuario? Su historial de firmas en lotes se conservará intacto (21 CFR Part 11).')"
                                                    class="p-2 rounded-xl border transition text-xs font-bold"
                                                    :class="u.is_active ? 'bg-orange-50 text-orange-600 hover:bg-orange-100 border-orange-200' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border-emerald-200'"
                                                    :title="u.is_active ? 'Inactivar Cuenta (SoftDelete)' : 'Reactivar Cuenta'">
                                                <i class="fas" :class="u.is_active ? 'fa-user-slash' : 'fa-user-check'"></i>
                                            </button>
                                        </form>

                                        <!-- Eliminar Definitivamente -->
                                        <form :action="'/users/' + u.id + '/delete'" method="POST" class="inline">
                                            @csrf
                                            <button type="submit"
                                                    onclick="return confirm('⚠️ ¿Está seguro de ELIMINAR DEFINITIVAMENTE este usuario? Se borrará por completo de la base de datos y ya no aparecerá en el directorio.')"
                                                    class="p-2 rounded-xl bg-red-600 text-white hover:bg-red-700 border border-red-700 transition text-xs font-bold shadow-xs"
                                                    title="Eliminar Usuario Definitivamente">
                                                <i class="fas fa-trash-can"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        </template>

                        <tr x-show="filteredUsers.length === 0">
                            <td colspan="6" class="px-6 py-12 text-center text-slate-400 font-bold text-xs uppercase tracking-wider">
                                No se encontraron usuarios con los criterios de búsqueda seleccionados.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @include('users.partials.tab-roles-matrix')

    @include('users.partials.tab-simulator')

    @include('users.partials.tab-audit-trail')

    @include('users.partials.modals')

</div>

@push('scripts')
<style>
    .tabla-rigida-audit { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .tabla-rigida-audit th, .tabla-rigida-audit td { border-bottom: 1px solid #e2e8f0; vertical-align: top; }
    pre { white-space: pre-wrap; word-wrap: break-word; }
</style>

<script>
    function iamGovernanceApp() {
        const usersData = @json($usersJson);
        const rolesData = @json($rolesJson);
        const allPermKeys = @json(array_keys($flatCatalog));

        return {
            tab: '{{ request('tab', 'users') }}',
            matrixViewMode: '{{ request('view_mode', 'modular') }}',
            usersList: usersData,
            rolesList: rolesData,
            allPermissionKeys: allPermKeys,
            totalPermissionsCount: allPermKeys.length,

            // Filtros del Directorio de Usuarios
            userFilters: {
                search: '',
                role: '',
                status: 'all'
            },

            // Configurador Modular por Rol
            selectedRoleId: {{ $initialRoleId ? (int) $initialRoleId : 'null' }},
            selectedRolePerms: [],

            // Simulador de Accesos
            simulatorUserId: usersData.length > 0 ? usersData[0].id : null,

            // Modales
            showUserModal: false,
            editMode: false,
            userForm: { id: null, name: '', email: '', role: '', area: '', signature_level: '' },

            showUserPermsModal: false,
            permModalUser: null,
            permModalSelected: [],

            showSecurityModal: false,
            securityUser: null,

            showRoleModal: false,

            // Audit Drawer
            activeAudit: null,
            openDrawer: false,

            init() {
                if (this.selectedRoleId) {
                    this.selectRoleForModular(this.selectedRoleId);
                } else if (this.rolesList.length > 0) {
                    this.selectRoleForModular(this.rolesList[0].id);
                }
            },

            get filteredUsers() {
                return this.usersList.filter(u => {
                    const q = this.userFilters.search.toLowerCase().trim();
                    const matchesSearch = !q ||
                        u.name.toLowerCase().includes(q) ||
                        u.email.toLowerCase().includes(q) ||
                        u.short_user.toLowerCase().includes(q) ||
                        u.role.toLowerCase().includes(q) ||
                        u.area.toLowerCase().includes(q);

                    const matchesRole = !this.userFilters.role ||
                        u.role.toUpperCase() === this.userFilters.role.toUpperCase();

                    let matchesStatus = true;
                    if (this.userFilters.status === 'active') matchesStatus = u.is_active;
                    if (this.userFilters.status === 'inactive') matchesStatus = !u.is_active;
                    if (this.userFilters.status === 'locked') matchesStatus = u.failed_login_attempts > 0;

                    return matchesSearch && matchesRole && matchesStatus;
                });
            },

            get currentSelectedRole() {
                return this.rolesList.find(r => r.id === this.selectedRoleId) || null;
            },

            get simulatedUser() {
                return this.usersList.find(u => u.id === this.simulatorUserId) || null;
            },

            get simulatedSidebarItems() {
                const u = this.simulatedUser;
                if (!u) return [];
                const p = u.effective_perms;
                return [
                    { label: 'Centro de Monitoreo', route: '/dashboard', icon: 'fa-chart-pie', allowed: p.includes('ver_dashboard') },
                    { label: 'Catálogo & Fórmulas', route: '/productos', icon: 'fa-flask', allowed: p.includes('ver_productos') },
                    { label: 'OPs Activas Planta', route: '/ops/activas', icon: 'fa-clipboard-list', allowed: p.includes('ver_monitoreo_ops') },
                    { label: 'Ejecución de Lotes EBR', route: '/ops/ejecucion', icon: 'fa-industry', allowed: p.includes('ejecutar_manufactura') },
                    { label: 'Expedientes Batch Record', route: '/batch-records', icon: 'fa-file-pdf', allowed: p.includes('ver_expedientes_batch_records') },
                    { label: 'Dictamen Calidad (QA)', route: '/calidad', icon: 'fa-shield-halved', allowed: p.includes('ver_aseguramiento_calidad') },
                    { label: 'Consultas BR (Archivo 3D)', route: '/consultas-br', icon: 'fa-boxes-packing', allowed: p.includes('ver_modulo_archivo_3d') },
                    { label: 'Genealogía 360° & Liberación', route: '/genealogia', icon: 'fa-bolt', allowed: p.includes('ver_genealogia') },
                    { label: 'Maquilas Externas', route: '/maquilas', icon: 'fa-truck-ramp-box', allowed: p.includes('acceso_maquilas_externas') },
                    { label: 'Usuarios & Permisos IAM', route: '/users', icon: 'fa-user-lock', allowed: p.includes('gestionar_usuarios_roles') || p.includes('gestionar_ajustes_sistema') },
                ];
            },

            selectRoleForModular(roleId) {
                this.selectedRoleId = roleId;
                const found = this.rolesList.find(r => r.id === roleId);
                this.selectedRolePerms = found ? [...found.perm_names] : [];
            },

            toggleModuleInRole(keys, enable) {
                if (enable) {
                    this.selectedRolePerms = Array.from(new Set([...this.selectedRolePerms, ...keys]));
                } else {
                    this.selectedRolePerms = this.selectedRolePerms.filter(k => !keys.includes(k));
                }
            },

            applyPresetToRole(preset) {
                const presets = {
                    'ALL': [...this.allPermissionKeys],
                    'NONE': [],
                    'QA_DIRECTOR': [
                        'ver_dashboard', 'ver_productos', 'imprimir_ficha_tecnica', 'aprobar_op',
                        'ver_monitoreo_ops', 'verificar_ajuste_activos', 'aprobar_codificado',
                        'verificacion_controles_en_proceso', 'realizar_despeje_y_muestreo',
                        'ver_aseguramiento_calidad', 'registrar_coas', 'aprobar_coas',
                        'dictaminar_calidad_qa', 'ver_expedientes_batch_records', 'ver_genealogia',
                        'liberacion_final_lote', 'firmar_liberacion', 'ver_modulo_archivo_3d',
                        'gestionar_archivo_fisico_3d', 'acceso_maquilas_externas',
                        'revision_calidad_maquila', 'ver_audit_trail', 'ver_auditoria'
                    ],
                    'QA_INSPECTOR': [
                        'ver_productos', 'ver_monitoreo_ops', 'verificar_ajuste_activos',
                        'aprobar_codificado', 'realizar_despeje_y_muestreo',
                        'verificacion_controles_en_proceso', 'ver_aseguramiento_calidad',
                        'registrar_coas', 'dictaminar_calidad_qa', 'ver_expedientes_batch_records',
                        'ver_modulo_archivo_3d', 'gestionar_archivo_fisico_3d',
                        'acceso_maquilas_externas', 'revision_calidad_maquila'
                    ],
                    'ANALISTA_PROD': [
                        'ver_dashboard', 'ver_productos', 'gestionar_productos_formulas',
                        'configurar_instructivos_ebr', 'imprimir_ficha_tecnica', 'crear_op',
                        'ver_monitoreo_ops', 'registrar_ajuste_activos', 'solicitar_aprobacion_codificado',
                        'ejecutar_manufactura', 'ver_expedientes_batch_records', 'ver_modulo_archivo_3d',
                        'gestionar_archivo_fisico_3d', 'acceso_maquilas_externas',
                        'gestionar_ordenes_maquila', 'registrar_recepcion_maquila',
                        'acceder_reacondicionamiento', 'gestionar_inventario'
                    ],
                    'OPERARIO_EBR': [
                        'ver_dashboard', 'ver_productos', 'ejecutar_manufactura',
                        'registrar_conciliacion_materiales', 'realizar_despeje_y_muestreo',
                        'registrar_manufactura_y_pesaje', 'registrar_envasado_acondicionamiento',
                        'registrar_ajuste_activos', 'solicitar_aprobacion_codificado'
                    ]
                };
                this.selectedRolePerms = presets[preset] || [];
            },

            openCreateUserModal() {
                this.editMode = false;
                this.userForm = {
                    id: null,
                    name: '',
                    email: '',
                    role: this.rolesList.length > 0 ? this.rolesList[0].name : 'OPERARIO',
                    area: '',
                    signature_level: ''
                };
                this.showUserModal = true;
            },

            openEditUserModal(u) {
                this.editMode = true;
                this.userForm = {
                    id: u.id,
                    name: u.name,
                    email: u.email,
                    role: u.role,
                    area: u.raw_area || '',
                    signature_level: u.raw_signature_level || ''
                };
                this.showUserModal = true;
            },

            openUserPermissionsModal(u) {
                this.permModalUser = JSON.parse(JSON.stringify(u));
                this.permModalSelected = [...u.effective_perms];
                this.showUserPermsModal = true;
            },

            onPermModalRoleChange() {
                if (!this.permModalUser) return;
                const roleObj = this.rolesList.find(r => r.name.toUpperCase() === this.permModalUser.role.toUpperCase());
                if (roleObj) {
                    this.permModalSelected = [...roleObj.perm_names];
                }
            },

            resetUserPermsToRole() {
                this.onPermModalRoleChange();
            },

            toggleModuleInUserModal(keys, enable) {
                if (enable) {
                    this.permModalSelected = Array.from(new Set([...this.permModalSelected, ...keys]));
                } else {
                    this.permModalSelected = this.permModalSelected.filter(k => !keys.includes(k));
                }
            },

            openSecurityModal(u) {
                this.securityUser = u;
                this.showSecurityModal = true;
            },

            openCreateRoleModal() {
                this.showRoleModal = true;
            }
        };
    }
</script>
@endpush
@endsection
