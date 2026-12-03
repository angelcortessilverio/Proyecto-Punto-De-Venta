# El Ofertón - Punto de venta de ESCRITORIO (modo local, funciona sin internet).
# - Programa: carpeta de la app (se reemplaza al actualizar).  - Datos: %APPDATA%\ElOferton (NUNCA se borra al actualizar).
# Levanta el sistema con su propia base SQLite, abre una ventana propia que imprime tickets directo y al cerrarla apaga todo.
param([switch]$SinVentana, [switch]$SinActualizar)
$ErrorActionPreference = 'Stop'
$raiz = Split-Path -Parent $PSScriptRoot
$datos = if ($env:ELOFERTON_DATOS) { $env:ELOFERTON_DATOS } else { Join-Path $env:APPDATA 'ElOferton' }
$repo = 'angelcortessilverio/Proyecto-Punto-De-Venta'
$puerto = 8765
foreach ($d in 'storage\framework\cache\data', 'storage\framework\sessions', 'storage\framework\views', 'storage\logs', 'cache', 'uploads', 'respaldos', 'logs') {
    New-Item -ItemType Directory -Force (Join-Path $datos $d) | Out-Null
}
$log = Join-Path $datos 'logs\escritorio.log'
function Escribir-Log($m) { Add-Content $log "$(Get-Date -Format 'yyyy-MM-dd HH:mm:ss') $m" }

