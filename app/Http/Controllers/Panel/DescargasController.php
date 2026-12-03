<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Descarga del instalador de la aplicación de escritorio. Solo con sesión iniciada en el panel
 * (dueño o administrador pueden bajarlo; solo el administrador sube uno nuevo).
 * El archivo vive en el disco "instaladores" (en Railway: un Volume), nunca en una carpeta pública.
 */
class DescargasController extends Controller
{
    private const PATRON = '/^El-Oferton-completo-v\d+\.\d+\.\d+\.zip$/';

    private function disco()
    {
        return Storage::disk('instaladores');
    }

    /** Nombre del instalador más reciente, o null si no hay. */
    private function actual(): ?string
    {
        $archivos = collect($this->disco()->files())->filter(fn ($f) => preg_match(self::PATRON, $f))->values();

        return $archivos->sortByDesc(fn ($f) => $this->disco()->lastModified($f))->first();
    }

    public function index()
    {
        $nombre = $this->actual();

        return view('panel.descargas.index', [
            'instalador' => $nombre ? [
                'nombre' => $nombre,
                'version' => preg_match('/v(\d+\.\d+\.\d+)\.zip$/', $nombre, $m) ? $m[1] : '',
                'mb' => round($this->disco()->size($nombre) / 1048576, 1),
                'fecha' => \Carbon\Carbon::createFromTimestamp($this->disco()->lastModified($nombre)),
            ] : null,
        ]);
    }

    public function descargar()
    {
        $nombre = $this->actual();
        abort_unless($nombre, 404, 'Todavía no hay un instalador subido.');
        Log::info('Descarga del instalador de escritorio', ['usuario' => auth()->user()?->usuario, 'archivo' => $nombre]);

        return $this->disco()->download($nombre, $nombre, ['Cache-Control' => 'private, no-store']);
    }

    /**
     * Revisa que sea un zip con el lanzador. Si el servidor no tiene la extensión zip, se conforma con la firma
     * del archivo (PK) para no fallar: el instalador igual solo lo puede subir el administrador.
     */
    private function pareceInstalador(string $ruta): bool
    {
        if (! class_exists(ZipArchive::class)) {
            return file_get_contents($ruta, false, null, 0, 4) === "PK\x03\x04";
        }
        $zip = new ZipArchive;
        $ok = $zip->open($ruta) === true
            && ($zip->locateName('escritorio/El-Oferton.bat') !== false || $zip->locateName('escritorio\El-Oferton.bat') !== false);
        $zip->close();

        return $ok;
    }

    public function subir(Request $request)
    {
        $request->validate([
            'instalador' => ['required', 'file', 'max:307200'],     // 300 MB
        ], ['instalador.max' => 'El archivo pesa más de 300 MB.']);

        $archivo = $request->file('instalador');
        $nombre = $archivo->getClientOriginalName();
        if (! preg_match(self::PATRON, $nombre)) {
            return back()->with('error', 'El archivo debe llamarse como El-Oferton-completo-v1.0.0.zip (el que genera Construir-paquete.bat).');
        }

        // Debe ser un zip de verdad y traer el lanzador, para no publicar un archivo equivocado.
        if (! $this->pareceInstalador($archivo->getRealPath())) {
            return back()->with('error', 'El archivo no parece ser el instalador completo de El Ofertón (falta escritorio/El-Oferton.bat).');
        }

        foreach ($this->disco()->files() as $viejo) {
            if (preg_match(self::PATRON, $viejo)) {
                $this->disco()->delete($viejo);
            }
        }
        $this->disco()->putFileAs('', $archivo, $nombre);
        Log::info('Instalador de escritorio subido', ['usuario' => auth()->user()?->usuario, 'archivo' => $nombre]);

        return back()->with('ok', "Instalador {$nombre} subido. Ya se puede descargar desde esta página.");
    }
}
