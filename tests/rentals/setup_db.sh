#!/bin/sh
# Builds the scratch database wmsu_s8_test: base schema + seed, migration-010 stand-in, migration 011 (twice).
# usage: sh tests/rentals/setup_db.sh /path/to/wmsu_garment_shop.sql
set -e
ROOT=$(cd "$(dirname "$0")/../.." && pwd)
mysql -uroot -e "DROP DATABASE IF EXISTS wmsu_s8_test; CREATE DATABASE wmsu_s8_test CHARACTER SET utf8mb4"
sed 's/wmsu_garment_shop/wmsu_s8_test/g' "$1" | mysql -uroot
mysql -uroot wmsu_s8_test < "$ROOT/tests/rentals/schema_010_stub.sql"
for i in 1 2; do sed 's/wmsu_garment_shop/wmsu_s8_test/g' "$ROOT/database/migrations/011_rentals_area_and_switches.sql" | mysql -uroot; done
echo "scratch database ready"
