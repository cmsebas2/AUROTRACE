<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Carbon\Carbon;

class MaquilaProductionOrder extends Model
{
    use SoftDeletes;

    protected $table = 'maquila_production_orders';

    protected $fillable = [
        'numero_odm',
        'op',
        'producto_nombre',
        'producto_id',
        'forma_farmaceutica',
        'lote',
        'tamano_lote',
        'unidad_medida',
        'numero_sdm',
        'tipo_producto',
        'maquilador_id',
        'fecha_planeacion',
        'fecha_estimada_produccion',
        'prioridad',
        'fecha_paso_generacion',
        'fecha_creacion',
        'fecha_fabricacion',
        'fecha_vencimiento',
        'fecha_destruccion_br',
        'vigencia_meses',
        'fecha_envio_maquila',
        'fecha_llegada_br',
        'total_producto_terminado_fabricado',
        'rendimiento_real',
        'posicion_archivo_fisico',
        'estado_br_dt',
        'comentario_dt',
        'fecha_revision_dt',
        'usuario_dt_id',
        'certificado_fisicoquimico',
        'certificado_microbiologico',
        'certificado_endotoxinas',
        'liberar_br',
        'fecha_liberacion_br',
        'estado_br_calidad',
        'observaciones_calidad',
        'usuario_calidad_id',
        'estado',
        'usuario_creador_id',
        'observaciones',
        'acta_destruccion_id',
        'acta_destruccion_numero',
        'fecha_destruccion_ejecutada',
    ];

    protected $casts = [
        'fecha_planeacion' => 'date',
        'fecha_estimada_produccion' => 'date',
        'fecha_paso_generacion' => 'datetime',
        'fecha_creacion' => 'date',
        'fecha_envio_maquila' => 'date',
        'fecha_llegada_br' => 'date',
        'fecha_liberacion_br' => 'date',
        'fecha_destruccion_ejecutada' => 'date',
        'fecha_revision_dt' => 'datetime',
        'liberar_br' => 'boolean',
        'tamano_lote' => 'float',
        'total_producto_terminado_fabricado' => 'float',
        'rendimiento_real' => 'float',
    ];

    public function setLiberarBrAttribute($value)
    {
        if (is_bool($value)) {
            $this->attributes['liberar_br'] = $value ? \Illuminate\Support\Facades\DB::raw('true') : \Illuminate\Support\Facades\DB::raw('false');
        } elseif (is_null($value)) {
            $this->attributes['liberar_br'] = \Illuminate\Support\Facades\DB::raw('false');
        } else {
            $val = (!empty($value) && $value != '0' && $value !== 'false' && $value !== 'NO');
            $this->attributes['liberar_br'] = $val ? \Illuminate\Support\Facades\DB::raw('true') : \Illuminate\Support\Facades\DB::raw('false');
        }
    }

