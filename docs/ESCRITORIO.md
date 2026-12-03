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

## Sincronización automática (vigilante)
La app de escritorio arranca `php artisan sync:vigilar` junto con el sistema (solo si hay `sync_url` y `sync_token`):
- **Al haber cambios** (ventas, inventario, productos, caja, pedidos, chat…) espera 3 segundos sin más cambios y sincroniza.
- **Sin cambios**, revisa la web cada `SYNC_CADA_MINUTOS` minutos (2 por defecto) para bajar pedidos en línea y mensajes.
- **Sin internet o con la web caída:** se pausa y reintenta a los 10 s, 20 s, 40 s… hasta cada 5 min (con error de clave: 30 s… hasta 10 min). Los cambios no se pierden: quedan «por enviar» y se mandan solos al volver la conexión. El recuadro del menú lo indica.
- **Corte de caja:** mientras hay una solicitud de corte pendiente de autorización no sincroniza; al resolverse, sincroniza de inmediato (así el corte cerrado sube completo).
- Un candado impide que dos sincronizaciones corran a la vez (vigilante, botón «Sincronizar ahora» y respaldo cada 10 min).
- Registros: `%APPDATA%\ElOferton\logs\vigilante.log` y `vigilante-error.log`.

## Actualizar la app de escritorio desde la propia web
1. Sube el cambio de código (`git push`; Railway actualiza la web sola).
2. Cambia el número en `VERSION` (por ejemplo 1.2.0) y corre `escritorio\Construir-paquete.bat`.
3. En la web: **Panel → App de escritorio → Subir una versión nueva** (`El-Oferton-completo-v1.2.0.zip`).
4. Cada PC de escritorio lo detecta en la siguiente sincronización: el recuadro del menú dice «Hay una versión nueva (1.2.0)».
   Al **cerrar y volver a abrir** la app, pregunta «¿Instalar ahora?». Si aceptas: respalda la base, guarda el programa anterior,
   reemplaza el programa (no toca `%APPDATA%\ElOferton` ni `escritorio\php`), corre las migraciones y, si algo falla, regresa a la versión anterior.
- La descarga usa la clave de sincronización (`/api/sync/version` y `/api/sync/instalador`); sin la clave no se puede bajar el programa.
- Respaldo: si la PC no tiene `sync_url`, el actualizador consulta los Releases de GitHub (`Proyecto-Punto-De-Venta`).
- Si el número de `VERSION` no sube, las PC no se enteran de que hay algo nuevo.
