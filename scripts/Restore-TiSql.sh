#!/bin/sh
# One-time restore to a NEW database on the existing Docker server.
set -eu
target=mantenimientos_ti_sgi
export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
exists=$(mariadb -uroot -Nse "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='$target'")
[ "$exists" = 0 ] || { echo 'Target already exists; no overwrite or retry.' >&2; exit 1; }
user="restore_$(head -c 8 /dev/urandom | od -An -tx1 | tr -d ' \n')"
password=$(head -c 32 /dev/urandom | base64 | tr -d '\n')
mariadb -uroot -e "CREATE DATABASE $target CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE USER '$user'@'localhost' IDENTIFIED BY '$password'; GRANT ALL PRIVILEGES ON $target.* TO '$user'@'localhost';"
export MARIADB_USER="$user" MARIADB_PASSWORD="$password" MARIADB_DATABASE="$target"
# Existing restore helper checks that the target has zero tables.
sh /tmp/ti-restore-helper.sh < /tmp/ti-source.sql
MYSQL_PWD="$password" mariadb-check --user="$user" "$target"
export MYSQL_PWD="$MARIADB_ROOT_PASSWORD"
mariadb -uroot -e "GRANT ALL PRIVILEGES ON $target.* TO 'mantenimientos'@'%'; DROP USER '$user'@'localhost';"
echo 'Restore completed on isolated database; application connection unchanged.'
