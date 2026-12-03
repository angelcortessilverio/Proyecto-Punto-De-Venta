<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PedidoDetalle extends Model
{
    use \App\Models\Concerns\ConUuid;

    protected $table = 'pedido_detalles';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = [
        'cantidad' => 'decimal:3',
        'cantidad_surtida' => 'decimal:3',
        'precio_unitario' => 'decimal:2',
        'subtotal' => 'decimal:2',
    ];

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function articulo(): BelongsTo
    {
        return $this->belongsTo(Articulo::class);
    }
}
