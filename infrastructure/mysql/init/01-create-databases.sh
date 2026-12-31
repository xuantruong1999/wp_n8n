#!/bin/sh
# Runs once, when the MySQL data volume is empty. All five databases are created
# up front so later stages never need a volume reset.
# Passwords come from the container environment and are never written to disk here.
set -eu

create_db() {
    db="$1"
    user="$2"
    pass="$3"
    MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql --protocol=socket -uroot <<SQL
CREATE DATABASE IF NOT EXISTS \`${db}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER IF NOT EXISTS '${user}'@'%' IDENTIFIED BY '${pass}';
GRANT ALL PRIVILEGES ON \`${db}\`.* TO '${user}'@'%';
SQL
}

create_db mainwp           mainwp_user  "$MAINWP_DB_PASSWORD"
create_db wordpress01      wp01_user    "$WP01_DB_PASSWORD"
create_db wordpress02      wp02_user    "$WP02_DB_PASSWORD"
create_db wordpress03      wp03_user    "$WP03_DB_PASSWORD"
create_db wayback_recovery wayback_user "$WAYBACK_DB_PASSWORD"
