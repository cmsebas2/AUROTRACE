<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaquilaOrderStageLog extends Model
{
    protected $table = 'maquila_order_stage_logs';

    protected $fillable = [
        'maquila_production_order_id',
        'estado',
        'started_at',
        'ended_at',
        'user_id',
        'notas',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(MaquilaProductionOrder::class, 'maquila_production_order_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Normaliza cualquier estado crudo a su código de etapa canónico para el Gantt.
     */
    public static function canonicalStage(?string $estado): string
    {
        $raw = trim((string) $estado);
        $map = [
            'PLANEADA' => 'PLANEADA',
            'POR GENERAR' => 'POR GENERAR',
            'borrador' => 'OP CREADA',
            'OP CREADA' => 'OP CREADA',
            'enviada_a_maquila' => 'OP EN PRODUCCION',
            'en_proceso' => 'OP EN PRODUCCION',
            'OP EN PRODUCCION' => 'OP EN PRODUCCION',
            'entrega_parcial' => 'OP EN PRODUCCION',
            'OP TERMINADA - BR PENDIENTE' => 'OP TERMINADA - BR PENDIENTE',
            'completada_pendiente_liquidacion' => 'OP TERMINADA - BR PENDIENTE',
            'BR REVISION DT' => 'BR REVISION DT',
            'BR REVISION CALIDAD' => 'BR REVISION CALIDAD',
            'BR CERRADO' => 'BR CERRADO',
            'liquidada' => 'BR CERRADO',
            'cerrada_tecnicamente' => 'BR CERRADO',
            'BR ABIERTO' => 'BR ABIERTO',
            'BR DESTRUIDO' => 'BR DESTRUIDO',
            'anulada' => 'ANULADA',
        ];

        return $map[$raw] ?? strtoupper(str_replace('_', ' ', $raw));
    }

    /**
     * Paleta y metadatos oficiales de cada etapa para el Diagrama de Gantt y filtros.
     */
    public static function stageDefinitions(): array
    {
        return [
            'PLANEADA' => [
                'label' => 'Planeada',
                'short' => 'Plan.',
                'color' => '#6366F1', // Indigo
                'bg' => 'bg-indigo-500',
                'badge' => 'bg-indigo-50 text-indigo-800 border-indigo-300',
            ],
            'POR GENERAR' => [
                'label' => 'En Generación',
                'short' => 'Gener.',
                'color' => '#0EA5E9', // Sky
                'bg' => 'bg-sky-500',
                'badge' => 'bg-sky-50 text-sky-800 border-sky-300',
            ],
            'OP CREADA' => [
                'label' => 'OP Creada',
                'short' => 'OP Creada',
                'color' => '#64748B', // Slate
                'bg' => 'bg-slate-500',
                'badge' => 'bg-slate-100 text-slate-800 border-slate-300',
            ],
            'OP EN PRODUCCION' => [
                'label' => 'En Producción',
                'short' => 'Prod.',
                'color' => '#F59E0B', // Amber
                'bg' => 'bg-amber-500',
                'badge' => 'bg-amber-50 text-amber-800 border-amber-300',
            ],
            'OP TERMINADA - BR PENDIENTE' => [
                'label' => 'BR Pendiente',
                'short' => 'BR Pend.',
                'color' => '#A855F7', // Purple
                'bg' => 'bg-purple-500',
                'badge' => 'bg-purple-50 text-purple-800 border-purple-300',
            ],
            'BR REVISION DT' => [
                'label' => 'BR Revisión DT',
                'short' => 'Rev. DT',
                'color' => '#3B82F6', // Blue
                'bg' => 'bg-blue-500',
                'badge' => 'bg-blue-50 text-blue-800 border-blue-300',
            ],
            'BR REVISION CALIDAD' => [
                'label' => 'BR Revisión QA',
                'short' => 'Rev. QA',
                'color' => '#06B6D4', // Cyan
                'bg' => 'bg-cyan-500',
                'badge' => 'bg-cyan-50 text-cyan-800 border-cyan-300',
            ],
            'BR CERRADO' => [
                'label' => 'BR Cerrado',
                'short' => 'Cerrado',
                'color' => '#10B981', // Emerald
                'bg' => 'bg-emerald-500',
                'badge' => 'bg-emerald-50 text-emerald-800 border-emerald-300',
            ],
            'BR ABIERTO' => [
                'label' => 'BR Abierto',
                'short' => 'Abierto',
                'color' => '#EF4444', // Red
                'bg' => 'bg-red-500',
                'badge' => 'bg-red-50 text-red-800 border-red-300',
            ],
            'BR DESTRUIDO' => [
                'label' => 'BR Destruido',
                'short' => 'Destruido',
                'color' => '#F43F5E', // Rose
                'bg' => 'bg-rose-500',
                'badge' => 'bg-rose-50 text-rose-800 border-rose-300',
            ],
        ];
    }
}
