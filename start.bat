@echo off
rem Запуск сайта на встроенном сервере PHP. Сайт открывается и с телефона в той же сети.
rem Порт по умолчанию 8000, другой можно передать первым параметром: start.bat 8090
rem Без расширения GD сервер не запускается: без него сайт отдаёт фото в полном размере.
chcp 65001 >nul
setlocal
cd /d "%~dp0"

set "PORT=%~1"
if "%PORT%"=="" set "PORT=8000"

where php >nul 2>nul
if errorlevel 1 goto no_php

rem GD уже включён в php.ini — дополнительные настройки не нужны.
set "PHP_ARGS="
php -r "exit(extension_loaded('gd') ? 0 : 1);" >nul 2>nul
if not errorlevel 1 goto run

rem Иначе подключаем GD из папки ext рядом с php.exe. Где лежит php.exe, PHP сообщает сам.
for /f "usebackq delims=" %%D in (`php -r "echo dirname(realpath(PHP_BINARY));"`) do set "PHP_DIR=%%D"
set PHP_ARGS=-d "extension_dir=%PHP_DIR%\ext" -d extension=gd
php %PHP_ARGS% -r "exit(extension_loaded('gd') ? 0 : 1);" >nul 2>nul
if errorlevel 1 goto no_gd

:run
echo.
echo   На этом компьютере:  http://localhost:%PORT%
echo   С телефона (тот же Wi-Fi), обычно адрес на 192.168:
php -r "foreach (net_get_interfaces() as $i) foreach ($i['unicast'] ?? [] as $a) if (($a['family'] ?? 0) === 2 && !preg_match('/^(127|169\.254)\./', $a['address'])) echo '    http://', $a['address'], ':', getenv('PORT'), PHP_EOL;"
echo   Телефон должен открывать именно http://, не https://
echo   Остановить сервер: Ctrl+C
echo.
php %PHP_ARGS% -S 0.0.0.0:%PORT% -t .
goto :eof

:no_php
echo PHP не найден. Установите PHP 8 и добавьте его в PATH, например: winget install PHP.PHP.8.4
pause
exit /b 1

:no_gd
echo Не найдено расширение PHP GD, сервер не запущен.
echo Без GD сайт не делает уменьшенные копии фото и отдаёт оригиналы в полном размере.
echo Проверено: php.ini и файл "%PHP_DIR%\ext\php_gd.dll"
echo Включите GD в php.ini строкой extension=gd или установите PHP вместе с этим расширением.
pause
exit /b 1
