# YooperGEDView on the official PHP 8.3 image. Development status: see docs/ROADMAP.md before exposing this anywhere.
FROM composer:2@sha256:5b2137f112f939a92788ceb5e55f54859d9dbf467a44037cf7760bdda949f365 AS libraries
WORKDIR /build
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --ignore-platform-reqs

FROM php:8.3-apache@sha256:28e8ffe3a7265b554113c252d42f1367edcc7f2d4d925f87c31b8529e1e58fcd
RUN apt-get update \
 && apt-get install -y --no-install-recommends libfreetype6-dev libjpeg62-turbo-dev libpng-dev libzip-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" calendar gd pdo_mysql zip \
 && rm -rf /var/lib/apt/lists/* \
 && a2enmod headers remoteip rewrite \
 && sed -ri 's#/var/www/html#/var/www/yooper/app#g' /etc/apache2/sites-available/000-default.conf

# The one address whose word is taken for who the visitor is and whether they used HTTPS: a reverse proxy in
# front of this container. By default only the container itself. See docker/apache.conf.
ENV TRUSTED_PROXY=127.0.0.1
COPY docker/apache.conf /etc/apache2/conf-enabled/zz-yooper.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-yooper.ini
WORKDIR /var/www/yooper
COPY --from=libraries /build/vendor ./vendor
COPY src/ ./src/
COPY bin/ ./bin/
COPY app/ ./app/
# Settings come from the environment (src/Site/SiteSettings.php lists them). Code is owned by root so the web server
# cannot change it; only index/ (settings, logs, exports) and media/ (uploads) are writable.
RUN chown -R root:root /var/www/yooper && chmod -R go-w /var/www/yooper \
 && chown -R www-data:www-data app/index app/media

# The health check asks Apache for a static file: it must not depend on a tree being loaded.
HEALTHCHECK --interval=30s --timeout=10s --retries=5 CMD curl -fsS -o /dev/null http://127.0.0.1/GPL.txt
