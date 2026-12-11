#!/bin/sh
set -eu
export MYSQL_PWD="$MARIADB_PASSWORD"
count=$(mariadb --user="$MARIADB_USER" --batch --skip-column-names "$MARIADB_DATABASE" -e 'SHOW TABLES' | wc -l)
[ "$count" = 0 ] || { echo 'Import refused: target is not empty.' >&2; exit 1; }
exec mariadb --user="$MARIADB_USER" "$MARIADB_DATABASE"
