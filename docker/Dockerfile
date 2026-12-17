# One image for every client: their data arrives through cliente.env and volumes.
# Build from the root of the repo, with the submodule cms/GeneratePDFfromXML present.

FROM composer:2 AS vendor
WORKDIR /src
COPY api/composer.json api/composer.lock api/
COPY cms/extensions/composer.json cms/extensions/composer.lock cms/extensions/
COPY cms/mail/composer.json cms/mail/composer.lock cms/mail/
# The PHP extensions are in the final image, not in this one
RUN for dir in api cms/extensions cms/mail; do \
      composer install --working-dir="$dir" --no-dev --no-interaction --no-progress \
        --optimize-autoloader --ignore-platform-req='ext-*' || exit 1; \
    done

FROM php:8.1-apache-bookworm

# Java signs the invoices and its keytool checks the .p12. cms/sri.jar needs Java 24
# or later, newer than the one of Debian
COPY --from=eclipse-temurin:25-jre /opt/java/openjdk /opt/java
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
      libfreetype6-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libxml2-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp; \
    docker-php-ext-install -j"$(nproc)" gd pdo_mysql soap; \
    rm -rf /var/lib/apt/lists/*; \
    ln -s /opt/java/bin/java /opt/java/bin/keytool /usr/local/bin/; \
    java -version; \
    a2enmod rewrite headers; \
    a2disconf other-vhosts-access-log; \
    mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/php.ini "$PHP_INI_DIR/conf.d/pos.ini"
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/ports.conf /etc/apache2/ports.conf
COPY docker/prefork.conf /etc/apache2/mods-available/mpm_prefork.conf
COPY docker/entrypoint.sh docker/healthcheck.php docker/puerta.php docker/puerta.sh /usr/local/lib/pos/

# The code belongs to root: the web server can only write in the volumes
WORKDIR /var/www/pos
COPY api api
COPY cms cms
COPY --from=vendor /src/api/vendor api/vendor
COPY --from=vendor /src/cms/extensions/vendor cms/extensions/vendor
COPY --from=vendor /src/cms/mail/vendor cms/mail/vendor
COPY docker/facturacion.config.php cms/config/facturacion.config.php
RUN test -f cms/GeneratePDFfromXML/facturapdf.php \
      || { echo "Falta el submodulo cms/GeneratePDFfromXML"; exit 1; }; \
    mkdir -p cms/xml cms/views/assets/files certificados

EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=15s --start-period=20s --retries=3 \
  CMD ["php", "/usr/local/lib/pos/healthcheck.php"]
ENTRYPOINT ["sh", "/usr/local/lib/pos/entrypoint.sh"]
