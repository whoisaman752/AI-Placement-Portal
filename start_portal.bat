@echo off
echo ==================================================
echo Starting CollegeConnect Placement Portal Services
echo ==================================================

echo [1/3] Checking MySQL / MariaDB on port 3306...
netstat -ano | findstr :3306 >nul
if %errorlevel% neq 0 (
    echo Starting MySQL from XAMPP...
    if exist C:\xampp\mysql_start.bat (
        start /b C:\xampp\mysql_start.bat
    )
) else (
    echo MySQL is already running on port 3306.
)

echo [2/3] Checking Apache on port 80...
netstat -ano | findstr :80 >nul
if %errorlevel% neq 0 (
    echo Starting Apache from XAMPP...
    if exist C:\xampp\apache_start.bat (
        start /b C:\xampp\apache_start.bat
    )
) else (
    echo Apache is already running on port 80.
)

echo [3/3] Checking Python AI Engine on port 5000...
netstat -ano | findstr :5000 >nul
if %errorlevel% neq 0 (
    echo Starting Python AI Engine on port 5000...
    start /b python "%~dp0ai-service\app.py"
) else (
    echo Python AI Engine is already running on port 5000.
)

echo ==================================================
echo CollegeConnect Portal Services are ready!
echo URL: http://localhost/placement-portal/cv-enhancer.php
echo ==================================================
