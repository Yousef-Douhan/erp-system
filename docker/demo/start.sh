#!/bin/sh
set -e
export APP_KEY="${APP_KEY:-base64:$(head -c 32 /dev/urandom | base64)}"
sed -i "s/^Listen 80$//" /etc/apache2/ports.conf
sed -i "s/8080/${PORT:-8080}/g" /etc/apache2/sites-available/000-default.conf
. docker/demo/db-up.sh

# كل 10 دقائق: حذف نسخ الزوار المنتهية وتعويض الجاهزة
while sleep 600; do
    setpriv --reuid=www-data --regid=www-data --clear-groups php artisan demo:maintain || true
done &

exec apachectl -D FOREGROUND
