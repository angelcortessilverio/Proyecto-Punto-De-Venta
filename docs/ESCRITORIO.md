# App de escritorio (ventana del sistema en línea)

**Desde la versión 2.0.0 la app de escritorio ya NO tiene base de datos propia.** Es una ventana (sin barra del navegador)
que abre el sistema de la web y que imprime los tickets **directo** en la impresora predeterminada de Windows.
Todo se guarda en la base de la web (Railway): no hay dos copias, no hay sincronización y los datos son siempre los mismos
en la tienda y en el panel web. Necesita internet.

## Instalar
1. Panel web → **App de escritorio** → **Descargar instalador** (`El-Oferton-escritorio-vX.Y.Z.zip`, pesa unos KB).
2. Descomprime en `C:\ElOferton` (deben quedar `escritorio\` y `VERSION`).
3. Doble clic a `escritorio\Instalar.bat` → acceso directo «El Oferton» en el escritorio.
4. Ábrelo e inicia sesión con tu usuario. Instala tu impresora de tickets y ponla como **predeterminada** en Windows.

La dirección del sistema está en `%APPDATA%\ElOferton\config.json` (`web_url`, por defecto `https://el-oferton-tienda.com`).
Sin internet muestra un aviso con «Reintentar».

## Actualizar
- El **sistema** (pantallas, reportes, ventas…) se actualiza solo: basta `git push` (Railway despliega). No hay nada que instalar en las PC.
- El **instalador** casi no cambia (solo scripts e icono). Si cambia: sube el número de `VERSION`, corre `escritorio\Construir-paquete.bat`
  y súbelo en Panel → App de escritorio.

## En pausa (se retoma después)
Todo lo del **modo sin internet** quedó conservado en el código, sin uso: sincronización PC↔web (`sync:web`, `sync:vigilar`, endpoints `/api/sync/*`),
base local SQLite, actualizador local y paquete con PHP (`escritorio\Construir-paquete-local.bat`, `El-Oferton-Local.bat`).
La web conserva los endpoints; la PC ya no los usa. Para retomarlo hará falta definir qué se puede hacer sin internet (cobrar + ticket).

## Notas
- Los folios usan el código de la sucursal: `SPB-V000001` (V venta, P pedido en línea, E pedido especial, A anticipo). **No** definas `FOLIO_PREFIJO` en Railway.
  Si quedaron folios `WEB-…` de cuando sí se usaba: `php artisan folios:quitar-web` (muestra qué haría) y `php artisan folios:quitar-web --aplicar`.
- Fotos y banners viven en el Volume de Railway (`/data/uploads`).
- Antes (modo local) los datos vivían en `%APPDATA%\ElOferton\datos.sqlite`; esa carpeta ya no se usa y se puede borrar.
