#!/bin/bash
# Starts the web server on port 8099. Runs at every Codespace start, and you can run it by hand any time.
cd "$(dirname "$0")/.."
mkdir -p storage/logs storage/uploads storage/trash
# The URL in config.php depends on this Codespace's name, so refresh it at each start.
cp .devcontainer/config.demo.php config.php
# Create the demo database if setup did not finish.
[ -f storage/demo.sqlite ] || { php bin/install.php && php bin/seed-demo.php && php bin/seed-demo-activity.php; }
pkill -f "php -S 0.0.0.0:8099" 2>/dev/null || true
sleep 1
# setsid keeps the server alive after this script ends.
PHP_CLI_SERVER_WORKERS=4 setsid nohup php -S 0.0.0.0:8099 -t public > storage/logs/server.log 2>&1 < /dev/null &
sleep 2
if curl -s -o /dev/null http://127.0.0.1:8099/; then echo "Server is running on port 8099."; else echo "Server did not start. See storage/logs/server.log"; fi
