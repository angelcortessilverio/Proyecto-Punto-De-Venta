<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CorteCaja extends Model
{
    use Auditable, \App\Models\Concerns\PorSucursal, \App\Models\Concerns\ConUuid;

    protected $table = 'cortes_caja';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = [
        'abierto_en' => 'datetime',
        'cerrado_en' => 'datetime',
        'fondo_inicial' => 'decimal:2',
        'efectivo_esperado' => 'decimal:2',
        'efectivo_contado' => 'decimal:2',
        'diferencia' => 'decimal:2',
    ];

    public function usaColumnasAuditoria(): bool
    {
        return false;
    }

    public function abiertoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'abierto_por');
    }

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'cerrado_por');
    }

    public function autorizadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'autorizado_por');
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class, 'corte_id');
    }
}
