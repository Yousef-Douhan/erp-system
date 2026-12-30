# صورة النسخة التجريبية فقط: التطبيق + MariaDB في حاوية واحدة، ببيانات وهمية تُبنى داخل الصورة.
# كل إعادة تشغيل ترجع لنفس البداية النظيفة. لا تستخدمها لصيدلية حقيقية (راجع docs/DEPLOYMENT.md).
#   docker build -f docker/demo/Dockerfile -t erp-demo . && docker run -p 8080:8080 erp-demo

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npm run build

FROM ubuntu:24.04
ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update \
 && apt-get install -y --no-install-recommends ca-certificates mariadb-server unzip \
    apache2 libapache2-mod-php8.3 php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-bcmath php8.3-intl php8.3-zip php8.3-gd php8.3-curl \
 && a2enmod rewrite \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY . .
COPY --from=assets /app/public/build public/build
COPY docker/demo/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/demo/mariadb.cnf /etc/mysql/mariadb.conf.d/99-demo.cnf
COPY docker/demo/php.ini /etc/php/8.3/apache2/conf.d/99-demo.ini
COPY docker/demo/env .env

RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
 && composer dump-autoload --optimize --no-dev \
 && php artisan route:cache && php artisan view:cache \
 && sh docker/demo/build-db.sh \
 && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 8080
CMD ["sh", "docker/demo/start.sh"]
