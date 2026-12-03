@echo off
REM Crea el acceso directo "El Ofertón" en el escritorio de Windows.
powershell -NoProfile -ExecutionPolicy Bypass -Command "$s=(New-Object -ComObject WScript.Shell).CreateShortcut([Environment]::GetFolderPath('Desktop')+'\El Oferton.lnk'); $s.TargetPath='%~dp0El-Oferton.bat'; $s.WorkingDirectory='%~dp0'; $s.WindowStyle=7; $s.IconLocation='%~dp0icono.ico'; $s.Save()"
echo Listo: se creo el acceso directo "El Oferton" en el escritorio.
pause
