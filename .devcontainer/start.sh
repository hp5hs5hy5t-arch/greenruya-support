#!/bin/bash
# Runs every time the Codespace starts: the web server on port 8099.
cd "$(dirname "$0")/.."
# The URL in config.php depends on this Codespace's name, so refresh it at each start.
cp .devcontainer/config.demo.php config.php
pkill -f "php -S 0.0.0.0:8099" 2>/dev/null || true
PHP_CLI_SERVER_WORKERS=4 nohup php -S 0.0.0.0:8099 -t public > storage/logs/server.log 2>&1 &
echo "Server started on port 8099."
