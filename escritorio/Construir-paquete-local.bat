@echo off
REM (En pausa) Arma el paquete del MODO LOCAL, con PHP y base de datos propia, en la carpeta dist\
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0construir.ps1"
pause
