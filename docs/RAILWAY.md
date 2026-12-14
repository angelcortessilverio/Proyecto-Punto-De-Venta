# Publicar en Railway

El sistema necesita **3 piezas** en Railway, todas del mismo repositorio:

| Servicio | Qué es | Comando de inicio |
|---|---|---|
| **web** | La tienda y el panel (Laravel) | `php artisan config:clear && php artisan migrate --force && cd public && php -d upload_max_filesize=310M -d post_max_size=320M -d memory_limit=512M -S 0.0.0.0:$PORT ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php` (ya viene en `railway.json`) |
| **reverb** (opcional al inicio) | Servidor de sockets (avisos en tiempo real). Sin él todo funciona con actualización cada 10 s: pon `BROADCAST_CONNECTION=null` | `php artisan reverb:start --host=0.0.0.0 --port=$PORT` |
| **MySQL** | Base de datos | Plugin de MySQL de Railway |

> Para más tráfico, en lugar de `php artisan serve` conviene un contenedor con Nginx + PHP-FPM (por ejemplo FrankenPHP). Para empezar, `serve` alcanza.

## Construcción (build)
Railway detecta PHP con Nixpacks. Agrega al build:

```
composer install --no-dev --optimize-autoloader
npm ci && npm run build
```

`npm run build` toma las variables `VITE_REVERB_*` **en ese momento**, así que deben existir antes de construir.

## Variables de entorno (servicio web)
```
APP_ENV=production
APP_DEBUG=false
APP_KEY=            # php artisan key:generate --show
APP_URL=https://tu-dominio
APP_TIMEZONE=America/Mexico_City

DB_CONNECTION=mysql
DB_HOST=${{MySQL.MYSQLHOST}}
DB_PORT=${{MySQL.MYSQLPORT}}
DB_DATABASE=${{MySQL.MYSQLDATABASE}}
DB_USERNAME=${{MySQL.MYSQLUSER}}
DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}

BROADCAST_CONNECTION=reverb
REVERB_APP_ID=      # cualquier número
REVERB_APP_KEY=     # texto aleatorio
REVERB_APP_SECRET=  # texto aleatorio
REVERB_HOST=        # dominio público del servicio reverb (sin https://)
REVERB_PORT=443
REVERB_SCHEME=https
VITE_REVERB_APP_KEY=${REVERB_APP_KEY}
VITE_REVERB_HOST=${REVERB_HOST}
VITE_REVERB_PORT=443
VITE_REVERB_SCHEME=https

MAIL_MAILER=smtp    # y los datos de tu correo, para "recuperar contraseña"
ADMIN_USUARIO=admin
ADMIN_PASSWORD=     # solo para el primer `php artisan db:seed`
```

El servicio **reverb** usa las mismas variables `REVERB_APP_*` (puedes referenciarlas con `${{web.REVERB_APP_KEY}}`).

## Volume (fotos e instalador): UNO solo, montado en /data
Railway permite **un solo Volume por servicio**. Monta uno en **`/data`** y agrega estas variables:
```
UPLOADS_PATH=/data/uploads
INSTALADORES_PATH=/data/instaladores
```
El comando de inicio (`railway.json`) crea las carpetas y enlaza `public/uploads` a `/data/uploads` para que las fotos se vean en la web y no se pierdan en cada despliegue.

## Primera vez
```
php artisan migrate --force
php artisan db:seed --force
```

## Sincronización con la PC de escritorio
Agrega al servicio web:
```
SYNC_TOKEN=         # clave larga al azar (mínimo 40 caracteres); la misma va en la PC
# (No pongas FOLIO_PREFIJO: los folios usan el código de la sucursal, p. ej. SPB-V000001. Solo hace falta si algún día hay otra web/PC que genere folios por su cuenta.)
```
El `ADMIN_PASSWORD` de la web solo sirve para el primer `db:seed`; cuando la PC sincroniza, el usuario `admin` de la PC reemplaza al de la web (misma cuenta, misma contraseña que en la PC).

En la PC, `%APPDATA%\ElOferton\config.json`:
```
"sync_url": "https://tu-sitio.up.railway.app",
"sync_token": "la misma clave"
```
Primera sincronización: abre el sistema de escritorio (o `php artisan sync:web --desde-cero`).

## Descarga del instalador de escritorio (Panel → App de escritorio)
- El administrador sube ahí `El-Oferton-completo-vX.Y.Z.zip` (lo genera `escritorio\Construir-paquete.bat`); el dueño y el administrador lo descargan con sesión iniciada.
- El archivo se guarda en el disco privado `instaladores` (`INSTALADORES_PATH=/data/instaladores` dentro del Volume único).
- El comando de inicio ya permite subidas de hasta 300 MB.

## Empezar de cero (vaciar datos de prueba)
`php artisan datos:vaciar` (en la Console del servicio) muestra qué tablas vaciaría y cuántas filas tienen, sin borrar nada.
`php artisan datos:vaciar --aplicar` pide escribir `VACIAR` y entonces borra productos, ventas, pedidos, clientes, chat, bitácora y folios.
**Conserva** usuarios (con roles y sucursal), ajustes del sitio, unidades de medida y temporadas. No se puede deshacer:
antes crea un respaldo (MySQL → Backups). Las fotos de `/data/uploads` no se borran (quedan sueltas).