# --- PHP: el que viene con la app (escritorio\php) o, si no, el de WAMP ---
$phpExe = @((Join-Path $PSScriptRoot 'php\php.exe'), 'C:\wamp64\bin\php\php8.5.0\php.exe') | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $phpExe) { Write-Host 'No se encontró PHP.'; exit 1 }
$phpArgs = @('-d', 'opcache.enable=0', '-d', 'opcache.enable_cli=0')   # evita el error de PHP 8.5 'Opcode handlers are unusable due to ASLR'
if ($phpExe -like '*escritorio\php\php.exe') {
    $ext = Join-Path (Split-Path $phpExe) 'ext'
    $phpArgs = @('-n', '-d', 'opcache.enable=0', '-d', 'opcache.enable_cli=0', '-d', "extension_dir=$ext", '-d', 'memory_limit=512M', '-d', 'date.timezone=America/Mexico_City')
    # Certificados para conexiones https (sin esto la sincronización con la web falla con "SSL certificate problem").
    $ca = Join-Path $PSScriptRoot 'cacert.pem'
    if (Test-Path $ca) { $phpArgs += @('-d', "curl.cainfo=$ca", '-d', "openssl.cafile=$ca") }
    foreach ($e in 'curl', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_sqlite', 'sqlite3', 'sodium', 'zip', 'exif') { $phpArgs += @('-d', "extension=$e") }
}
function Php { & $phpExe @phpArgs @args }

# --- Datos propios de esta instalación (clave y contraseña de admin se generan una sola vez) ---
$cfgFile = Join-Path $datos 'config.json'
$dbFile = Join-Path $datos 'datos.sqlite'
$primeraVez = -not (Test-Path $dbFile)
if (Test-Path $cfgFile) { $cfg = Get-Content $cfgFile -Raw | ConvertFrom-Json }
else {
    $bytes = New-Object byte[] 32; [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789'
    $pw = -join (1..12 | ForEach-Object { $chars[(Get-Random -Maximum $chars.Length)] })
    $cfg = [pscustomobject]@{ app_key = 'base64:' + [Convert]::ToBase64String($bytes); admin_password = $pw }
    $cfg | ConvertTo-Json | Set-Content $cfgFile -Encoding UTF8
    if ($primeraVez) {
        "Usuario: admin`r`nContraseña: $pw`r`n`r`nCámbiala desde el panel y guarda este dato en un lugar seguro." | Set-Content (Join-Path $datos 'PRIMER-ACCESO.txt') -Encoding UTF8
        Start-Process notepad (Join-Path $datos 'PRIMER-ACCESO.txt')
    }
}

# --- Entorno ---
$env:XDEBUG_MODE = 'off'
$env:APP_ENV = 'production'; $env:APP_DEBUG = 'false'
$env:APP_KEY = $cfg.app_key
$env:APP_URL = "http://127.0.0.1:$puerto"
$env:DB_CONNECTION = 'sqlite'; $env:DB_DATABASE = $dbFile
$env:SESSION_DRIVER = 'file'; $env:CACHE_STORE = 'file'; $env:QUEUE_CONNECTION = 'sync'
$env:BROADCAST_CONNECTION = 'null'          # sin sockets en local: el panel se actualiza por consulta periódica
$env:LOG_CHANNEL = 'single'
$env:LARAVEL_STORAGE_PATH = Join-Path $datos 'storage'
$env:UPLOADS_PATH = Join-Path $datos 'uploads'
$env:ADMIN_USUARIO = 'admin'; $env:ADMIN_PASSWORD = $cfg.admin_password
$env:MODO_ESCRITORIO = '1'
# Sincronización con la web (opcional): agrega sync_url y sync_token en config.json de la carpeta de datos.
if ($cfg.sync_url -and $cfg.sync_token) { $env:SYNC_URL = $cfg.sync_url; $env:SYNC_TOKEN = $cfg.sync_token }
if ($primeraVez) { New-Item -ItemType File $dbFile | Out-Null }

# --- Respaldo diario (se guardan 14) ---
if (-not $primeraVez) {
    $hoy = Join-Path $datos ("respaldos\diario-{0}.sqlite" -f (Get-Date -Format 'yyyyMMdd'))
    if (-not (Test-Path $hoy)) { Copy-Item $dbFile $hoy }
    Get-ChildItem (Join-Path $datos 'respaldos') -Filter 'diario-*.sqlite' | Sort-Object Name -Descending | Select-Object -Skip 14 | Remove-Item -Force
}

function Restaurar-Anterior {
    $anterior = Join-Path $datos 'programa-anterior'
    $carpetas = 'app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'vendor'
    $archivos = 'artisan', 'composer.json', 'composer.lock', 'VERSION'
    foreach ($c in $carpetas) { if (Test-Path (Join-Path $anterior $c)) { robocopy (Join-Path $anterior $c) (Join-Path $raiz $c) /MIR /NFL /NDL /NJH /NJS /NP | Out-Null } }
    foreach ($f in $archivos) { if (Test-Path (Join-Path $anterior $f)) { Copy-Item (Join-Path $anterior $f) $raiz -Force } }
    $ultimo = Get-ChildItem (Join-Path $datos 'respaldos') -Filter 'antes-de-v*.sqlite' | Sort-Object LastWriteTime -Descending | Select-Object -First 1
    if ($ultimo) { Copy-Item $ultimo.FullName $dbFile -Force }
}
$flag = Join-Path $datos 'actualizando.flag'
if (Test-Path $flag) {
    # Una actualización anterior se interrumpió (apagón, cierre): se regresa todo a como estaba.
    Restaurar-Anterior; Remove-Item $flag -Force; Escribir-Log 'Se restauró la versión anterior tras una actualización interrumpida.'
}
# --- Actualización (solo con internet; se aplica ANTES de abrir el sistema, así nunca interrumpe una venta) ---
function Actualizar-Programa {
    $actual = [version](Get-Content (Join-Path $raiz 'VERSION')).Trim()
    # 1) Primero la propia web del negocio (privada: usa la misma clave de sincronización). 2) Respaldo: GitHub Releases.
    $fuente = $null
    $webUrl = if ($cfg.sync_url) { ([string]$cfg.sync_url).TrimEnd('/') } else { $null }
    if ($webUrl -and $cfg.sync_token) {
        try {
            $cab = @{ Authorization = "Bearer $($cfg.sync_token)" }
            $v = Invoke-RestMethod "$webUrl/api/sync/version" -Headers $cab -TimeoutSec 5
            if ($v.version) { $fuente = @{ nueva = [version]$v.version; url = "$webUrl/api/sync/instalador"; cabeceras = $cab; sha256 = [string]$v.sha256 } }
        } catch { }
    }
    if (-not $fuente) {
        try {
            $rel = Invoke-RestMethod $(if ($env:ELOFERTON_API) { $env:ELOFERTON_API } else { "https://api.github.com/repos/$repo/releases/latest" }) -TimeoutSec 4 -Headers @{ 'User-Agent' = 'ElOferton-Escritorio' }
            $asset = $rel.assets | Where-Object { $_.name -like 'El-Oferton-programa-*.zip' -or $_.name -like 'El-Oferton-completo-*.zip' } | Select-Object -First 1
            if ($asset) { $fuente = @{ nueva = [version]($rel.tag_name -replace '^v', ''); url = $asset.browser_download_url; cabeceras = @{}; sha256 = $(if ($asset.digest -like 'sha256:*') { $asset.digest.Substring(7) } else { '' }) } }
        } catch { }
    }
    if (-not $fuente) { return }
    $nueva = $fuente.nueva
    if ($nueva -le $actual) { return }
    Add-Type -AssemblyName System.Windows.Forms
    $r = if ($env:ELOFERTON_AUTO) { 'Yes' } else { [System.Windows.Forms.MessageBox]::Show("Hay una versión nueva del sistema ($nueva). Tu versión es la $actual.`n`nTus ventas y datos NO se borran; se hace un respaldo antes.`n¿Instalar ahora?", 'El Ofertón - Actualización', 'YesNo', 'Question') }
    if ($r -ne 'Yes') { return }

    $tmp = Join-Path $env:TEMP "oferton-act-$nueva"
    Remove-Item $tmp -Recurse -Force -ErrorAction SilentlyContinue
    New-Item -ItemType Directory $tmp | Out-Null
    $zip = Join-Path $tmp 'programa.zip'
    Invoke-WebRequest $fuente.url -OutFile $zip -UseBasicParsing -Headers $fuente.cabeceras
    if ($fuente.sha256) {
        if ((Get-FileHash $zip -Algorithm SHA256).Hash -ne $fuente.sha256) { Escribir-Log 'Actualización: descarga corrupta, se cancela.'; return }
    }
    Expand-Archive $zip -DestinationPath (Join-Path $tmp 'nuevo') -Force
    $nuevo = Join-Path $tmp 'nuevo'
    if (-not (Test-Path (Join-Path $nuevo 'artisan'))) { Escribir-Log 'Actualización: paquete inválido.'; return }

    # Respaldo de la base y del programa actual (para poder volver atrás).
    $resp = Join-Path $datos ("respaldos\antes-de-v{0}-{1}.sqlite" -f $nueva, (Get-Date -Format 'yyyyMMdd-HHmm'))
    if (Test-Path $dbFile) { Copy-Item $dbFile $resp }
    $anterior = Join-Path $datos 'programa-anterior'
    Remove-Item $anterior -Recurse -Force -ErrorAction SilentlyContinue
    $carpetas = 'app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'vendor'
    $archivos = 'artisan', 'composer.json', 'composer.lock', 'VERSION'
    foreach ($c in $carpetas) { if (Test-Path (Join-Path $raiz $c)) { robocopy (Join-Path $raiz $c) (Join-Path $anterior $c) /MIR /NFL /NDL /NJH /NJS /NP | Out-Null } }
    foreach ($f in $archivos) { if (Test-Path (Join-Path $raiz $f)) { Copy-Item (Join-Path $raiz $f) $anterior -Force } }

    # Reemplaza solo el programa; escritorio\php y los datos no se tocan.
    Set-Content $flag 'en curso'
    foreach ($c in $carpetas) { if (Test-Path (Join-Path $nuevo $c)) { robocopy (Join-Path $nuevo $c) (Join-Path $raiz $c) /MIR /NFL /NDL /NJH /NJS /NP | Out-Null } }
    foreach ($f in $archivos) { if (Test-Path (Join-Path $nuevo $f)) { Copy-Item (Join-Path $nuevo $f) $raiz -Force } }
    if (Test-Path (Join-Path $nuevo 'escritorio')) {
        Get-ChildItem (Join-Path $nuevo 'escritorio') -File | ForEach-Object { Copy-Item $_.FullName (Join-Path $raiz 'escritorio') -Force }
    }
    Get-ChildItem (Join-Path $raiz 'bootstrap\cache') -File -ErrorAction SilentlyContinue | Where-Object Name -ne '.gitignore' | Remove-Item -Force

    Push-Location $raiz
    Php artisan migrate --force *>> $log
    $ok = ($LASTEXITCODE -eq 0)
    Pop-Location
    if (-not $ok) {
        Restaurar-Anterior
        Escribir-Log "Actualización a $nueva falló; se restauró la versión $actual."
        if (-not $env:ELOFERTON_AUTO) { [System.Windows.Forms.MessageBox]::Show("La actualización no se pudo completar. Se dejó todo como estaba (versión $actual).", 'El Ofertón', 'OK', 'Warning') | Out-Null }
    } else {
        Escribir-Log "Actualizado a $nueva."
        if (-not $env:ELOFERTON_AUTO) { [System.Windows.Forms.MessageBox]::Show("Sistema actualizado a la versión $nueva.", 'El Ofertón', 'OK', 'Information') | Out-Null }
    }
    Remove-Item $flag -Force -ErrorAction SilentlyContinue
    Remove-Item $tmp -Recurse -Force -ErrorAction SilentlyContinue
}
if (-not $SinActualizar -and -not $primeraVez) { try { Actualizar-Programa } catch { Escribir-Log "Actualizar: $($_.Exception.Message)" } }

Push-Location $raiz
Php artisan migrate --force *>> $log
if ($primeraVez) { Php artisan db:seed --force *>> $log }

# --- Servidor local (solo accesible desde esta PC) y ventana propia ---
$server = Start-Process -FilePath $phpExe -WindowStyle Hidden -PassThru -ArgumentList ($phpArgs + @('-S', "127.0.0.1:$puerto", '-t', 'public', 'escritorio\router.php')) -RedirectStandardError (Join-Path $datos 'logs\servidor.log')
# Tareas programadas (vence pedidos atrasados, respaldo de sincronización) y vigilante de sincronización:
# sincroniza en cuanto hay cambios, revisa la web cada pocos minutos y se pausa solo si no hay internet.
$logTareas = Join-Path $datos 'logs\tareas.log'; $logTareasErr = Join-Path $datos 'logs\tareas-error.log'
$logVigia = Join-Path $datos 'logs\vigilante.log'; $logVigiaErr = Join-Path $datos 'logs\vigilante-error.log'
$tareas = Start-Process -FilePath $phpExe -WindowStyle Hidden -PassThru -ArgumentList ($phpArgs + @('artisan', 'schedule:work')) -RedirectStandardOutput $logTareas -RedirectStandardError $logTareasErr
$vigia = $null
if ($env:SYNC_URL -and $env:SYNC_TOKEN) {
    $vigia = Start-Process -FilePath $phpExe -WindowStyle Hidden -PassThru -ArgumentList ($phpArgs + @('artisan', 'sync:vigilar')) -RedirectStandardOutput $logVigia -RedirectStandardError $logVigiaErr
}
try {
    foreach ($i in 1..40) {
        try { Invoke-WebRequest "http://127.0.0.1:$puerto/panel/login" -UseBasicParsing -TimeoutSec 2 | Out-Null; break } catch { Start-Sleep -Milliseconds 300 }
    }
    $edge = @('C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe', 'C:\Program Files\Microsoft\Edge\Application\msedge.exe') | Where-Object { Test-Path $_ } | Select-Object -First 1
    if ($SinVentana) { Start-Sleep -Seconds 3600 }
    elseif ($edge) {
        $perfil = Join-Path $env:LOCALAPPDATA 'DulceriaPOS-Escritorio'
        Start-Process -FilePath $edge -Wait -ArgumentList @('--kiosk-printing', "--user-data-dir=$perfil", "--app=http://127.0.0.1:$puerto/panel/venta")
    } else { Start-Process "http://127.0.0.1:$puerto/panel/venta"; Read-Host 'Enter para apagar el sistema' }
} finally {
    if ($server -and -not $server.HasExited) { Stop-Process -Id $server.Id -Force }
    if ($tareas -and -not $tareas.HasExited) { Stop-Process -Id $tareas.Id -Force }
    if ($vigia -and -not $vigia.HasExited) { Stop-Process -Id $vigia.Id -Force }
    Pop-Location
}
