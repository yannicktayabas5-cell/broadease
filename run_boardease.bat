@echo off
setlocal
cd /d "%~dp0"
set "BOARDEASE_DB_DRIVER=sqlite"

set "PHP_EXE=php"
where php >nul 2>nul
if errorlevel 1 (
    if exist "C:\xampp\php\php.exe" (
        set "PHP_EXE=C:\xampp\php\php.exe"
    ) else (
        echo PHP was not found. Install PHP or XAMPP, then try again.
        pause
        exit /b 1
    )
)

"%PHP_EXE%" -r "if (!extension_loaded('pdo_sqlite')) { fwrite(STDERR, 'PHP PDO_SQLite extension is required.' . PHP_EOL); exit(1); }"
if errorlevel 1 (
    pause
    exit /b 1
)

set "PORT=8001"
set "LAN_IP="
set "LAN_IP_FILE=%TEMP%\BoardEase-lan-ip-%RANDOM%.txt"
powershell.exe -NoProfile -Command "$config = Get-NetIPConfiguration; foreach ($adapter in $config) { if ($adapter.NetAdapter.Status -eq 'Up' -and $adapter.IPv4DefaultGateway) { foreach ($address in $adapter.IPv4Address) { if ($address.IPAddress -notlike '169.254.*') { $address.IPAddress; exit } } } }" > "%LAN_IP_FILE%" 2>nul
if exist "%LAN_IP_FILE%" (
    set /p LAN_IP=<"%LAN_IP_FILE%"
    del "%LAN_IP_FILE%" >nul 2>nul
)

if defined LAN_IP (
    set "BOARDEASE_BASE_URL=http://%LAN_IP%:%PORT%"
) else (
    set "LAN_IP=127.0.0.1"
    set "BOARDEASE_BASE_URL=http://127.0.0.1:%PORT%"
)

echo On this laptop: http://127.0.0.1:%PORT%
echo Local database: SQLite (boardease.sqlite)
if "%LAN_IP%"=="127.0.0.1" (
    echo No active LAN IPv4 address was found. Other devices cannot connect yet.
) else (
    echo On this network: %BOARDEASE_BASE_URL%
    echo Connect another device to the same trusted Wi-Fi/LAN and enter the network address above.
)
echo Keep this window open while using the app. Press Ctrl+C to stop.
start "" "%BOARDEASE_BASE_URL%/"
"%PHP_EXE%" -S 0.0.0.0:%PORT% -t "%~dp0"

echo.
echo The BoardEase server has stopped.
pause
