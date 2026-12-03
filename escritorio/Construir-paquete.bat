@echo off
REM Arma el instalador de la app de escritorio (en linea) en la carpeta dist\  (doble clic).
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0construir-web.ps1"
pause
