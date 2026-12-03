<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Fotos subidas (productos, banners, logo, referencias de pedidos especiales). Los nombres de archivo son únicos
 * (los genera Laravel), así que no hay conflictos: lo que falta de un lado se copia desde el otro y nada se borra ni se pisa.
 */
class SincronizacionArchivos
{
    public const EXTENSIONES = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    public const MAX_KB = 6144;

    private function disco()
    {
        return Storage::disk('publico');
    }

    /** @return array<string,int> ruta => tamaño en bytes */
    public function listar(): array
    {
        $lista = [];
        foreach ($this->disco()->allFiles() as $ruta) {
            if (in_array(strtolower(pathinfo($ruta, PATHINFO_EXTENSION)), self::EXTENSIONES, true)) {
                $lista[$ruta] = $this->disco()->size($ruta);
            }
        }

        return $lista;
    }

    /** Solo rutas relativas simples y con extensión de imagen: nada de "..", rutas absolutas ni scripts. */
    public static function rutaValida(string $ruta): bool
    {
        return (bool) preg_match('#^[A-Za-z0-9_\-]+(/[A-Za-z0-9_\-]+)*/[A-Za-z0-9_\-]+\.(jpg|jpeg|png|gif|webp)$#i', $ruta);
    }

    public function guardar(string $ruta, UploadedFile $archivo): void
    {
        if (! self::rutaValida($ruta)) {
            throw new InvalidArgumentException('Ruta de archivo no permitida.');
        }
        if ($this->disco()->exists($ruta)) {
            return;                                        // ya estaba: no se pisa
        }
        $this->disco()->putFileAs(dirname($ruta), $archivo, basename($ruta));
    }

    public function ruta(string $ruta): ?string
    {
        return self::rutaValida($ruta) && $this->disco()->exists($ruta) ? $this->disco()->path($ruta) : null;
    }
}
