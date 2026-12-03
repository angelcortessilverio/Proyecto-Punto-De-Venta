@echo off
REM MODO LOCAL (en pausa): version con base de datos propia, sin internet. Hoy se usa El-Oferton.bat (sistema en linea).
powershell -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "%~dp0iniciar-escritorio.ps1" %*
