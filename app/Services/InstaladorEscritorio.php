<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/** El instalador de escritorio que el administrador subió al panel (disco privado «instaladores»). */
class InstaladorEscritorio
{
    /** El-Oferton-escritorio-vX.Y.Z.zip (app en línea, ligera) o El-Oferton-completo-vX.Y.Z.zip (modo local, con PHP). */
    public const PATRON = '/^El-Oferton-(?:escritorio|completo)-v(\d+\.\d+\.\d+)\.zip$/';

    private function disco()
    {
        return Storage::disk('instaladores');
    }

    /** Nombre del instalador más reciente, o null si no hay. */
    public function nombre(): ?string
    {
        return collect($this->disco()->files())
            ->filter(fn ($f) => preg_match(self::PATRON, $f))
            ->sortByDesc(fn ($f) => $this->disco()->lastModified($f))
            ->first();
    }

    public function version(?string $nombre = null): ?string
    {
        $nombre ??= $this->nombre();

        return $nombre && preg_match(self::PATRON, $nombre, $m) ? $m[1] : null;
    }

    public function ruta(?string $nombre = null): ?string
    {
        $nombre ??= $this->nombre();

        return $nombre && $this->disco()->exists($nombre) ? $this->disco()->path($nombre) : null;
    }

    /** SHA-256 del archivo (se guarda en caché mientras no cambie, porque el zip pesa decenas de MB). */
    public function sha256(?string $nombre = null): ?string
    {
        $ruta = $this->ruta($nombre);
        if (! $ruta) {
            return null;
        }

        return Cache::remember('instalador:sha:'.md5($ruta.filemtime($ruta).filesize($ruta)), 86400, fn () => strtoupper(hash_file('sha256', $ruta)));
    }
}
