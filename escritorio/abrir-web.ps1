# El Ofertón - ventana de escritorio del sistema EN LÍNEA.
# La app de escritorio ya no tiene base de datos propia: abre el sistema de la web (https://el-oferton-tienda.com)
# en una ventana propia, sin barra del navegador, que imprime los tickets DIRECTO en la impresora predeterminada.
param([string]$Ruta = '/panel/venta')
$ErrorActionPreference = 'Stop'
$datos = if ($env:ELOFERTON_DATOS) { $env:ELOFERTON_DATOS } else { Join-Path $env:APPDATA 'ElOferton' }
New-Item -ItemType Directory -Force $datos | Out-Null
$cfgFile = Join-Path $datos 'config.json'
$urlPorDefecto = 'https://el-oferton-tienda.com'

# Dirección del sistema: web_url en %APPDATA%\ElOferton\config.json (se crea la primera vez; se puede cambiar).
$cfg = if (Test-Path $cfgFile) { Get-Content $cfgFile -Raw | ConvertFrom-Json } else { [pscustomobject]@{} }
if (-not $cfg.web_url) {
    $cfg | Add-Member -NotePropertyName web_url -NotePropertyValue $urlPorDefecto -Force
    $cfg | ConvertTo-Json | Set-Content $cfgFile -Encoding UTF8
}
$base = ([string]$cfg.web_url).TrimEnd('/')

function Hay-Conexion {
    try { Invoke-WebRequest "$base/up" -UseBasicParsing -TimeoutSec 8 | Out-Null; return $true } catch { return $false }
}

# Sin internet (o sin servidor): se avisa y se puede reintentar. El modo sin conexión queda pendiente.
Add-Type -AssemblyName System.Windows.Forms
while (-not (Hay-Conexion)) {
    $r = [System.Windows.Forms.MessageBox]::Show("No hay conexión con el sistema ($base).`n`nRevisa tu internet. El Ofertón trabaja en línea.`n`n¿Reintentar?", 'El Ofertón', 'RetryCancel', 'Warning')
    if ($r -ne 'Retry') { exit 1 }
}

$edge = @('C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe', 'C:\Program Files\Microsoft\Edge\Application\msedge.exe') | Where-Object { Test-Path $_ } | Select-Object -First 1
if ($edge) {
    # Perfil propio: guarda la sesión y no afecta tu Edge normal (en ese siguen saliendo los cuadros de impresión de siempre).
    $perfil = Join-Path $env:LOCALAPPDATA 'ElOfertonWeb'
    Start-Process -FilePath $edge -ArgumentList @('--kiosk-printing', "--user-data-dir=$perfil", "--app=$base$Ruta")
} else {
    Start-Process "$base$Ruta"
}