    public function maquilador()
    {
        return $this->belongsTo(Maquilador::class, 'maquilador_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'usuario_creador_id');
    }

    public function dtUser()
    {
        return $this->belongsTo(User::class, 'usuario_dt_id');
    }

    public function qaUser()
    {
        return $this->belongsTo(User::class, 'usuario_calidad_id');
    }

    public function destructionRecord()
    {
        return $this->belongsTo(BatchRecordDestruction::class, 'acta_destruccion_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'producto_id');
    }

    public function items()
    {
        return $this->hasMany(MaquilaItem::class, 'maquila_production_order_id');
    }

    public function deliveries()
    {
        return $this->hasManyThrough(MaquilaDelivery::class, MaquilaItem::class, 'maquila_production_order_id', 'maquila_item_id');
    }

    public function stageLogs()
    {
        return $this->hasMany(MaquilaOrderStageLog::class, 'maquila_production_order_id')->orderBy('id', 'asc');
    }

    /**
     * Scopes para separar el flujo articulado: Planeación -> Generación -> Control OPs
     */
    public function scopePlaneadas($query)
    {
        return $query->where('estado', 'PLANEADA');
    }

    public function scopePorGenerar($query)
    {
        return $query->where('estado', 'POR GENERAR');
    }

    public function scopeEnControlOp($query)
    {
        return $query->whereNotIn('estado', ['PLANEADA', 'POR GENERAR']);
    }

    protected static ?bool $stageLogsTableExists = null;

    /**
     * Verifica la existencia de la tabla `maquila_order_stage_logs` usando caché en memoria y Cache store
     * para evitar consultas repetitivas a `information_schema` en Supabase en cada guardado.
     */
    protected static function hasStageLogsTable(): bool
    {
        if (self::$stageLogsTableExists !== null) {
            return self::$stageLogsTableExists;
        }

        if (\Illuminate\Support\Facades\Cache::get('aurotrace_has_stage_logs_table_v1') === true) {
            self::$stageLogsTableExists = true;
            return true;
        }

        $exists = \Illuminate\Support\Facades\Schema::hasTable('maquila_order_stage_logs');
        if ($exists) {
            \Illuminate\Support\Facades\Cache::put('aurotrace_has_stage_logs_table_v1', true, 86400);
        }
        self::$stageLogsTableExists = $exists;

        return $exists;
    }

    protected static ?string $cachedVersion = null;

    /**
     * Versión lógica de caché para invalidación instantánea sin `Cache::tags`
     * (compatible con drivers `database` y `file` en Supabase / Vercel).
     */
    public static function cacheVersion(): string
    {
        if (self::$cachedVersion !== null) {
            return self::$cachedVersion;
        }

        try {
            $ver = \Illuminate\Support\Facades\Cache::get('aurotrace_mpo_cache_ver');
            if (!$ver) {
                $ver = '1';
                \Illuminate\Support\Facades\Cache::put('aurotrace_mpo_cache_ver', $ver, 86400 * 30);
            }
            self::$cachedVersion = (string) $ver;
        } catch (\Throwable $e) {
            self::$cachedVersion = '1';
        }

        return self::$cachedVersion;
    }

    /**
     * Invalida los cachés de KPIs y resúmenes ejecutivos al crear, actualizar o eliminar órdenes.
     */
    public static function flushDashboardCaches(): void
    {
        $newVer = (string) round(microtime(true) * 1000);
        self::$cachedVersion = $newVer;

        try {
            \Illuminate\Support\Facades\Cache::put('aurotrace_mpo_cache_ver', $newVer, 86400 * 30);
            \Illuminate\Support\Facades\Cache::forget('maquila_dashboard_kpis_v1');
        } catch (\Throwable $e) {
            // No interrumpir persistencia si el driver de caché falla
        }
    }

    protected static function booted()
    {
        static::saving(function ($order) {
            if (empty($order->fecha_destruccion_br) && !empty($order->fecha_vencimiento)) {
                $venc = trim($order->fecha_vencimiento);
                if (preg_match('/^(\d{4})-(\d{2})$/', $venc, $m)) {
                    $order->fecha_destruccion_br = ((int)$m[1] + 1) . '-' . $m[2];
                } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $venc, $m)) {
                    $order->fecha_destruccion_br = ((int)$m[1] + 1) . '-' . $m[2] . '-' . $m[3];
                } else {
                    try {
                        $order->fecha_destruccion_br = Carbon::parse($venc)->addYear()->format('Y-m');
                    } catch (\Throwable $e) {}
                }
            }
        });

        // Invalidar cachés ejecutivos tras cualquier cambio en órdenes
        static::saved(function ($order) {
            self::flushDashboardCaches();
            if ($order->wasChanged('posicion_archivo_fisico') || $order->wasRecentlyCreated) {
                try {
                    \Illuminate\Support\Facades\Cache::forget('aurotrace_archive_sync_v1');
                } catch (\Throwable $e) {}
            }
        });

        static::deleted(function () {
            self::flushDashboardCaches();
            try {
                \Illuminate\Support\Facades\Cache::forget('aurotrace_archive_sync_v1');
            } catch (\Throwable $e) {}
        });

        // Registrar etapa inicial al crear una nueva orden (Gantt multi-etapa solo para órdenes nuevas)
        static::created(function ($order) {
            try {
                if (self::hasStageLogsTable()) {
                    $stage = MaquilaOrderStageLog::canonicalStage($order->estado ?: 'OP CREADA');
                    $start = $order->fecha_planeacion
                        ? Carbon::parse($order->fecha_planeacion)->setTimeFrom(now())
                        : ($order->fecha_creacion ? Carbon::parse($order->fecha_creacion)->setTimeFrom(now()) : now());

                    MaquilaOrderStageLog::create([
                        'maquila_production_order_id' => $order->id,
                        'estado' => $stage,
                        'started_at' => $start,
                        'ended_at' => null,
                        'user_id' => \Illuminate\Support\Facades\Auth::id() ?? $order->usuario_creador_id,
                    ]);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('StageLog created error: ' . $e->getMessage());
            }
        });

        // Registrar transición de etapa solo si la orden ya participa en el Gantt (órdenes nuevas)
        static::updated(function ($order) {
            if (!$order->wasChanged('estado')) {
                return;
            }
            try {
                if (!self::hasStageLogsTable()) {
                    return;
                }
                $hasLogs = MaquilaOrderStageLog::where('maquila_production_order_id', $order->id)->exists();
                if (!$hasLogs) {
                    return; // Orden histórica: no se agrega al Gantt
                }

                $newStage = MaquilaOrderStageLog::canonicalStage($order->estado);
                $openLog = MaquilaOrderStageLog::where('maquila_production_order_id', $order->id)
                    ->whereNull('ended_at')
                    ->latest('id')
                    ->first();

                if ($openLog && $openLog->estado === $newStage) {
                    return;
                }

                // Determinar la fecha real de inicio de la nueva etapa según la fecha digitada por el usuario
                $stageDate = now();
                if ($newStage === 'PLANEADA' && !empty($order->fecha_planeacion)) {
                    $stageDate = Carbon::parse($order->fecha_planeacion)->startOfDay();
                } elseif ($newStage === 'OP CREADA' && !empty($order->fecha_creacion)) {
                    $stageDate = Carbon::parse($order->fecha_creacion)->startOfDay();
                } elseif ($newStage === 'OP EN PRODUCCION' && !empty($order->fecha_envio_maquila)) {
                    $stageDate = Carbon::parse($order->fecha_envio_maquila)->startOfDay();
                } elseif ($newStage === 'BR REVISION DT' && !empty($order->fecha_llegada_br)) {
                    $stageDate = Carbon::parse($order->fecha_llegada_br)->startOfDay();
                } elseif ($newStage === 'BR REVISION CALIDAD' && !empty($order->fecha_revision_dt)) {
                    $stageDate = Carbon::parse($order->fecha_revision_dt)->startOfDay();
                } elseif (in_array($newStage, ['BR CERRADO', 'BR ABIERTO'], true) && !empty($order->fecha_liberacion_br)) {
                    $stageDate = Carbon::parse($order->fecha_liberacion_br)->startOfDay();
                }

                if ($openLog) {
                    $closeAt = $stageDate->lt(Carbon::parse($openLog->started_at))
                        ? Carbon::parse($openLog->started_at)
                        : $stageDate;
                    $openLog->update(['ended_at' => $closeAt]);
                }

                MaquilaOrderStageLog::create([
                    'maquila_production_order_id' => $order->id,
                    'estado' => $newStage,
                    'started_at' => $stageDate,
                    'ended_at' => null,
                    'user_id' => \Illuminate\Support\Facades\Auth::id(),
                ]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('StageLog updated error: ' . $e->getMessage());
            }
        });
    }

    /**
     * Fecha de Destrucción del Batch Record: 1 año posterior a la fecha de vencimiento (Normativa ICA)
     */
    public function getFechaDestruccionBrAttribute($value): ?string
    {
        if (!empty($value)) {
            return $value;
        }

        if (empty($this->fecha_vencimiento)) {
            return null;
        }

        try {
            $venc = trim($this->fecha_vencimiento);
            if (preg_match('/^(\d{4})-(\d{2})$/', $venc, $m)) {
                return ((int)$m[1] + 1) . '-' . $m[2];
            }
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $venc, $m)) {
                return ((int)$m[1] + 1) . '-' . $m[2] . '-' . $m[3];
            }
            return Carbon::parse($venc)->addYear()->format('Y-m');
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getTotalProgramadoAttribute(): float
    {
        return (float) $this->items->sum('cantidad_programada');
    }

    public function getTotalRecibidoAttribute(): float
    {
        return (float) $this->items->reduce(function ($carry, $item) {
            return $carry + $item->cantidad_recibida_total;
        }, 0);
    }

    public function getSaldoTotalAttribute(): float
    {
        $base = $this->total_programado > 0 ? $this->total_programado : $this->tamano_lote;
        return max(0, round($base - $this->total_recibido, 3));
    }

    public function getPorcentajeAvanceGlobalAttribute(): float
    {
        $base = $this->total_programado > 0 ? $this->total_programado : $this->tamano_lote;
        if ($base <= 0) return 0.0;
        return round(($this->total_recibido / $base) * 100, 2);
    }

    public function getRendimientoCalculadoAttribute(): float
    {
        if (!is_null($this->rendimiento_real)) {
            return (float) $this->rendimiento_real;
        }

        $base = $this->total_programado > 0 ? $this->total_programado : $this->tamano_lote;
        if ($base <= 0) return 0.0;

        $fabricado = !is_null($this->total_producto_terminado_fabricado) && $this->total_producto_terminado_fabricado > 0
            ? $this->total_producto_terminado_fabricado
            : $this->total_recibido;

        return round(($fabricado / $base) * 100, 2);
    }

    public function getEstadoLabelAttribute(): string
    {
        $map = [
            'PLANEADA' => 'PLANEADA',
            'POR GENERAR' => 'POR GENERAR',
            'borrador' => 'OP CREADA',
            'OP CREADA' => 'OP CREADA',
            'enviada_a_maquila' => 'OP EN PRODUCCION',
            'en_proceso' => 'OP EN PRODUCCION',
            'OP EN PRODUCCION' => 'OP EN PRODUCCION',
            'entrega_parcial' => 'RECEPCIÓN PARCIAL',
            'OP TERMINADA - BR PENDIENTE' => 'OP TERMINADA - BR PENDIENTE',
            'completada_pendiente_liquidacion' => 'OP TERMINADA - BR PENDIENTE',
            'BR REVISION DT' => 'BR REVISION DT',
            'BR REVISION CALIDAD' => 'BR REVISION CALIDAD',
            'BR CERRADO' => 'BR CERRADO',
            'BR ABIERTO' => 'BR ABIERTO',
            'BR DESTRUIDO' => 'BR DESTRUIDO',
            'liquidada' => 'BR CERRADO',
            'cerrada_tecnicamente' => 'BR CERRADO',
            'anulada' => 'ANULADA',
        ];

        return $map[$this->estado] ?? strtoupper(str_replace('_', ' ', $this->estado));
    }

    public function getEstadoBadgeClassAttribute(): string
    {
        $st = $this->estado_label;
        if ($st === 'PLANEADA') {
            return 'bg-indigo-50 text-indigo-800 border-indigo-300';
        }
        if ($st === 'POR GENERAR') {
            return 'bg-sky-50 text-sky-800 border-sky-300';
        }
        if (str_contains($st, 'CREADA')) {
            return 'bg-slate-100 text-slate-800 border-slate-300';
        }
        if (str_contains($st, 'PRODUCCION')) {
            return 'bg-amber-50 text-amber-800 border-amber-300';
        }
        if (str_contains($st, 'PARCIAL')) {
            return 'bg-blue-50 text-blue-800 border-blue-300';
        }
        if (str_contains($st, 'PENDIENTE')) {
            return 'bg-purple-50 text-purple-800 border-purple-300';
        }
        if (str_contains($st, 'DT')) {
            return 'bg-indigo-50 text-indigo-800 border-indigo-300';
        }
        if (str_contains($st, 'CALIDAD')) {
            return 'bg-cyan-50 text-cyan-800 border-cyan-300';
        }
        if (str_contains($st, 'CERRADO')) {
            return 'bg-emerald-50 text-emerald-800 border-emerald-300';
        }
        if (str_contains($st, 'ABIERTO')) {
            return 'bg-red-50 text-red-800 border-red-300';
        }
        if (str_contains($st, 'DESTRUIDO')) {
            return 'bg-rose-50 text-rose-800 border-rose-300';
        }

        return 'bg-slate-100 text-slate-800 border-slate-300';
    }

    public function getPrioridadBadgeClassAttribute(): string
    {
        return match (strtoupper((string) $this->prioridad)) {
            'CRITICA', 'CRÍTICA', 'URGENTE' => 'bg-red-100 text-red-800 border-red-300',
            'ALTA' => 'bg-amber-100 text-amber-800 border-amber-300',
            'MEDIA' => 'bg-sky-100 text-sky-800 border-sky-300',
            'BAJA' => 'bg-slate-100 text-slate-700 border-slate-300',
            default => 'bg-slate-100 text-slate-700 border-slate-300',
        };
    }

    public function getLeadTimeDiasAttribute(): int
    {
        if (!$this->fecha_envio_maquila) {
            return 0;
        }
        $envio = Carbon::parse($this->fecha_envio_maquila);

        $latestFechaRecepcion = null;

        // Si las relaciones ya están cargadas en memoria (eager loading), evitar N+1 en BD
        if ($this->relationLoaded('items')) {
            $allDeliveriesLoaded = $this->items->every(fn ($item) => $item->relationLoaded('deliveries'));
            if ($allDeliveriesLoaded) {
                foreach ($this->items as $item) {
                    foreach ($item->deliveries as $delivery) {
                        if ($delivery->fecha_recepcion && ($latestFechaRecepcion === null || $delivery->fecha_recepcion > $latestFechaRecepcion)) {
                            $latestFechaRecepcion = $delivery->fecha_recepcion;
                        }
                    }
                }
            } else {
                $itemIds = $this->items->pluck('id')->all();
                if (!empty($itemIds)) {
                    $latestFechaRecepcion = MaquilaDelivery::whereIn('maquila_item_id', $itemIds)
                        ->max('fecha_recepcion');
                }
            }
        } else {
            $itemIds = $this->items()->pluck('id')->all();
            if (!empty($itemIds)) {
                $latestFechaRecepcion = MaquilaDelivery::whereIn('maquila_item_id', $itemIds)
                    ->max('fecha_recepcion');
            }
        }

        $fin = $latestFechaRecepcion ? Carbon::parse($latestFechaRecepcion) : Carbon::today();
        return (int) $envio->diffInDays($fin, false);
    }
}
