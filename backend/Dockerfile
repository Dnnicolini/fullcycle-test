FROM composer:2 AS composer

FROM php:8.4-apache AS runtime

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl git libpq-dev librabbitmq-dev unzip \
    && docker-php-ext-install -j"$(nproc)" pcntl pdo_pgsql \
    && printf '\n' | pecl install amqp-2.2.0 \
    && docker-php-ext-enable amqp \
    && a2enmod rewrite \
    && a2disconf other-vhosts-access-log \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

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
cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
SH

FROM runtime

WORKDIR /var/www/arctron
COPY . .

RUN COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_CACHE_DIR=/tmp/arctron-composer composer install --no-interaction --prefer-dist --no-progress --no-scripts --optimize-autoloader \
    && rm -rf /tmp/arctron-composer \
    && mkdir -p var/cache var/log \
    && chown -R www-data:www-data var
