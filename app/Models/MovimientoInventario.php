<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kardex: no se edita ni se borra, solo se agregan movimientos. */
class MovimientoInventario extends Model
{
    use \App\Models\Concerns\PorSucursal, \App\Models\Concerns\ConUuid;

    protected $table = 'movimientos_inventario';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = [
        'cantidad' => 'decimal:3',
        'stock_resultante' => 'decimal:3',
        'costo_unitario' => 'decimal:2',
        'fecha' => 'datetime',
    ];

    public function articulo(): BelongsTo
    {
        return $this->belongsTo(Articulo::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }
}
