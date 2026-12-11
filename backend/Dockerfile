FROM composer:2 AS composer

FROM php:8.4-apache AS extensions

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev librabbitmq-dev \
    && docker-php-ext-install -j"$(nproc)" pcntl pdo_pgsql \
    && printf '\n' | pecl install amqp-2.2.0 \
    && docker-php-ext-enable amqp \
    && rm -rf /var/lib/apt/lists/*

FROM php:8.4-apache AS runtime-base

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl libpq5 librabbitmq4 \
    && a2enmod rewrite \
    && a2disconf other-vhosts-access-log \
    && rm -rf /var/lib/apt/lists/*

COPY --from=extensions /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=extensions /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

RUN <<'SH'
cat > /etc/apache2/sites-available/000-default.conf <<'CONF'
<VirtualHost *:80>
    DocumentRoot /var/www/arctron/public
    LogFormat "%t %m %<U %>s %D" arctron
    CustomLog ${APACHE_LOG_DIR}/access.log arctron
    ErrorLog ${APACHE_LOG_DIR}/error.log
    <Directory /var/www/arctron/public>
        AllowOverride None
        Options -Indexes
        Require all granted
        CGIPassAuth On
        RewriteEngine On
        RewriteCond %{REQUEST_FILENAME} !-f
        RewriteRule ^ index.php [END]
        LimitRequestBody 1048576
    </Directory>
</VirtualHost>
CONF
cat > /etc/apache2/conf-available/z-arctron-hardening.conf <<'CONF'
ServerTokens Prod
ServerSignature Off
CONF
a2enconf z-arctron-hardening
cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
printf '\nexpose_php = Off\n' >> "$PHP_INI_DIR/php.ini"
SH

FROM extensions AS vendor-prod

RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/arctron
COPY composer.json composer.lock ./
COPY src ./src
RUN COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_CACHE_DIR=/tmp/arctron-composer \
    composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts --optimize-autoloader \
    && rm -rf /tmp/arctron-composer

FROM runtime-base AS test

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/arctron
COPY . .
RUN COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_CACHE_DIR=/tmp/arctron-composer \
    composer install --no-interaction --prefer-dist --no-progress --no-scripts --optimize-autoloader \
    && rm -rf /tmp/arctron-composer \
    && mkdir -p var/cache var/log \
    && chown -R www-data:www-data var

FROM runtime-base AS runtime

WORKDIR /var/www/arctron
COPY bin ./bin
COPY config ./config
COPY migrations ./migrations
COPY public ./public
COPY src ./src
COPY composer.json composer.lock openapi.yaml ./
COPY --from=vendor-prod /var/www/arctron/vendor ./vendor

RUN mkdir -p var/cache var/log \
    && chown -R www-data:www-data var
