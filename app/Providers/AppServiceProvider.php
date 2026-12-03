<?php

namespace App\Providers;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // PC de escritorio: cualquier cambio en lo que se sincroniza marca «cambios pendientes» (ver VigilanteSincronizacion).
        \Illuminate\Support\Facades\DB::listen(fn ($q) => \App\Services\VigilanteSincronizacion::alConsultar($q->sql));

        // Avisos en tiempo real (sockets) cuando cambian pedidos, mensajes o la caja.
        $tr = \App\Support\TiempoReal::class;
        \App\Models\Pedido::saved(function ($p) use ($tr) {
            $tr::panel('pedidos', ['folio' => $p->folio, 'estado' => $p->estado]);
            $tr::cliente($p->cliente_id, 'pedido', ['folio' => $p->folio, 'estado' => $p->estado]);
        });
        \App\Models\PedidoEspecial::saved(function ($p) use ($tr) {
            $tr::panel('especiales', ['folio' => $p->folio, 'estado' => $p->estado]);
            $tr::cliente($p->cliente_id, 'especial', ['folio' => $p->folio, 'estado' => $p->estado]);
        });
        \App\Models\Mensaje::created(function ($m) use ($tr) {
            $m->usuario_id === null
                ? $tr::panel('chat', ['conversacion' => $m->conversacion_id])
                : $tr::cliente($m->conversacion->cliente_id, 'chat');
        });
        \App\Models\SolicitudCorte::saved(fn () => $tr::panel('caja'));

        // Datos comunes de la tienda: configuración del sitio, categorías y carrito.
        \Illuminate\Support\Facades\View::composer('layouts.tienda', function ($view) {
            $config = \App\Models\ConfiguracionSitio::pluck('valor', 'clave');
            $view->with([
                'sitio' => $config,
                'categoriasMenu' => \App\Models\Categoria::whereNull('padre_id')->where('activo', true)
                    ->with(['subcategorias' => fn ($q) => $q->where('activo', true)->orderBy('nombre')])->orderBy('nombre')->get(),
                'piezasCarrito' => app(\App\Services\Carrito::class)->piezas(),
                'temporadasMenu' => \App\Models\Temporada::whereIn('id', \App\Models\Temporada::idsVisibles())->get(),
            ]);
        });

        // Columnas de auditoría: quién y cuándo creó / modificó el registro.
        Blueprint::macro('auditoria', function () {
            /** @var Blueprint $this */
            $this->foreignId('creado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $this->foreignId('modificado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $this->timestamp('creado_en')->nullable()->useCurrent();
            $this->timestamp('modificado_en')->nullable()->useCurrent()->useCurrentOnUpdate();
        });
    }
}
