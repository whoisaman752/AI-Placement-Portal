@echo off
title CollegeConnect AI Service (Port 5000)
cd /d "%~dp0"
echo Starting CollegeConnect Python AI Service on http://127.0.0.1:5000 ...
python app.py
pause
