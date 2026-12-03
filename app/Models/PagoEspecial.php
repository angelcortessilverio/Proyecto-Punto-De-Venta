<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PagoEspecial extends Model
{
    use Auditable, \App\Models\Concerns\PorSucursal, \App\Models\Concerns\ConUuid;

    const TIPOS = ['anticipo' => 'Anticipo', 'liquidacion' => 'Liquidación', 'devolucion' => 'Devolución'];

    protected $table = 'pagos_especiales';
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['monto' => 'decimal:2', 'recibido' => 'decimal:2', 'cambio' => 'decimal:2', 'fecha' => 'datetime'];

    public function usaColumnasAuditoria(): bool
    {
        return false;
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(PedidoEspecial::class, 'pedido_especial_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function corte(): BelongsTo
    {
        return $this->belongsTo(CorteCaja::class, 'corte_id');
    }
}
