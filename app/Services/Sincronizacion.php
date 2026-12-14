<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sincronización PC → web. La PC manda: lo que llega pisa lo que haya en la web.
 * Cada registro se identifica por su UUID (o clave natural) y sus relaciones viajan por esa misma clave,
 * porque los ids numéricos son distintos en cada base de datos.
 */
class Sincronizacion
{
    /**
     * clave: columna que identifica el registro entre bases.   cursor: expresión SQL de "cuándo cambió".
     * unica: columna única natural (usuario, slug, código de barras) para adoptar registros que la web ya tenía.
     * fks: columna => tabla padre ("!" al final = obligatoria).  excluir: columnas que NO se pisan (las maneja el otro lado).
     * retroceso: segundos que se re-leen hacia atrás en cada ronda (reenviar es inofensivo: se guarda por clave).
     * completa: tabla minúscula que se envía entera cada ronda (sin cursor).
     */
    public const TABLAS = [
        // Catálogos fijos pero imprescindibles: viajan completos y por clave natural (así no se depende de que los ids coincidan).
        'roles' => ['clave' => 'nivel', 'completa' => true, 'fks' => []],
        'sucursales' => ['clave' => 'codigo', 'cursor' => 'modificado_en', 'fks' => []],
        'usuarios' => ['clave' => 'uuid', 'unica' => 'usuario', 'cursor' => 'modificado_en', 'excluir' => ['remember_token'],
            'fks' => ['rol_id' => 'roles!', 'sucursal_id' => 'sucursales', 'creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        'unidades_medida' => ['clave' => 'abreviatura', 'unica' => 'nombre', 'cursor' => 'modificado_en', 'fks' => ['creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        'temporadas' => ['clave' => 'slug', 'cursor' => 'modificado_en', 'fks' => ['creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        // Sitio: logo/textos y banners (las imágenes viajan aparte, ver SincronizacionArchivos).
        'configuracion_sitio' => ['clave' => 'clave', 'cursor' => 'modificado_en', 'fks' => ['creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        'categorias' => ['clave' => 'uuid', 'unica' => 'slug', 'cursor' => 'modificado_en', 'fks' => ['padre_id' => 'categorias', 'creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        'marcas' => ['clave' => 'uuid', 'unica' => 'slug', 'cursor' => 'modificado_en', 'fks' => ['creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        'productos' => ['clave' => 'uuid', 'cursor' => 'modificado_en',
            'fks' => ['categoria_id' => 'categorias', 'marca_id' => 'marcas', 'temporada_id' => 'temporadas', 'creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        'banners' => ['clave' => 'uuid', 'cursor' => 'modificado_en', 'fks' => ['producto_id' => 'productos', 'creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        'articulos' => ['clave' => 'uuid', 'unica' => 'codigo_barras', 'cursor' => 'modificado_en', 'excluir' => ['stock_apartado'],
            'fks' => ['producto_id' => 'productos!', 'unidad_medida_id' => 'unidades_medida!', 'contiene_unidad_id' => 'unidades_medida', 'contiene_articulo_id' => 'articulos', 'creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        'precios_mayoreo' => ['clave' => 'uuid', 'cursor' => 'modificado_en', 'fks' => ['articulo_id' => 'articulos!', 'creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        'promociones' => ['clave' => 'uuid', 'cursor' => 'modificado_en', 'fks' => ['articulo_id' => 'articulos!', 'creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        'cortes_caja' => ['clave' => 'uuid', 'cursor' => 'COALESCE(cerrado_en, abierto_en)', 'retroceso' => 259200,
            'fks' => ['sucursal_id' => 'sucursales', 'abierto_por' => 'usuarios', 'cerrado_por' => 'usuarios', 'autorizado_por' => 'usuarios']],
        // ── Los que viajan en las dos direcciones ('bidi': gana el cambio más reciente) ──
        'clientes' => ['clave' => 'uuid', 'unica' => 'correo', 'cursor' => 'modificado_en', 'bidi' => true, 'bajada' => true, 'excluir' => ['remember_token'],
            'fks' => ['creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        'pedidos' => ['clave' => 'uuid', 'unica' => 'folio', 'cursor' => 'modificado_en', 'bidi' => true, 'bajada' => true, 'excluir' => ['aviso_existencias'],
            'fks' => ['cliente_id' => 'clientes!', 'sucursal_id' => 'sucursales', 'surtido_por' => 'usuarios', 'creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        'pedido_detalles' => ['clave' => 'uuid', 'hijo_de' => ['pedidos', 'pedido_id'], 'bidi' => true, 'bajada' => true,
            'fks' => ['pedido_id' => 'pedidos!', 'articulo_id' => 'articulos!']],
        'pedido_estados' => ['clave' => 'uuid', 'actualizar' => [], 'hijo_de' => ['pedidos', 'pedido_id'], 'bidi' => true, 'bajada' => true,
            'fks' => ['pedido_id' => 'pedidos!', 'usuario_id' => 'usuarios']],
        'modelos_especiales' => ['clave' => 'uuid', 'cursor' => 'modificado_en', 'fks' => ['temporada_id' => 'temporadas', 'creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        'pedidos_especiales' => ['clave' => 'uuid', 'unica' => 'folio', 'cursor' => 'modificado_en', 'bidi' => true, 'bajada' => true,
            'fks' => ['cliente_id' => 'clientes', 'temporada_id' => 'temporadas', 'modelo_id' => 'modelos_especiales', 'sucursal_id' => 'sucursales',
                'cotizado_por' => 'usuarios', 'creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        'pagos_especiales' => ['clave' => 'uuid', 'unica' => 'folio', 'cursor' => 'fecha',
            'fks' => ['pedido_especial_id' => 'pedidos_especiales!', 'corte_id' => 'cortes_caja', 'usuario_id' => 'usuarios', 'sucursal_id' => 'sucursales']],
        'ventas' => ['clave' => 'uuid', 'cursor' => 'modificado_en',
            'fks' => ['sucursal_id' => 'sucursales', 'corte_id' => 'cortes_caja', 'usuario_id' => 'usuarios', 'pedido_id' => 'pedidos', 'creado_por' => 'usuarios', 'modificado_por' => 'usuarios']],
        // Sin fecha de cambio propia: viajan junto con su venta.
        'venta_detalles' => ['clave' => 'uuid', 'hijo_de' => ['ventas', 'venta_id'], 'fks' => ['venta_id' => 'ventas!', 'articulo_id' => 'articulos!']],
        'movimientos_inventario' => ['clave' => 'uuid', 'cursor' => 'fecha',
            'fks' => ['articulo_id' => 'articulos!', 'usuario_id' => 'usuarios', 'venta_id' => 'ventas', 'sucursal_id' => 'sucursales']],
        // Chat: el cliente escribe en la web, el personal contesta en la PC. Solo se agregan mensajes (y se marca lo leído).
        'conversaciones' => ['clave' => 'uuid', 'actualizar' => ['ultimo_mensaje_en'], 'cursor' => 'COALESCE(ultimo_mensaje_en, creado_en)', 'bidi' => true, 'bajada' => true, 'retroceso' => 60,
            'fks' => ['cliente_id' => 'clientes!']],
        'mensajes' => ['clave' => 'uuid', 'actualizar' => ['leido_en'], 'cursor' => 'CASE WHEN leido_en > creado_en THEN leido_en ELSE creado_en END', 'bidi' => true, 'bajada' => true, 'retroceso' => 60,
            'fks' => ['conversacion_id' => 'conversaciones!', 'usuario_id' => 'usuarios']],
    ];

    private const CLAVE_EXTRA = [];

    private array $cache = [];

    /** Tablas que la PC también baja de la web. */
    public static function tablasDeBajada(): array
    {
        return array_keys(array_filter(self::TABLAS, fn ($d) => ! empty($d['bajada'])));
    }

    private static function fk(string $def): array
    {
        return [rtrim($def, '!'), str_ends_with($def, '!')];
    }

    private static function claveTabla(string $tabla): string
    {
        return self::TABLAS[$tabla]['clave'] ?? self::CLAVE_EXTRA[$tabla];
    }

    // ───────────────────────── Exportar (lado PC) ─────────────────────────

    /**
     * Una página de filas listas para enviar. Pagina con llave (fecha, id) para no atorarse si muchos registros
     * comparten fecha. Devuelve [filas, últimaLlave|null, idsLocales].
     * $cursor: llave guardada de la ronda anterior ("fecha|id"); $despuesDe: llave de la página anterior en esta ronda.
     */
    public function pagina(string $tabla, ?string $cursor, ?array $despuesDe = null, int $limite = 300): array
    {
        $def = self::TABLAS[$tabla];
        if (! empty($def['completa'])) {
            $filas = DB::table($tabla)->orderBy('id')->get();

            return [$this->paraEnviar($tabla, $filas), null, $filas->pluck('id')->all()];
        }
        $expr = $def['cursor'];
        $q = DB::table($tabla)->select('*')->selectRaw("$expr as _c");

        if ($despuesDe) {
            [$v, $id] = $despuesDe;
            $q->whereRaw("($expr > ? or ($expr = ? and id > ?))", [$v, $v, $id]);
        } elseif ($cursor) {
            $valor = explode('|', $cursor)[0];
            $q->whereRaw("$expr >= ?", [Carbon::parse($valor)->subSeconds($def['retroceso'] ?? 5)->format('Y-m-d H:i:s')]);
        }
        $filas = $q->orderByRaw("$expr, id")->limit($limite)->get();

        return [$this->paraEnviar($tabla, $filas), $filas->isEmpty() ? null : [$filas->last()->_c, $filas->last()->id], $filas->pluck('id')->all()];
    }

    /** Filas hijas (detalles de venta) de unos ids de padre. */
    public function hijos(string $tabla, array $idsPadre): array
    {
        [, $col] = self::TABLAS[$tabla]['hijo_de'];

        return $this->paraEnviar($tabla, DB::table($tabla)->whereIn($col, $idsPadre)->orderBy('id')->get());
    }

    private function paraEnviar(string $tabla, $filas): array
    {
        $out = [];
        foreach ($filas as $f) {
            $f = (array) $f;
            unset($f['id'], $f['_c']);
            foreach (self::TABLAS[$tabla]['fks'] as $col => $d) {
                [$padre] = self::fk($d);
                $f[$col] = $this->claveDe($padre, $f[$col] ?? null);
            }
            $out[] = $f;
        }

        return $out;
    }

    private function claveDe(string $tabla, $id)
    {
        if ($id === null) {
            return null;
        }

        return $this->cache["clave:$tabla:$id"] ??= DB::table($tabla)->where('id', $id)->value(self::claveTabla($tabla));
    }

    // ───────────────────────── Importar (lado web) ─────────────────────────

    /** Guarda filas recibidas (la PC manda). Devuelve nuevos, actualizados, sobrescritos y errores. */
    public function importar(string $tabla, array $filas): array
    {
        $def = self::TABLAS[$tabla];
        $clave = $def['clave'];
        $r = ['nuevos' => 0, 'actualizados' => 0, 'sobrescritos' => 0, 'omitidos' => 0, 'errores' => []];
        $autoRef = [];

        foreach ($filas as $i => $fila) {
            $valorClave = $fila[$clave] ?? null;
            if (! $valorClave) {
                $r['errores'][] = "fila $i sin $clave";
                continue;
            }
            $datos = $fila;
            unset($datos['id']);
            foreach ($def['excluir'] ?? [] as $col) {
                unset($datos[$col]);
            }

            $error = null;
            $propios = [];
            foreach ($def['fks'] as $col => $d) {
                [$padre, $obligatoria] = self::fk($d);
                $origen = $fila[$col] ?? null;
                if ($origen === null) {
                    $datos[$col] = null;
                    continue;
                }
                if ($padre === $tabla) {              // relación con la misma tabla: se resuelve en una segunda pasada
                    $propios[$col] = $origen;
                    $datos[$col] = null;
                    continue;
                }
                $id = $this->idDe($padre, $origen);
                if ($id === null && $obligatoria) {
                    $error = "$col '$origen' no existe en $padre";
                    break;
                }
                $datos[$col] = $id;
            }
            if ($error) {
                $r['errores'][] = "$tabla $valorClave: $error";
                continue;
            }

            $existente = DB::table($tabla)->where($clave, $valorClave)->first();
            if (! $existente && isset($def['unica'], $datos[$def['unica']])) {
                // Lo mismo creado por separado en la web (mismo usuario, código o slug): se adopta y queda con el UUID de la PC.
                $existente = DB::table($tabla)->where($def['unica'], $datos[$def['unica']])->first();
            }
            if ($existente) {
                $id = $existente->id;
                $masNuevoAqui = isset($existente->modificado_en, $datos['modificado_en']) && $existente->modificado_en > $datos['modificado_en'];
                if (! empty($def['bidi'])) {
                    // Tablas de dos vías: gana el cambio más reciente; lo que no tiene fecha solo se completa.
                    if ($masNuevoAqui) {
                        $r['omitidos']++;
                        $this->cache["id:$tabla:$valorClave"] = $id;
                        continue;
                    }
                    if (isset($def['actualizar'])) {
                        $cambios = [];
                        foreach ($def['actualizar'] as $col) {
                            if (($datos[$col] ?? null) !== null && ($existente->$col === null || $datos[$col] > $existente->$col)) {
                                $cambios[$col] = $datos[$col];
                            }
                        }
                        if ($cambios) {
                            DB::table($tabla)->where('id', $id)->update($cambios);
                            $r['actualizados']++;
                        }
                        $this->cache["id:$tabla:$valorClave"] = $id;
                        continue;
                    }
                } elseif ($masNuevoAqui) {
                    $r['sobrescritos']++;
                    Log::info("Sync: la PC sobrescribe $tabla $valorClave (la web tenía un cambio más reciente).");
                }
                DB::table($tabla)->where('id', $id)->update($datos);
                $r['actualizados']++;
            } else {
                $id = DB::table($tabla)->insertGetId($datos);
                $r['nuevos']++;
            }
            $this->cache["id:$tabla:$valorClave"] = $id;
            if ($propios) {
                $autoRef[$id] = $propios;
            }
        }

        foreach ($autoRef as $id => $cols) {
            foreach ($cols as $col => $origen) {
                $padreId = $this->idDe($tabla, $origen);
                DB::table($tabla)->where('id', $id)->update([$col => $padreId]);
                if ($padreId === null) {
                    $r['errores'][] = "$tabla: $col '$origen' no existe todavía";
                }
            }
        }

        if (in_array($tabla, ['pedidos', 'pedido_detalles'], true)) {
            $this->recalcularApartado();
        }
        if (in_array($tabla, ['articulos', 'pedidos', 'pedido_detalles'], true)) {
            app(Pedidos::class)->revisarExistencias();
        }

        return $r;
    }

    /**
     * El apartado se calcula en cada lado a partir de los pedidos activos (cada nodo lleva su propio número,
     * por eso no viaja): suma de lo pedido en pedidos pendientes, surtiendo o listos.
     */
    public function recalcularApartado(): void
    {
        $activos = "'".implode("','", Pedidos::ACTIVOS)."'";
        DB::statement("UPDATE articulos SET stock_apartado = COALESCE((SELECT SUM(d.cantidad) FROM pedido_detalles d
            JOIN pedidos p ON p.id = d.pedido_id WHERE d.articulo_id = articulos.id AND p.estado IN ($activos)), 0)");
    }

    private function idDe(string $tabla, string $clave): ?int
    {
        return $this->cache["id:$tabla:$clave"] ??= DB::table($tabla)->where(self::claveTabla($tabla), $clave)->value('id');
    }
}
