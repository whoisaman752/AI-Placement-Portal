#!/bin/bash
# Unified Shutdown Script for Placement Portal Services

echo "=================================================="
echo "Stopping CollegeConnect Placement Portal Services"
echo "=================================================="

# 1. Stop Python AI ATS Service
echo "[1/3] Stopping Python AI Engine (port 5000)..."
if systemctl --user is-active placement-ai.service &>/dev/null; then
    systemctl --user stop placement-ai.service
else
    pkill -f "ai-service/app.py" 2>/dev/null || true
fi

# 2. Stop Apache Web Server
echo "[2/3] Stopping Apache..."
sudo systemctl stop apache2 2>/dev/null || sudo service apache2 stop 2>/dev/null || true

# 3. Stop MariaDB
echo "[3/3] Stopping MariaDB/MySQL..."
sudo systemctl stop mariadb 2>/dev/null || sudo service mysql stop 2>/dev/null || true

echo "All services stopped."
