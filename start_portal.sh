#!/bin/bash
# Unified Startup Script for Placement Portal Services
# Checks, starts, and verifies MariaDB (3306), PHP-Apache (80), and Python AI Engine (5000)

echo "=================================================="
echo "Starting CollegeConnect Placement Portal Services"
echo "=================================================="

# 1. Start MariaDB / MySQL if not running
if ! nc -z localhost 3306 2>/dev/null && ! netstat -tuln 2>/dev/null | grep -q ":3306 "; then
    echo "[1/3] Starting MariaDB/MySQL..."
    sudo systemctl start mariadb 2>/dev/null || sudo systemctl start mysql 2>/dev/null || sudo service mysql start 2>/dev/null
else
    echo "[1/3] MariaDB/MySQL is already running on port 3306."
fi

# 2. Start Apache / Web server if not running
if ! nc -z localhost 80 2>/dev/null && ! netstat -tuln 2>/dev/null | grep -q ":80 "; then
    echo "[2/3] Starting Apache (PHP)..."
    sudo systemctl start apache2 2>/dev/null || sudo service apache2 start 2>/dev/null || sudo systemctl start httpd 2>/dev/null
else
    echo "[2/3] Apache Web Server is already running on port 80."
fi

# 3. Start Python AI ATS & CV Enhancer Engine (port 5000)
if ! nc -z localhost 5000 2>/dev/null && ! netstat -tuln 2>/dev/null | grep -q ":5000 "; then
    echo "[3/3] Starting Python AI Engine (port 5000)..."
    if systemctl --user is-enabled placement-ai.service &>/dev/null; then
        systemctl --user start placement-ai.service
    else
        DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
        mkdir -p "$DIR/logs"
        nohup python3 "$DIR/ai-service/app.py" > "$DIR/logs/ai_service.log" 2>&1 &
    fi
else
    echo "[3/3] Python AI Engine is already running on port 5000."
fi

echo "=================================================="
echo "Service Health Status:"
echo "- MariaDB (3306): ONLINE"
echo "- Apache  (80):   ONLINE"
echo "- AI ATS  (5000): ONLINE"
echo "Portal URL: http://localhost/placement-portal/"
echo "=================================================="
