<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pedido extends Modelo
{
    use \App\Models\Concerns\PorSucursal, \App\Models\Concerns\ConUuid;

    const PENDIENTE = 'pendiente';
    const SURTIENDO = 'surtiendo';
    const LISTO = 'listo';
    const ENTREGADO = 'entregado';
    const VENCIDO = 'vencido';
    const CANCELADO = 'cancelado';

    /** Horas que dura apartado el stock de un pedido. */
    const HORAS_APARTADO = 24;

    protected $table = 'pedidos';
    protected $casts = [
        'apartado_en' => 'datetime',
        'vence_en' => 'datetime',
        'total' => 'decimal:2',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function surtidor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'surtido_por');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(PedidoDetalle::class);
    }

    public function historial(): HasMany
    {
        return $this->hasMany(PedidoEstado::class)->orderBy('fecha');
    }

    public function venta(): HasOne
    {
        return $this->hasOne(Venta::class);
    }
}
