@echo off
REM Abre el punto de venta en una ventana de Edge que imprime los tickets DIRECTO,
REM sin preguntar, en la impresora predeterminada de Windows (debe ser la de tickets).
REM
REM - Usa su propio perfil (carpeta DulceriaPOS), así no afecta tu Edge normal:
REM   en ESE Edge normal siguen saliendo los cuadros de impresión de siempre.
REM - Solo úsalo para el mostrador: todo lo que se imprima desde esta ventana saldrá en la impresora de tickets.
REM - La primera vez te pedirá iniciar sesión; después queda guardada.
start "" "C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe" --kiosk-printing --user-data-dir="%LOCALAPPDATA%\DulceriaPOS" --app=http://localhost/dulceria/panel/venta
