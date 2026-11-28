@echo off
setlocal enabledelayedexpansion
title SREMS Project Launcher

set "ROOT=D:\SREMS"
set "PHP=E:\php84\php.exe"
set "MYSQL_BIN=C:\xampp\mysql\bin\mysqld.exe"

echo ===================================================
echo     Smart Real Estate Management System (SREMS)
echo ===================================================
echo.

if not exist "%PHP%" (
    echo [ERROR] PHP 8.4 not found at %PHP%.
    pause
    exit /b 1
)

if not exist "%ROOT%\backend\artisan" (
    echo [ERROR] Laravel backend not found at %ROOT%\backend.
    pause
    exit /b 1
)

if not exist "%ROOT%\frontend\package.json" (
    echo [ERROR] React frontend not found at %ROOT%\frontend.
    pause
    exit /b 1
)

:: Step 1: Check and Start MySQL
echo [1/4] Checking MySQL Database Service...
netstat -ano | findstr /R /C:":3306 .*LISTENING" >nul
if errorlevel 1 (
    echo MySQL is not running on port 3306. Attempting to start...
    if exist "%MYSQL_BIN%" (
        start "" "%MYSQL_BIN%" --defaults-file="C:\xampp\mysql\bin\my.ini" --standalone
        timeout /t 3 /nobreak >nul
    ) else (
        echo [WARNING] Could not find MySQL at %MYSQL_BIN%.
        echo Please open XAMPP Control Panel and start MySQL manually.
    )
) else (
    echo [OK] MySQL is running on port 3306.
)

:: Step 2: Auto Run Migrations and Storage Link
echo.
echo [2/4] Running database migrations and storage link...
cd /d "%ROOT%\backend"
"%PHP%" artisan migrate --force
"%PHP%" artisan storage:link >nul 2>&1

:: Step 3: Start Backend
echo.
echo [3/4] Checking Laravel Backend...
netstat -ano | findstr /R /C:":8000 .*LISTENING" >nul
if errorlevel 1 (
    echo Starting Laravel backend on http://127.0.0.1:8000 ...
    start "SREMS Backend (Port 8000)" cmd.exe /k "cd /d %ROOT%\backend && %PHP% artisan serve --host=127.0.0.1 --port=8000"
) else (
    echo [OK] Backend port 8000 is already active.
)

:: Step 4: Start Frontend
echo.
echo [4/4] Checking React Frontend...
netstat -ano | findstr /R /C:":5173 .*LISTENING" >nul
if errorlevel 1 (
    echo Starting React frontend on http://localhost:5173 ...
    start "SREMS Frontend (Port 5173)" cmd.exe /k "cd /d %ROOT%\frontend && npm run dev"
) else (
    echo [OK] Frontend port 5173 is already active.
)

echo.
echo Waiting 5 seconds for application startup...
timeout /t 5 /nobreak >nul
start "" "http://localhost:5173/"

echo.
echo ===================================================
echo [SUCCESS] SREMS is running!
echo Frontend: http://localhost:5173/
echo Backend:  http://127.0.0.1:8000
echo ===================================================
echo Keep the backend and frontend terminal windows open.
echo.
pause
