#!/bin/sh
# وقت بناء الصورة: القاعدة والجداول والصيدليات الوهمية الجاهزة
set -e
. docker/demo/db-up.sh
mariadb -e "CREATE DATABASE erp_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
            CREATE USER 'www-data'@'localhost' IDENTIFIED VIA unix_socket;
            GRANT ALL PRIVILEGES ON erp_demo.* TO 'www-data'@'localhost';"
chown -R www-data:www-data storage bootstrap/cache
run() { setpriv --reuid=www-data --regid=www-data --clear-groups php artisan "$@"; }
export APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
run migrate --force
run demo:maintain
rm -rf storage/framework/cache/data/*
mariadb-admin shutdown
