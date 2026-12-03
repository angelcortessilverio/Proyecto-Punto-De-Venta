<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudCorte extends Model
{
    use Auditable;

    const PENDIENTE = 'pendiente';
    const AUTORIZADA = 'autorizada';
    const RECHAZADA = 'rechazada';
    const RETIRADA = 'retirada';

    protected $table = 'solicitudes_corte';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = [
        'efectivo_contado' => 'decimal:2',
        'efectivo_esperado' => 'decimal:2',
        'resuelto_en' => 'datetime',
        'creado_en' => 'datetime',
    ];

    public function usaColumnasAuditoria(): bool
    {
        return false;
    }

    public function corte(): BelongsTo
    {
        return $this->belongsTo(CorteCaja::class, 'corte_id');
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'solicitado_por');
    }

    public function resolutor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'resuelto_por');
    }

    public function getDiferenciaAttribute(): float
    {
        return round((float) $this->efectivo_contado - (float) $this->efectivo_esperado, 2);
    }
}
