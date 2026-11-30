ARG DEBIAN_SUITE=trixie
FROM php:8.4-apache-${DEBIAN_SUITE} AS apache

RUN a2enmod rewrite
COPY docker/php/vhost.conf /etc/apache2/sites-available/000-default.conf
WORKDIR /var/www/html

FROM apache AS extensions

RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev libicu-dev libzip-dev libonig-dev libxml2-dev unzip git \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip mbstring opcache dom xml xmlwriter simplexml \
    && rm -rf /var/lib/apt/lists/*

FROM extensions AS build

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Resolve the packages that own the libraries used by the official PHP build.
# This also accounts for different library package names across Debian releases.
RUN ldd /usr/local/bin/php /usr/lib/apache2/modules/libphp.so /usr/local/lib/php/extensions/*/*.so > /tmp/php-linkage \
    && awk '$2 == "=>" && $3 == "not" { exit 1 } \
        $2 == "=>" && $3 ~ /^\// { path = $3; sub(/^\/(usr\/)?/, "*", path); print path }' /tmp/php-linkage > /tmp/php-libraries \
    && sort -u /tmp/php-libraries | xargs -r dpkg-query --search > /tmp/php-library-owners \
    && sed -nE 's/^([[:alnum:]+.-]+)(:[[:alnum:]-]+)?: \/.*/\1/p' /tmp/php-library-owners | sort -u > /tmp/php-runtime-packages \
    && test -s /tmp/php-runtime-packages

ENV APP_ENV=prod APP_DEBUG=0 DEFAULT_URI=http://localhost

COPY app/composer.json app/composer.lock app/symfony.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-scripts --prefer-dist --no-progress --no-autoloader

COPY app/assets/ assets/
COPY app/bin/console bin/console
COPY app/config/ config/
COPY app/importmap.php ./
COPY app/migrations/ migrations/
COPY app/public/index.php public/index.php
COPY app/src/ src/
COPY app/templates/ templates/
COPY app/translations/ translations/
RUN touch .env \
    && COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --classmap-authoritative --no-interaction --no-scripts \
    && php bin/console importmap:install --no-interaction \
    && php bin/console asset-map:compile --no-interaction \
    && rm -rf var

FROM debian:${DEBIAN_SUITE}-slim AS production

LABEL org.opencontainers.image.source="https://github.com/EcceAlgo/opervia" \
      org.opencontainers.image.title="Opervia" \
      org.opencontainers.image.description="Gestion des prestations de nettoyage"

ENV PHP_INI_DIR=/usr/local/etc/php \
    APP_ENV=prod \
    APP_DEBUG=0 \
    DEFAULT_URI=http://localhost \
    MAILER_DSN=null://null \
    MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0

RUN --mount=type=bind,from=build,source=/tmp/php-runtime-packages,target=/tmp/php-runtime-packages \
    apt-get update \
    && apt-get upgrade -y --no-install-recommends \
    && xargs -a /tmp/php-runtime-packages apt-get install -y --no-install-recommends apache2 ca-certificates \
    && rm -rf /var/lib/apt/lists/*

COPY --from=apache /usr/local/bin/php /usr/local/bin/apache2-foreground /usr/local/bin/docker-php-entrypoint /usr/local/bin/
COPY --from=apache /usr/lib/apache2/modules/libphp.so /usr/lib/apache2/modules/libphp.so
COPY --from=apache /etc/apache2/mods-available/php.load /etc/apache2/mods-available/php.load
COPY --from=apache /etc/apache2/conf-available/docker-php.conf /etc/apache2/conf-available/docker-php.conf
COPY --from=apache /etc/apache2/sites-available/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY --from=extensions /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=extensions /usr/local/etc/php/ /usr/local/etc/php/

WORKDIR /var/www/html
COPY --from=build /var/www/html/ ./
RUN a2dismod mpm_event \
    && a2enmod mpm_prefork php rewrite \
    && a2enconf docker-php \
    && ln -sf /dev/stdout /var/log/apache2/access.log \
    && ln -sf /dev/stdout /var/log/apache2/other_vhosts_access.log \
    && ln -sf /dev/stderr /var/log/apache2/error.log \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' 'variables_order=EGPCS' > "$PHP_INI_DIR/conf.d/99-opervia-production.ini" \
    && install -d -o www-data -g www-data -m 0750 var var/cache var/log \
    && apache2ctl configtest

EXPOSE 80
STOPSIGNAL SIGWINCH
ENTRYPOINT ["docker-php-entrypoint"]
CMD ["apache2-foreground"]

# The development Compose file uses the final stage and its source bind mount.
FROM extensions AS development
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
