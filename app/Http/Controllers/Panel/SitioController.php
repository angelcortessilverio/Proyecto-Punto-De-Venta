<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Bitacora;
use App\Models\ConfiguracionSitio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Personalización de la tienda y consulta de bitácora (solo administrador). */
class SitioController extends Controller
{
    const TEXTOS = ['nombre_tienda' => 'Nombre del negocio (tienda, panel y tickets)', 'telefono' => 'Teléfono', 'direccion' => 'Dirección', 'horario' => 'Horario'];
    const COLORES = ['color_primario' => 'Color principal', 'color_secundario' => 'Color de acento'];
    /** Ancho del papel de la impresora de tickets (mm). */
    const ANCHOS_TICKET = ['58' => '58 mm (angosta, la de la impresora POS-58)', '80' => '80 mm (ancha)'];

    public function edit()
    {
        return view('panel.sitio.edit', [
            'config' => ConfiguracionSitio::pluck('valor', 'clave'),
            'banners' => Banner::with('producto')->orderBy('orden')->get(),
            'productos' => \App\Models\Producto::where('activo', true)->where('visible_tienda', true)->orderBy('nombre')->get(['id', 'nombre']),
            'textos' => self::TEXTOS,
            'colores' => self::COLORES,
            'anchosTicket' => self::ANCHOS_TICKET,
        ]);
    }

    public function update(Request $request)
    {
        $reglas = ['logo' => ['nullable', 'image', 'max:2048'], 'quitar_logo' => ['nullable', 'boolean']];
        foreach (self::TEXTOS as $k => $_) {
            $reglas[$k] = [$k === 'nombre_tienda' ? 'required' : 'nullable', 'string', 'max:200'];
        }
        foreach (self::COLORES as $k => $_) {
            $reglas[$k] = ['required', 'regex:/^#[0-9a-fA-F]{6}$/'];
        }
        $reglas['ancho_ticket'] = ['nullable', \Illuminate\Validation\Rule::in(array_keys(self::ANCHOS_TICKET))];
        $datos = $request->validate($reglas);
        $this->guardar('ancho_ticket', $datos['ancho_ticket'] ?? '58', 'texto');

        foreach (self::TEXTOS + self::COLORES as $k => $_) {
            $this->guardar($k, $datos[$k] ?? null, isset(self::COLORES[$k]) ? 'color' : 'texto');
        }

        $logoActual = ConfiguracionSitio::valor('logo');
        if ($request->hasFile('logo') || $request->boolean('quitar_logo')) {
            if ($logoActual) {
                Storage::disk('publico')->delete($logoActual);
            }
            $this->guardar('logo', $request->hasFile('logo') ? $request->file('logo')->store('sitio', 'publico') : null, 'imagen');
        }

        return back()->with('ok', 'Cambios guardados. Ya se ven en la tienda.');
    }

    public function bannerStore(Request $request)
    {
        $datos = $request->validate([
            'imagen' => ['required', 'image', 'max:4096'],
            'titulo' => ['nullable', 'string', 'max:150'],
            'producto_id' => ['nullable', 'exists:productos,id'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
        $datos['imagen'] = $request->file('imagen')->store('banners', 'publico');
        $datos['orden'] = $datos['orden'] ?? (Banner::max('orden') + 1);
        Banner::create($datos + ['activo' => true]);

        return back()->with('ok', 'Banner agregado.');
    }

    public function bannerUpdate(Request $request, Banner $banner)
    {
        $datos = $request->validate([
            'titulo' => ['nullable', 'string', 'max:150'],
            'producto_id' => ['nullable', 'exists:productos,id'],
            'orden' => ['required', 'integer', 'min:0', 'max:999'],
        ]);
        $banner->update($datos + ['activo' => $request->boolean('activo')]);

        return back()->with('ok', 'Banner actualizado.');
    }

    public function bannerDestroy(Banner $banner)
    {
        Storage::disk('publico')->delete($banner->imagen);
        $banner->delete();

        return back()->with('ok', 'Banner borrado.');
    }

    public function bitacora(Request $request)
    {
        $registros = Bitacora::with('usuario')
            ->when($request->filled('tabla'), fn ($q) => $q->where('tabla', $request->query('tabla')))
            ->when($request->filled('usuario'), fn ($q) => $q->where('usuario_id', $request->query('usuario')))
            ->when($request->filled('fecha'), fn ($q) => $q->whereDate('fecha', $request->query('fecha')))
            ->latest('id')->paginate(50)->withQueryString();

        return view('panel.sitio.bitacora', [
            'registros' => $registros,
            'tablas' => Bitacora::distinct()->orderBy('tabla')->pluck('tabla'),
            'usuarios' => \App\Models\Usuario::orderBy('nombre')->get(['id', 'nombre']),
        ]);
    }

    private function guardar(string $clave, ?string $valor, string $tipo): void
    {
        $c = ConfiguracionSitio::firstOrNew(['clave' => $clave]);
        $c->fill(['valor' => $valor, 'tipo' => $tipo])->save();
    }
}
