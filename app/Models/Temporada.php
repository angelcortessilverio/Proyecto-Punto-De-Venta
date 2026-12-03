<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Temporada extends Modelo
{
    protected $table = 'temporadas';
    protected $casts = ['inicia' => 'date', 'termina' => 'date', 'repetir_anual' => 'boolean'];

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }

    public function modelos(): HasMany
    {
        return $this->hasMany(ModeloEspecial::class);
    }

    /** ¿Está dentro de sus fechas hoy? (si se repite, solo importan día y mes; acepta cruzar de año, ej. 26 dic – 6 ene) */
    public function enFechas(?Carbon $dia = null): bool
    {
        $dia = ($dia ?? now())->copy()->startOfDay();

        if (! $this->repetir_anual) {
            return $dia->between($this->inicia, $this->termina);
        }

        $hoy = (int) $dia->format('md');
        $ini = (int) $this->inicia->format('md');
        $fin = (int) $this->termina->format('md');

        return $ini <= $fin ? ($hoy >= $ini && $hoy <= $fin) : ($hoy >= $ini || $hoy <= $fin);
    }

    /** Visible en la tienda: por fechas, o forzada a mano. */
    public function getVisibleAttribute(): bool
    {
        return match ($this->modo) {
            'mostrar' => true,
            'ocultar' => false,
            default => $this->enFechas(),
        };
    }

    public function getTituloAttribute(): string
    {
        return trim(($this->emoji ? $this->emoji.' ' : '').$this->nombre);
    }

    /** Fechas en texto: "1 feb – 14 feb (cada año)". */
    public function getRangoAttribute(): string
    {
        $f = fn (Carbon $d) => $d->translatedFormat($this->repetir_anual ? 'j M' : 'j M Y');

        return $f($this->inicia).' – '.$f($this->termina).($this->repetir_anual ? ' (cada año)' : '');
    }

    /** Ids de temporadas visibles hoy (pocas filas: se calcula en PHP). */
    public static function idsVisibles(): Collection
    {
        return static::all()->filter->visible->pluck('id')->values();
    }

    /** Ids de temporadas ocultas hoy. */
    public static function idsOcultas(): Collection
    {
        return static::all()->reject->visible->pluck('id')->values();
    }
}
