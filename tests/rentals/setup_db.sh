#!/bin/sh
# Builds the scratch database wmsu_s8_test: base schema + seed, REAL migration 010 (copy), 011, 012 (each twice).
# usage: sh tests/rentals/setup_db.sh /path/to/wmsu_garment_shop.sql
set -e
ROOT=$(cd "$(dirname "$0")/../.." && pwd)
SQL="s/wmsu_garment_shop/wmsu_s8_test/g"
mysql -uroot -e "DROP DATABASE IF EXISTS wmsu_s8_test; CREATE DATABASE wmsu_s8_test CHARACTER SET utf8mb4"
sed "$SQL" "$1" | mysql -uroot
for i in 1 2; do
  sed "$SQL" "$ROOT/tests/rentals/010_real_copy.sql" | mysql -uroot
  sed "$SQL" "$ROOT/database/migrations/011_rentals_area_and_switches.sql" | mysql -uroot
  sed "$SQL" "$ROOT/database/migrations/012_toga_graduation_dates_by_course.sql" | mysql -uroot
done
echo "scratch database ready"
