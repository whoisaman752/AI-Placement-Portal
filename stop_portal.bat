@echo off
echo ==================================================
echo Stopping CollegeConnect Placement Portal Services
echo ==================================================

echo Stopping Python AI Engine...
for /f "tokens=5" %%a in ('netstat -ano ^| findstr :5000') do taskkill /F /PID %%a 2>nul

echo All services handled.
