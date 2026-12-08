    <!-- ======================================================================= -->
    <!-- PESTAÑA 4: AUDIT TRAIL FORENSE & FIRMAS ELECTRÓNICAS (21 CFR PART 11)   -->
    <!-- ======================================================================= -->
    <div x-show="tab === 'audit'" x-cloak style="display: none;" class="space-y-4">

        <!-- Barra de Filtros Forenses -->
        <form method="GET" action="{{ route('users.index') }}" class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm flex flex-wrap gap-4 items-end">
            <input type="hidden" name="tab" value="audit">

            <div class="flex-1 min-w-[220px]">
                <label class="block text-[10px] font-black uppercase tracking-wider text-slate-500 mb-1">Búsqueda Forense (Lote, Acción, IP, Motivo)</label>
                <input type="text" name="q" value="{{ request('q') }}" placeholder="Ej. 604MT02, FIRMA, LIBERACION..."
                       class="w-full border border-slate-200 rounded-xl px-3.5 py-2 text-xs font-semibold focus:ring-cyan-500 focus:border-cyan-500">
            </div>

            <div>
                <label class="block text-[10px] font-black uppercase tracking-wider text-slate-500 mb-1">Filtrar por Usuario</label>
                <select name="audit_user" class="border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-700">
                    <option value="">Todos los Usuarios</option>
                    @foreach($users as $u)
                        <option value="{{ $u->id }}" {{ (string) request('audit_user') === (string) $u->id ? 'selected' : '' }}>
                            {{ $u->name }} ({{ $u->role }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center space-x-4 h-9">
                <label class="flex items-center space-x-2 text-xs font-extrabold text-purple-700 cursor-pointer">
                    <input type="checkbox" name="only_signatures" value="1" {{ request('only_signatures') ? 'checked' : '' }} class="rounded border-purple-300 text-purple-600 focus:ring-purple-500">
                    <span>Solo Firmas CFR 21</span>
                </label>

                <label class="flex items-center space-x-2 text-xs font-extrabold text-red-700 cursor-pointer">
                    <input type="checkbox" name="alert" value="1" {{ request('alert') ? 'checked' : '' }} class="rounded border-red-300 text-red-600 focus:ring-red-500">
                    <span>Solo Alertas y Desviaciones</span>
                </label>
            </div>

            <div class="ml-auto flex gap-2">
                @if(request('q') || request('alert') || request('audit_user') || request('only_signatures'))
                    <a href="{{ route('users.index', ['tab' => 'audit']) }}" class="bg-slate-100 text-slate-700 px-4 py-2 rounded-xl text-xs font-bold hover:bg-slate-200">
                        Limpiar
                    </a>
                @endif
                <button type="submit" class="bg-slate-900 text-white px-5 py-2 rounded-xl text-xs font-black uppercase tracking-wider hover:bg-slate-800 transition">
                    Filtrar Bitácora
                </button>
            </div>
        </form>

        <!-- Tabla Rígida de Auditoría Inmutable -->
        <div class="bg-white shadow-sm rounded-3xl border border-slate-200 overflow-hidden relative">
            <table class="tabla-rigida-audit">
                <thead class="bg-slate-900 sticky top-0 z-10 text-white">
                    <tr>
                        <th class="w-1/5 text-left px-4 py-3.5 text-[10px] font-black uppercase tracking-wider">Módulo / Acción</th>
                        <th class="w-1/6 text-left px-4 py-3.5 text-[10px] font-black uppercase tracking-wider">Fecha y Sello Hora</th>
                        <th class="w-1/6 text-left px-4 py-3.5 text-[10px] font-black uppercase tracking-wider">Ejecutor & IP</th>
                        <th class="w-1/2 text-left px-4 py-3.5 text-[10px] font-black uppercase tracking-wider">Narrativa Forense del Evento</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($audits as $audit)
                        @php
                            $style = $audit->action_style;
                            $badge = $audit->module_badge;
                            $human = $audit->human_description;
                            $meta = $audit->metadata;
                        @endphp
                        <tr class="hover:bg-slate-50 transition cursor-pointer group"
                            @click="activeAudit = {{ json_encode([
                                'id' => $audit->id,
                                'date' => $audit->created_at ? $audit->created_at->format('d/m/Y H:i:s') : '',
                                'user' => $audit->user->name ?? 'Sistema',
                                'ip' => $audit->ip_address,
                                'module' => $badge,
                                'action' => mb_strtoupper($audit->action),
                                'style' => $style,
                                'description' => $human,
                                'old' => json_decode($audit->old_values, true),
                                'new' => json_decode($audit->clean_new_values, true),
                                'meta' => $meta,
                                'reason' => $audit->reason
                            ]) }}; openDrawer = true;">

                            <td class="p-4">
                                <div class="flex items-center space-x-2 mb-1.5">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider {{ $badge['color'] }}">
                                        {{ $badge['name'] }}
                                    </span>
                                    <span class="text-[10px] font-mono text-slate-400">#{{ $audit->id }}</span>
                                </div>
                                <div class="flex items-center space-x-1.5" style="color: {{ $style['color'] }}">
                                    <span class="text-sm font-bold">{{ $style['icon'] }}</span>
                                    <span class="text-xs font-black uppercase tracking-tight">{{ $audit->action }}</span>
                                </div>
                            </td>

                            <td class="p-4 align-top">
                                <div class="text-xs font-bold text-slate-800">{{ $audit->created_at ? $audit->created_at->format('d M Y') : '-' }}</div>
                                <div class="text-[11px] text-slate-500 font-mono">{{ $audit->created_at ? $audit->created_at->format('H:i:s') : '' }}</div>
                            </td>

                            <td class="p-4 align-top">
                                <div class="text-xs font-extrabold text-slate-900 truncate">{{ $audit->user->name ?? 'Sistema Automático' }}</div>
                                <div class="text-[10px] text-slate-400 font-mono">{{ $audit->ip_address }}</div>
                            </td>

                            <td class="p-4 align-top">
                                <div class="text-xs sm:text-sm text-slate-700 font-medium leading-snug pr-4 group-hover:text-slate-900">
                                    {{ $human }}
                                </div>
                                <div class="mt-1.5 flex gap-2">
                                    <span class="text-[10px] text-cyan-600 font-extrabold opacity-0 group-hover:opacity-100 transition">Inspeccionar evidencia JSON &rarr;</span>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center p-12 text-slate-400 font-bold uppercase tracking-widest text-xs">
                                No se encontraron registros en el Audit Trail para los filtros seleccionados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
