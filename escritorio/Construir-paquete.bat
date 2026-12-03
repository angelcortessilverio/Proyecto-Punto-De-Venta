@echo off
REM Arma los paquetes de instalacion en la carpeta dist\ (doble clic).
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0construir.ps1"
pause
