<?php

use App\Http\Controllers\Panel\ArticuloController;
use App\Http\Controllers\Panel\AuthController;
use App\Http\Controllers\Panel\CajaController;
use App\Http\Controllers\Panel\VentaController;
use App\Http\Controllers\Panel\CategoriaController;
use App\Http\Controllers\Panel\EntradaController;
use App\Http\Controllers\Panel\EtiquetaController;
use App\Http\Controllers\Panel\InicioController;
use App\Http\Controllers\Panel\InventarioController;
use App\Http\Controllers\Panel\MayoreoController;
use App\Http\Controllers\Panel\EspecialController as PanelEspecialController;
use App\Http\Controllers\Panel\MarcaController;
use App\Http\Controllers\Panel\OpcionesController;
use App\Http\Controllers\Panel\PromocionController;
use App\Http\Controllers\Panel\TemporadaController;
use App\Http\Controllers\Tienda\EspecialController as TiendaEspecialController;
use App\Http\Controllers\Panel\ReporteController;
use App\Http\Controllers\Panel\DescargasController;
use App\Http\Controllers\Panel\SincronizacionController;
use App\Http\Controllers\Panel\SitioController;
use App\Http\Controllers\Panel\UnidadMedidaController;
use App\Http\Controllers\Panel\UsuarioController;
use App\Http\Controllers\Panel\PedidoController as PanelPedidoController;
use App\Http\Controllers\Panel\ProductoController;
use App\Http\Controllers\Tienda\AuthController as TiendaAuthController;
use App\Http\Controllers\Tienda\CarritoController;
use App\Http\Controllers\Panel\ChatController as PanelChatController;
use App\Http\Controllers\Tienda\CatalogoController;
use App\Http\Controllers\Tienda\ChatController as TiendaChatController;
use App\Http\Controllers\Tienda\ContrasenaController;
use App\Http\Controllers\Tienda\PedidoController as TiendaPedidoController;
use App\Http\Middleware\InactividadPanel;
use Illuminate\Support\Facades\Route;

/*
| Tienda en línea (clientes).
*/
Route::name('tienda.')->group(function () {
    Route::get('/', [CatalogoController::class, 'inicio'])->name('inicio');
    Route::get('carrito', [CarritoController::class, 'index'])->name('carrito');
    Route::post('carrito', [CarritoController::class, 'agregar'])->name('carrito.agregar');
    Route::put('carrito', [CarritoController::class, 'actualizar'])->name('carrito.actualizar');
    Route::delete('carrito/{articulo}', [CarritoController::class, 'quitar'])->name('carrito.quitar');

    Route::middleware('guest:cliente')->group(function () {
        Route::get('entrar', [TiendaAuthController::class, 'loginForm'])->name('login');
        Route::post('entrar', [TiendaAuthController::class, 'login'])->middleware('throttle:10,1');
        Route::get('registro', [TiendaAuthController::class, 'registroForm'])->name('registro');
        Route::post('registro', [TiendaAuthController::class, 'registro'])->middleware('throttle:10,1');
        Route::get('olvide-contrasena', [ContrasenaController::class, 'pedir'])->name('password.request');
        Route::post('olvide-contrasena', [ContrasenaController::class, 'enviar'])->middleware('throttle:5,1')->name('password.email');
        Route::get('restablecer/{token}', [ContrasenaController::class, 'form'])->name('password.reset');
        Route::post('restablecer', [ContrasenaController::class, 'guardar'])->middleware('throttle:10,1')->name('password.update');
    });

    Route::middleware('auth:cliente')->group(function () {
        Route::post('salir', [TiendaAuthController::class, 'logout'])->name('logout');
        Route::post('carrito/confirmar', [CarritoController::class, 'confirmar'])->name('carrito.confirmar');
        Route::get('mis-pedidos', [TiendaPedidoController::class, 'index'])->name('pedidos');
        Route::get('mis-pedidos/{pedido}', [TiendaPedidoController::class, 'show'])->name('pedidos.show');
        Route::post('mis-pedidos/{pedido}/cancelar', [TiendaPedidoController::class, 'cancelar'])->name('pedidos.cancelar');
        Route::post('mis-pedidos/{pedido}/reactivar', [TiendaPedidoController::class, 'reactivar'])->name('pedidos.reactivar');
        Route::get('pedido-especial', [TiendaEspecialController::class, 'nuevo'])->name('especiales.nuevo');
        Route::post('pedido-especial', [TiendaEspecialController::class, 'store'])->middleware('throttle:10,1')->name('especiales.store');
        Route::get('pedido-especial/{especial}', [TiendaEspecialController::class, 'show'])->name('especiales.show');
        Route::post('pedido-especial/{especial}/responder', [TiendaEspecialController::class, 'responder'])->name('especiales.responder');
        Route::get('chat', [TiendaChatController::class, 'mensajes'])->name('chat');
        Route::post('chat', [TiendaChatController::class, 'enviar'])->middleware('throttle:20,1')->name('chat.enviar');
    });
});

