<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Venta extends Modelo
{
    use \App\Models\Concerns\PorSucursal, \App\Models\Concerns\ConUuid;

    protected $table = 'ventas';
    protected $casts = [
        'fecha' => 'datetime',
        'total' => 'decimal:2',
        'recibido' => 'decimal:2',
        'cambio' => 'decimal:2',
    ];

    public function corte(): BelongsTo
    {
        return $this->belongsTo(CorteCaja::class, 'corte_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(VentaDetalle::class);
    }
}
