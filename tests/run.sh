#!/bin/sh
# Fresh database, demo data, then the API test.
cd "$(dirname "$0")/.." || exit 1
rm -f storage/test.sqlite storage/test.sqlite-wal storage/test.sqlite-shm
php bin/install.php >/dev/null && php bin/seed-demo.php >/dev/null && python3 tests/e2e_api.py && python3 tests/e2e_pin.py
