# Arma los paquetes de la versión de escritorio en dist\ :
#   El-Oferton-completo-vX.zip  -> primera instalación (incluye PHP; se descomprime y listo)
#   El-Oferton-programa-vX.zip  -> actualización (sin PHP; es el que se sube a GitHub Releases)
$ErrorActionPreference = 'Stop'
$raiz = Split-Path -Parent $PSScriptRoot
$ver = (Get-Content (Join-Path $raiz 'VERSION')).Trim()
$php = 'C:\wamp64\bin\php\php8.5.0'
$composer = 'C:\wamp64\composer\composer.phar'
$dist = Join-Path $raiz 'dist'
$stage = Join-Path $dist 'stage\El-Oferton'
Remove-Item (Join-Path $dist 'stage') -Recurse -Force -ErrorAction SilentlyContinue
New-Item -ItemType Directory -Force $stage | Out-Null
$env:XDEBUG_MODE = 'off'

Push-Location $raiz; npm run build; Pop-Location

foreach ($c in 'app', 'bootstrap', 'config', 'database', 'resources', 'routes') {
    robocopy (Join-Path $raiz $c) (Join-Path $stage $c) /E /NFL /NDL /NJH /NJS /NP /XF *.log | Out-Null
}
robocopy (Join-Path $raiz 'public') (Join-Path $stage 'public') /E /NFL /NDL /NJH /NJS /NP /XD uploads /XF hot | Out-Null
robocopy (Join-Path $raiz 'escritorio') (Join-Path $stage 'escritorio') /E /NFL /NDL /NJH /NJS /NP /XD php | Out-Null
Get-ChildItem (Join-Path $stage 'bootstrap\cache') -File -ErrorAction SilentlyContinue | Where-Object Name -ne '.gitignore' | Remove-Item -Force
foreach ($f in 'artisan', 'composer.json', 'composer.lock', 'VERSION') { Copy-Item (Join-Path $raiz $f) $stage }
& "$php\php.exe" $composer install --no-dev --optimize-autoloader --no-interaction --no-scripts --working-dir=$stage
if ($LASTEXITCODE -ne 0) { throw 'composer install falló' }
& "$php\php.exe" (Join-Path $stage 'artisan') package:discover 2>$null | Out-Null

Add-Type -AssemblyName System.IO.Compression.FileSystem
# Zip con rutas "carpeta/archivo" (con diagonal normal, como manda el estándar). CreateFromDirectory de Windows PowerShell 5.1
# guarda "carpeta\archivo" y eso rompe a otros lectores de zip (incluida la revisión que hace la web al subir el instalador).
function New-ZipEstandar($origen, $destino) {
    Remove-Item $destino -Force -ErrorAction SilentlyContinue
    $base = (Resolve-Path $origen).Path.TrimEnd('\')
    $zip = [IO.Compression.ZipFile]::Open($destino, 'Create')
    try {
        Get-ChildItem $base -Recurse -File | ForEach-Object {
            $rel = $_.FullName.Substring($base.Length + 1).Replace('\', '/')
            [void][IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $_.FullName, $rel, 'Optimal')
        }
    } finally { $zip.Dispose() }
}
$zipProg = Join-Path $dist "El-Oferton-programa-v$ver.zip"
New-ZipEstandar $stage $zipProg

# Paquete completo: agrega PHP con solo lo necesario.
$phpDest = Join-Path $stage 'escritorio\php'
New-Item -ItemType Directory -Force "$phpDest\ext" | Out-Null
Get-ChildItem $php -File | Where-Object { $_.Name -match '^(php\.exe|php8ts\.dll|vcruntime.*\.dll|msvcp.*\.dll|libcrypto.*|libssl.*|libsqlite3.*|libsodium.*|nghttp2.*|libssh2.*|icu.*\.dll|glib-2.*|gmodule.*|libpq.*|libsasl.*|libenchant.*)$' } | Copy-Item -Destination $phpDest
# Runtime de Visual C++ junto a php.exe (así funciona aunque la PC no tenga instalado el redistribuible).
foreach ($dll in 'vcruntime140.dll', 'vcruntime140_1.dll', 'msvcp140.dll') { if (Test-Path "$env:SystemRoot\System32\$dll") { Copy-Item "$env:SystemRoot\System32\$dll" $phpDest -Force } }
foreach ($e in 'curl', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_sqlite', 'sqlite3', 'sodium', 'zip', 'exif') { Copy-Item "$php\ext\php_$e.dll" "$phpDest\ext" }
$zipFull = Join-Path $dist "El-Oferton-completo-v$ver.zip"
New-ZipEstandar $stage $zipFull

Write-Host "Listo:`n  $zipFull`n  $zipProg"
Write-Host "Para publicar una actualización: cambia VERSION, vuelve a construir y sube el zip 'programa' a un Release con la etiqueta vX.Y.Z en GitHub."
