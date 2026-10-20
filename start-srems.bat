
@echo off
title SREMS Project Launcher

echo ========================================
echo   Smart Real Estate Management System
echo ========================================
echo.

set "ROOT=D:\BAUST\Rukaiya Project\Web Sessional\SREMS"
set "PHP=C:\Users\HK Technology\AppData\Local\Programs\PHP84\php.exe"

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

start "SREMS Backend" cmd /k "cd /d "%ROOT%\backend" && "%PHP%" artisan serve --host=127.0.0.1 --port=8000"

start "SREMS Frontend" cmd /k "cd /d "%ROOT%\frontend" && npm run dev"

timeout /t 5 /nobreak >nul
start "" "http://localhost:5173/"

echo.
echo SREMS startup commands have been launched.
echo Backend:  http://127.0.0.1:8000
echo Frontend: http://localhost:5173/
echo.
echo Keep both server windows open while using SREMS.
