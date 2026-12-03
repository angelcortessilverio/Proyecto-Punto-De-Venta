<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PedidoEspecial extends Modelo
{
    use \App\Models\Concerns\PorSucursal, \App\Models\Concerns\ConUuid;

    const SOLICITADO = 'solicitado';
    const COTIZADO = 'cotizado';
    const ACEPTADO = 'aceptado';           // aceptó la cotización, falta anticipo
    const EN_PREPARACION = 'en_preparacion';
    const LISTO = 'listo';
    const ENTREGADO = 'entregado';
    const RECHAZADO = 'rechazado';         // el cliente no aceptó la cotización
    const CANCELADO = 'cancelado';

    const ESTADOS = [
        self::SOLICITADO => ['Solicitado', 'bg-amber-100 text-amber-800'],
        self::COTIZADO => ['Cotizado', 'bg-sky-100 text-sky-800'],
        self::ACEPTADO => ['Esperando anticipo', 'bg-violet-100 text-violet-800'],
        self::EN_PREPARACION => ['En preparación', 'bg-blue-100 text-blue-800'],
        self::LISTO => ['Listo para entregar', 'bg-green-100 text-green-800'],
        self::ENTREGADO => ['Entregado', 'bg-stone-200 text-stone-700'],
        self::RECHAZADO => ['Rechazado', 'bg-stone-100 text-stone-500'],
        self::CANCELADO => ['Cancelado', 'bg-stone-100 text-stone-500'],
    ];

    /** Días mínimos de anticipación para pedir (la tienda puede aceptar menos al cotizar). */
    const DIAS_MINIMOS = 3;

    protected $table = 'pedidos_especiales';
    protected $casts = [
        'fecha_entrega' => 'datetime',
        'cotizado_en' => 'datetime',
        'precio_total' => 'decimal:2',
        'anticipo_requerido' => 'decimal:2',
        'pagado' => 'decimal:2',
    ];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function temporada(): BelongsTo
    {
        return $this->belongsTo(Temporada::class);
    }

    public function modelo(): BelongsTo
    {
        return $this->belongsTo(ModeloEspecial::class, 'modelo_id');
    }

    public function cotizador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'cotizado_por');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(PagoEspecial::class)->orderBy('id');
    }

    public function getNombreContactoAttribute(): string
    {
        return $this->cliente?->nombre ?? $this->contacto_nombre ?? '—';
    }

    public function getTelefonoContactoAttribute(): ?string
    {
        return $this->cliente?->telefono ?? $this->contacto_telefono;
    }

    public function getSaldoAttribute(): float
    {
        return max(0, round((float) $this->precio_total - (float) $this->pagado, 2));
    }

    public function getFaltaAnticipoAttribute(): float
    {
        return max(0, round((float) $this->anticipo_requerido - (float) $this->pagado, 2));
    }

    public function getEtiquetaEstadoAttribute(): array
    {
        return self::ESTADOS[$this->estado] ?? [$this->estado, 'bg-stone-100'];
    }

    public function activo(): bool
    {
        return in_array($this->estado, [self::SOLICITADO, self::COTIZADO, self::ACEPTADO, self::EN_PREPARACION, self::LISTO], true);
    }
}
