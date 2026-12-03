# Arma el paquete de la app de escritorio EN LÍNEA (muy ligero: solo scripts e icono, sin PHP ni base de datos):
#   dist\El-Oferton-escritorio-vX.Y.Z.zip   -> es el que se sube a Panel -> App de escritorio
$ErrorActionPreference = 'Stop'
$raiz = Split-Path -Parent $PSScriptRoot
$ver = (Get-Content (Join-Path $raiz 'VERSION')).Trim()
$dist = Join-Path $raiz 'dist'
$stage = Join-Path $dist 'stage-web'
Remove-Item $stage -Recurse -Force -ErrorAction SilentlyContinue
New-Item -ItemType Directory -Force (Join-Path $stage 'escritorio') | Out-Null
foreach ($f in 'El-Oferton.bat', 'abrir-web.ps1', 'Instalar.bat', 'icono.ico') { Copy-Item (Join-Path $PSScriptRoot $f) (Join-Path $stage "escritorio\$f") }
Copy-Item (Join-Path $raiz 'VERSION') $stage
@'
EL OFERTON - Aplicacion de escritorio (en linea)

1) Descomprime esta carpeta en C:\ElOferton  (deben quedar ahi la carpeta "escritorio" y el archivo VERSION).
2) Doble clic a escritorio\Instalar.bat  -> crea el acceso directo "El Oferton" en el escritorio.
3) Abre el acceso directo e inicia sesion con tu usuario y contrasena.

- Necesita internet: trabaja con los datos de la web (https://el-oferton-tienda.com).
- Imprime los tickets directo en la impresora predeterminada de Windows (sin cuadro de impresion).
- Requisitos: Windows 10/11 y Microsoft Edge (ya viene con Windows).
- La direccion del sistema esta en %APPDATA%\ElOferton\config.json (web_url).
'@ | Set-Content (Join-Path $stage 'LEEME.txt') -Encoding ASCII

Add-Type -AssemblyName System.IO.Compression.FileSystem
$destino = Join-Path $dist "El-Oferton-escritorio-v$ver.zip"
Remove-Item $destino -Force -ErrorAction SilentlyContinue
$base = (Resolve-Path $stage).Path.TrimEnd('\')
$zip = [IO.Compression.ZipFile]::Open($destino, 'Create')
try {
    Get-ChildItem $base -Recurse -File | ForEach-Object {
        $rel = $_.FullName.Substring($base.Length + 1).Replace('\', '/')     # rutas con "/" (estándar)
        [void][IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $_.FullName, $rel, 'Optimal')
    }
} finally { $zip.Dispose() }
Write-Host "Listo: $destino"
Write-Host "Súbelo en el panel: App de escritorio -> Subir una versión nueva."
