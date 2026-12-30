#!/bin/bash
# Runs once when the Codespace is created: demo config, database, sample data.
set -e
cd "$(dirname "$0")/.."
cp -n .devcontainer/config.demo.php config.php
mkdir -p storage/logs storage/uploads storage/trash
php bin/install.php
php bin/seed-demo.php
php bin/seed-demo-activity.php
echo "Demo ready."