/*
| Panel de empleados. Niveles: 1 empleado, 2 encargado, 3 dueño, 4 administrador.
*/
Route::prefix('panel')->name('panel.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [AuthController::class, 'form'])->name('login');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    });

    Route::middleware(['auth', InactividadPanel::class])->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', InicioController::class)->name('inicio');

        // Entrada de mercancía escaneando: cualquier empleado.
        Route::get('inventario/entrada', [EntradaController::class, 'index'])->name('entrada');
        Route::post('inventario/buscar', [EntradaController::class, 'buscar'])->name('entrada.buscar');
        Route::post('inventario/entrada', [EntradaController::class, 'store'])->name('entrada.store');

        // Caja y venta en mostrador: cualquier empleado.
        Route::get('caja', [CajaController::class, 'index'])->name('caja');
        Route::post('caja/abrir', [CajaController::class, 'abrir'])->name('caja.abrir');
        Route::post('caja/cerrar', [CajaController::class, 'cerrar'])->name('caja.cerrar');
        Route::post('caja/solicitar', [CajaController::class, 'solicitar'])->name('caja.solicitar');
        Route::post('caja/solicitudes/{solicitud}/retirar', [CajaController::class, 'retirar'])->name('caja.retirar');
        Route::get('venta', [VentaController::class, 'mostrador'])->name('venta');
        Route::get('venta/buscar', [VentaController::class, 'buscar'])->name('venta.buscar');
        Route::post('ventas', [VentaController::class, 'store'])->name('ventas.store');
        Route::get('ventas', [VentaController::class, 'index'])->name('ventas.index');
        Route::get('ventas/{venta}/ticket', [VentaController::class, 'ticket'])->name('ventas.ticket');
        Route::view('ticket-prueba', 'panel.ventas.ticket_prueba')->name('ticket.prueba');
        // Corte: lo ve el encargado o superior, o quien abrió/cerró esa caja (el empleado que hace el corte).
        Route::get('caja/cortes/{corte}', [CajaController::class, 'corte'])->name('caja.corte');
        Route::get('caja/cortes/{corte}/ticket', [CajaController::class, 'ticket'])->name('caja.corte.ticket');
        Route::get('ventas/{venta}/detalle',[VentaController::class, 'detalle'])->name('ventas.detalle');

        // Pedidos de la tienda: surtir, cobrar, cancelar.
        Route::get('pedidos', [PanelPedidoController::class, 'index'])->name('pedidos.index');
        Route::get('pedidos/{pedido}', [PanelPedidoController::class, 'show'])->name('pedidos.show');
        Route::post('pedidos/{pedido}/surtir', [PanelPedidoController::class, 'surtir'])->name('pedidos.surtir');
        Route::post('pedidos/{pedido}/listo', [PanelPedidoController::class, 'listo'])->name('pedidos.listo');
        Route::post('pedidos/{pedido}/cobrar', [PanelPedidoController::class, 'cobrar'])->name('pedidos.cobrar');
        Route::post('pedidos/{pedido}/cancelar', [PanelPedidoController::class, 'cancelar'])->name('pedidos.cancelar');

        // Inventario: desempacar y ajustes (empleado escaneando; dueño también manual).
        Route::get('inventario/ajustes', [InventarioController::class, 'ajustes'])->name('inventario.ajustes');
        Route::get('inventario/articulo', [InventarioController::class, 'buscar'])->name('inventario.buscar');
        Route::post('inventario/ajustes', [InventarioController::class, 'aplicar'])->name('inventario.aplicar');

        // Pedidos especiales (chocolates de temporada, dulceros…).
        Route::get('especiales', [PanelEspecialController::class, 'index'])->name('especiales.index');
        Route::get('especiales/nuevo', [PanelEspecialController::class, 'create'])->name('especiales.create');
        Route::post('especiales', [PanelEspecialController::class, 'store'])->name('especiales.store');
        Route::get('especiales/{especial}', [PanelEspecialController::class, 'show'])->name('especiales.show');
        Route::post('especiales/{especial}/cotizar', [PanelEspecialController::class, 'cotizar'])->name('especiales.cotizar');
        Route::post('especiales/{especial}/responder', [PanelEspecialController::class, 'responder'])->name('especiales.responder');
        Route::post('especiales/{especial}/pagar', [PanelEspecialController::class, 'pagar'])->name('especiales.pagar');
        Route::post('especiales/{especial}/listo', [PanelEspecialController::class, 'listo'])->name('especiales.listo');
        Route::post('especiales/{especial}/entregar', [PanelEspecialController::class, 'entregar'])->name('especiales.entregar');
        Route::post('especiales/{especial}/cancelar', [PanelEspecialController::class, 'cancelar'])->name('especiales.cancelar');
        Route::get('especiales/pagos/{pago}/ticket', [PanelEspecialController::class, 'ticket'])->name('especiales.ticket');

        // Chat con clientes.
        Route::get('mensajes', [PanelChatController::class, 'index'])->name('chat');
        Route::get('mensajes/conversaciones', [PanelChatController::class, 'conversaciones'])->name('chat.conversaciones');
        Route::get('mensajes/contador', [PanelChatController::class, 'contador'])->name('chat.contador');
        Route::get('mensajes/{conversacion}', [PanelChatController::class, 'mensajes'])->name('chat.mensajes');
        Route::post('mensajes/{conversacion}', [PanelChatController::class, 'responder'])->middleware('throttle:60,1')->name('chat.responder');

        // Etiquetas con código de barras.
        Route::get('etiquetas', [EtiquetaController::class, 'index'])->name('etiquetas');
        Route::get('etiquetas/buscar', [EtiquetaController::class, 'buscar'])->name('etiquetas.buscar');
        Route::post('etiquetas/imprimir', [EtiquetaController::class, 'imprimir'])->name('etiquetas.imprimir');
        Route::get('codigo-interno', [EtiquetaController::class, 'codigoInterno'])->middleware('nivel:3')->name('codigo.interno');

        // Encargado o superior: cancelar ventas, historial de cortes y movimientos.
        Route::get('inventario/movimientos', [InventarioController::class, 'movimientos'])->middleware('nivel:2')->name('movimientos');
        Route::middleware('nivel:2')->group(function () {
            Route::post('ventas/{venta}/cancelar', [VentaController::class, 'cancelar'])->name('ventas.cancelar');
            Route::get('caja/cortes', [CajaController::class, 'cortes'])->name('caja.cortes');
            Route::get('caja/solicitudes', [CajaController::class, 'solicitudes'])->name('caja.solicitudes');
            Route::post('caja/solicitudes/{solicitud}/resolver', [CajaController::class, 'resolver'])->name('caja.resolver');
        });

        // Catálogo: altas y cambios de productos, precios y códigos (dueño o administrador).
        Route::middleware('nivel:3')->group(function () {
            Route::resource('categorias', CategoriaController::class)->except(['show', 'create'])
                ->parameters(['categorias' => 'categoria']);
            Route::resource('productos', ProductoController::class)->except(['show']);
            Route::post('productos/{producto}/articulos', [ArticuloController::class, 'store'])->name('articulos.store');
            Route::put('articulos/{articulo}', [ArticuloController::class, 'update'])->name('articulos.update');
            Route::delete('articulos/{articulo}', [ArticuloController::class, 'destroy'])->name('articulos.destroy');
            Route::post('articulos/{articulo}/mayoreo', [MayoreoController::class, 'store'])->name('mayoreo.store');
            Route::delete('mayoreo/{precio}', [MayoreoController::class, 'destroy'])->name('mayoreo.destroy');

            Route::resource('usuarios', UsuarioController::class)->except(['show', 'destroy']);
            Route::get('reportes', [ReporteController::class, 'index'])->name('reportes');
            Route::post('opciones/categoria', [OpcionesController::class, 'crearCategoria'])->name('opciones.categoria');
            Route::post('opciones/marca', [OpcionesController::class, 'crearMarca'])->name('opciones.marca');
            Route::post('marcas', [MarcaController::class, 'store'])->name('marcas.store');
            Route::put('marcas/{marca}', [MarcaController::class, 'update'])->name('marcas.update');
            Route::delete('marcas/{marca}', [MarcaController::class, 'destroy'])->name('marcas.destroy');
            Route::get('temporadas', [TemporadaController::class, 'index'])->name('temporadas');
            Route::post('temporadas', [TemporadaController::class, 'store'])->name('temporadas.store');
            Route::put('temporadas/{temporada}', [TemporadaController::class, 'update'])->name('temporadas.update');
            Route::delete('temporadas/{temporada}', [TemporadaController::class, 'destroy'])->name('temporadas.destroy');
            Route::post('modelos-especiales', [TemporadaController::class, 'modeloStore'])->name('modelos.store');
            Route::put('modelos-especiales/{modelo}', [TemporadaController::class, 'modeloUpdate'])->name('modelos.update');
            Route::get('promociones', [PromocionController::class, 'index'])->name('promociones');
            Route::post('promociones', [PromocionController::class, 'store'])->name('promociones.store');
            Route::post('sincronizar', [SincronizacionController::class, 'ahora'])->name('sincronizar');
            Route::get('descargas', [DescargasController::class, 'index'])->name('descargas');
            Route::get('descargas/escritorio', [DescargasController::class, 'descargar'])->name('descargas.escritorio');
            Route::put('promociones/{promocion}', [PromocionController::class, 'update'])->name('promociones.update');
            Route::post('promociones/{promocion}/terminar',[PromocionController::class, 'terminar'])->name('promociones.terminar');
        });

        // Administrador: personalizar la tienda y consultar la bitácora.
        Route::middleware('nivel:4')->group(function () {
            Route::get('sitio', [SitioController::class, 'edit'])->name('sitio');
            Route::put('sitio', [SitioController::class, 'update'])->name('sitio.update');
            Route::post('sitio/banners', [SitioController::class, 'bannerStore'])->name('banners.store');
            Route::put('sitio/banners/{banner}', [SitioController::class, 'bannerUpdate'])->name('banners.update');
            Route::delete('sitio/banners/{banner}', [SitioController::class, 'bannerDestroy'])->name('banners.destroy');
            Route::get('bitacora', [SitioController::class, 'bitacora'])->name('bitacora');
            Route::resource('unidades', UnidadMedidaController::class)->except(['create', 'show', 'edit'])->parameters(['unidades' => 'unidad']);
            Route::get('admin/inventario', [InventarioController::class, 'administrar'])->name('admin.inventario');
            Route::post('admin/inventario/{articulo}', [InventarioController::class, 'guardarAjuste'])->name('admin.inventario.guardar');
            Route::post('descargas/escritorio', [DescargasController::class, 'subir'])->name('descargas.subir');
        });
    });
});
