@echo off
setlocal
cd /d "%~dp0"
chcp 65001 >nul
where php >nul 2>nul
if errorlevel 1 goto falta
if exist vendor\autoload.php goto preparar
call composer install --no-interaction
if errorlevel 1 goto error
:preparar
php herramientas/verificar_entorno.php
if errorlevel 1 goto error
php database/inicializar_registros.php
if errorlevel 1 goto error
echo.
echo Abre http://127.0.0.1:18766
echo Mantén esta ventana abierta. Ctrl+C para terminar.
php -S 127.0.0.1:18766 -t public
if errorlevel 1 goto error
goto fin
:falta
echo Instala PHP 8.3 o posterior y agrégalo al PATH.
:error
echo Revisa el mensaje anterior.
pause
exit /b 1
:fin
