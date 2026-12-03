@echo off
REM Doble clic para abrir El Oferton (el sistema en linea, en su propia ventana; imprime tickets directo).
powershell -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "%~dp0abrir-web.ps1" %*
