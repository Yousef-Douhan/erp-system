#!/bin/sh
# تشغيل MariaDB في الخلفية والانتظار حتى تجهز
mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld
mariadbd --user=mysql >/tmp/mariadb.log 2>&1 &
i=0
until mariadb-admin ping >/dev/null 2>&1; do
    i=$((i + 1))
    [ "$i" -gt 120 ] && { cat /tmp/mariadb.log; exit 1; }
    sleep 0.5
done
