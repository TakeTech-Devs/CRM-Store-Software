@echo off
title RightAid Store
color 0A

:: The project lives in <XAMPP>\htdocs\RightAid\CRM-Store-Software,
:: so the XAMPP folder it is running from is three levels up.
set "PROJECT_DIR=%~dp0"
cd /d "%PROJECT_DIR%"
for %%I in ("%PROJECT_DIR%..\..\..") do set "XAMPP_DIR=%%~fI"

if not exist "%XAMPP_DIR%\mysql\bin\mysqld.exe" (
    echo [ERROR] XAMPP not found at %XAMPP_DIR%
    echo This folder must be inside XAMPP\htdocs\RightAid\
    pause
    exit /b 1
)

:: Start MySQL and Apache from this XAMPP (hidden). If one is already running,
:: the second copy simply exits.
echo [INFO] Starting MySQL and Apache...
powershell -NoProfile -Command "Start-Process -WindowStyle Hidden -WorkingDirectory '%XAMPP_DIR%' -FilePath '%XAMPP_DIR%\mysql\bin\mysqld.exe' -ArgumentList '--defaults-file=%XAMPP_DIR%\mysql\bin\my.ini --standalone'; Start-Process -WindowStyle Hidden -WorkingDirectory '%XAMPP_DIR%' -FilePath '%XAMPP_DIR%\apache\bin\httpd.exe'"
ping -n 6 127.0.0.1 >nul

echo [INFO] Starting RightAid Store...
echo [INFO] Opening http://127.0.0.1:8000
echo [INFO] Close this window to stop the app (MySQL and Apache keep running).
echo.

:: Open browser after 2 seconds
start /b cmd /c "ping -n 3 127.0.0.1 >nul && start http://127.0.0.1:8000"

:: Start the app using this XAMPP's PHP (keeps window open)
"%XAMPP_DIR%\php\php.exe" artisan serve
