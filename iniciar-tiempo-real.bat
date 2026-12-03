@echo off
REM Inicia el servidor de sockets (Laravel Reverb) para avisos en tiempo real.
REM Déjalo abierto mientras se usa el sistema. Si no está corriendo, todo sigue
REM funcionando con la consulta periódica (los avisos tardan unos segundos más).
cd /d "%~dp0"
set XDEBUG_MODE=off
title Dulceria - Tiempo real (no cerrar)
echo Tiempo real iniciado en el puerto 8080. No cierres esta ventana.
C:\wamp64\bin\php\php8.5.0\php.exe artisan reverb:start
pause
