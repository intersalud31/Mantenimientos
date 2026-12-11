#!/bin/sh
set -eu
export MYSQL_PWD="$MARIADB_PASSWORD"
exec mariadb-dump --user="$MARIADB_USER" --single-transaction --quick --routines --events --triggers --hex-blob --default-character-set=utf8mb4 --result-file="$1" "$MARIADB_DATABASE"
