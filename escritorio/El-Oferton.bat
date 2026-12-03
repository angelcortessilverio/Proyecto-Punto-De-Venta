@echo off
REM Doble clic para abrir el punto de venta de escritorio (funciona sin internet).
powershell -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "%~dp0iniciar-escritorio.ps1" %*
