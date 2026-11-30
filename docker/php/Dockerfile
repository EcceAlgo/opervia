FROM php:8.4-apache AS base

RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev \
    libicu-dev \
    libzip-dev \
    libonig-dev \
    libxml2-dev \
    unzip \
    git \
    && docker-php-ext-install -j$(nproc) \
        pdo_pgsql \
        intl \
        zip \
        mbstring \
        opcache \
        dom \
        xml \
        xmlwriter \
        simplexml \
    && rm -rf /var/lib/apt/lists/*

RUN a2enmod rewrite

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY docker/php/vhost.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html

FROM base AS production

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    DEFAULT_URI=http://localhost \
    MAILER_DSN=null://null \
    MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=0

COPY app/composer.json app/composer.lock app/symfony.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-scripts --prefer-dist --no-progress --no-autoloader

COPY app/ ./
RUN touch .env \
    && COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --classmap-authoritative --no-interaction --no-scripts \
    && php bin/console importmap:install --no-interaction \
    && php bin/console asset-map:compile --no-interaction \
    && mkdir -p var/cache var/log \
    && chown -R www-data:www-data var

# Docker Compose uses the bind-mounted development stage by default.
FROM base AS development
