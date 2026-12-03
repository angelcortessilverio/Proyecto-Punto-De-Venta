# Versión de escritorio (modo local)

## Instalar (una vez)
1. Descomprime `El-Oferton-completo-vX.zip` en `C:\ElOferton` (incluye PHP; no necesita WAMP ni internet).
2. Doble clic a `escritorio\Instalar.bat` (crea el acceso directo "El Oferton" en el escritorio).
3. Abre el acceso directo. La primera vez crea la base y muestra `PRIMER-ACCESO.txt` con la contraseña de `admin`.

## Dónde queda cada cosa
- **Programa**: `C:\ElOferton` (se reemplaza al actualizar).
- **Datos**: `%APPDATA%\ElOferton` -> `datos.sqlite`, `uploads\` (fotos), `storage\`, `respaldos\`, `logs\`. Nunca se borran al actualizar o reinstalar.
- Respaldos: uno diario (se guardan 14) y uno antes de cada actualización.

## Actualizaciones
Al abrir el sistema, con internet, consulta el último Release de GitHub. Si hay versión nueva pregunta,
respalda la base, reemplaza el programa, corre las migraciones y, si algo falla (o se interrumpe), regresa todo a la versión anterior.
Nunca actualiza mientras se está vendiendo (solo al abrir).

### Publicar una versión nueva
1. Cambia el número en `VERSION` (por ejemplo 1.1.0) y haz commit/push.
2. `powershell -File escritorio\construir.ps1` -> genera `dist\El-Oferton-programa-v1.1.0.zip` y `...completo...`.
3. En GitHub: Releases -> nuevo, etiqueta `v1.1.0`, sube el zip **programa**. Las PC con la app lo bajan solas.
La web (Railway) se actualiza con el mismo push.

## Notas
- Sin sockets: el panel se actualiza por consulta periódica. Pedidos en línea, especiales de clientes y chat dependen de la web.
- Variables solo para pruebas: `ELOFERTON_DATOS`, `ELOFERTON_API`, `ELOFERTON_AUTO`.

## Sincronización con la web
1. En la web (Railway) agrega `SYNC_TOKEN` (clave larga al azar) y `FOLIO_PREFIJO=WEB` (para que los folios de pedidos en línea sean WEB-P000001 y no choquen con los de la PC), y ejecuta las migraciones.
2. En la PC, edita `%APPDATA%\ElOferton\config.json` y agrega `"sync_url": "https://tu-sitio.up.railway.app"` y `"sync_token": "la misma clave"`.
3. Con el sistema abierto, cada 5 minutos (si hay internet) hace `sync:web`: SUBE ventas, cortes, inventario, catálogo, promociones y usuarios, y BAJA clientes, pedidos en línea, pedidos especiales y mensajes del chat.
   Manual: `php artisan sync:web` (`--desde-cero` reenvía y pide todo; úsalo si restauras la base de la web).
- Cada registro viaja con su UUID; los ids numéricos no se usan entre bases. Si la web ya tenía el mismo usuario, código de barras o slug, se adopta.
- Si el catálogo/precios/stock cambió en ambos lados, gana la PC (se anota en el log de la web).
- El stock apartado por pedidos en línea lo lleva la web. Si el stock de la PC ya no alcanza, el pedido se marca "⚠ sin existencias" en el panel (no se cancela solo).
- Pedidos, pedidos especiales, clientes y chat viajan en las DOS direcciones: gana el cambio más reciente; los mensajes solo se agregan (y se marca lo leído); el historial de estados solo se agrega.
- El stock apartado se recalcula en cada lado a partir de los pedidos activos, así que PC y web siempre cuadran con lo que hay apartado.
- Un pedido que ya no alcanza con el stock real de la PC se marca "sin existencias" (no se cancela solo).
- Las FOTOS (productos, banners, logo, referencias de pedidos especiales) se copian en ambos sentidos (máx. 40 por ronda): lo que falta de un lado se copia del otro; nada se pisa ni se borra. Los banners y los textos del sitio los manda la PC.
- Limitación: borrar algo (producto, banner, foto) en un lado todavía no lo borra en el otro; usa "desactivar".
