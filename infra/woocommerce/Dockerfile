FROM wordpress:cli AS cli

FROM wordpress:7.1-php8.4-apache

ARG WOOCOMMERCE_VERSION=11.3.2

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl unzip \
    && mkdir -p /opt/arctron \
    && curl --fail --silent --show-error --location --retry 3 \
        "https://downloads.wordpress.org/plugin/woocommerce.${WOOCOMMERCE_VERSION}.zip" \
        --output /opt/arctron/woocommerce.zip \
    && unzip -tq /opt/arctron/woocommerce.zip \
    && printf '%s\n' "$WOOCOMMERCE_VERSION" > /opt/arctron/woocommerce-version \
    && rm -rf /var/lib/apt/lists/* \
    && a2disconf other-vhosts-access-log \
    && sed -i 's@CustomLog .* combined@LogFormat "%t %m %U %>s %D" arctron\n\tCustomLog ${APACHE_LOG_DIR}/access.log arctron@' /etc/apache2/sites-available/000-default.conf

COPY --from=cli /usr/local/bin/wp /usr/local/bin/wp
COPY --chmod=0755 provision-shop run-scheduler /opt/arctron/
COPY provision.php run-scenarios.php /opt/arctron/
