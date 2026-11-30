FROM php:8.4-apache-trixie AS apache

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

FROM apache AS production

LABEL org.opencontainers.image.source="https://github.com/EcceAlgo/opervia" \
      org.opencontainers.image.title="Opervia" \
      org.opencontainers.image.description="Gestion des prestations de nettoyage"

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    DEFAULT_URI=http://localhost \
    MAILER_DSN=null://null \
    MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0

RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq5 libicu76 libzip5 libonig5 libxml2 \
    && rm -rf /var/lib/apt/lists/* \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' 'variables_order=EGPCS' > "$PHP_INI_DIR/conf.d/99-opervia-production.ini"

COPY --from=extensions /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=extensions /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/
COPY --from=build /var/www/html/ ./
RUN install -d -o www-data -g www-data -m 0750 var var/cache var/log

# The development Compose file uses the final stage and its source bind mount.
FROM extensions AS development
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
