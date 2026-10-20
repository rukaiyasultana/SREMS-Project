@echo off
setlocal
title SREMS Project Launcher

set "ROOT=D:\BAUST\Rukaiya Project\Web Sessional\SREMS"
set "PHP=C:\Users\HK Technology\AppData\Local\Programs\PHP84\php.exe"

echo ========================================
echo   Smart Real Estate Management System
echo ========================================
echo.

if not exist "%PHP%" (
    echo ERROR: PHP executable not found.
    pause
    exit /b 1
)

if not exist "%ROOT%\backend\artisan" (
    echo ERROR: Laravel backend not found.
    pause
    exit /b 1
)

if not exist "%ROOT%\frontend\package.json" (
    echo ERROR: React frontend not found.
    pause
    exit /b 1
)

cd /d "%ROOT%"

netstat -ano | findstr /R /C:":8000 .*LISTENING" >nul
if errorlevel 1 (
    echo Starting Laravel backend...
    start "SREMS Backend" /D "%ROOT%\backend" "%PHP%" artisan serve --host=127.0.0.1 --port=8000
) else (
    echo Backend port 8000 is already in use. Skipping startup.
)

netstat -ano | findstr /R /C:":5173 .*LISTENING" >nul
if errorlevel 1 (
    echo Starting React frontend...
    start "SREMS Frontend" /D "%ROOT%\frontend" cmd.exe /k "npm run dev"
) else (
    echo Frontend port 5173 is already in use. Skipping startup.
)

echo.
echo Waiting for the application...
timeout /t 8 /nobreak >nul
start "" "http://localhost:5173/"

echo.
echo SREMS launcher finished.
echo Frontend: http://localhost:5173/
echo Backend:  http://127.0.0.1:8000
echo Keep the server windows open while using SREMS.
echo.
pause
