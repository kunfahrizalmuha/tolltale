# Tolltale on any Docker host (Railway, Render, Fly, a VPS): Apache with mod_rewrite and PHP 7.4 (the code targets
# 7.2 and newer), with gmp for LP positions and gd with FreeType for the per-token share cards. Telegram alerts and
# cache warming run in the same container (docker/start.sh). Keys come from the host's environment variables.
FROM php:7.4-apache

# The image is Debian bullseye, whose packages (security updates included) now live on archive.debian.org.
RUN set -eux; \
    rm -f /etc/apt/sources.list.d/*; \
    printf 'deb http://archive.debian.org/debian bullseye main\ndeb http://archive.debian.org/debian-security bullseye-security main\n' > /etc/apt/sources.list; \
    apt-get -o Acquire::Check-Valid-Until=false update; \
    apt-get install -y --no-install-recommends libgmp-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" gmp gd; \
    a2dismod -f mpm_event mpm_worker || true; \
    a2enmod mpm_prefork rewrite headers; \
    sed -ri '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf; \
    cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"; \
    printf 'max_execution_time = 180\nmemory_limit = 256M\nexpose_php = Off\n' > "$PHP_INI_DIR/conf.d/tolltale.ini"; \
    printf 'ServerName localhost\nServerTokens Prod\nServerSignature Off\n<IfModule mpm_prefork_module>\n  MaxRequestWorkers 32\n</IfModule>\n' > /etc/apache2/conf-enabled/tolltale.conf; \
    rm -rf /var/lib/apt/lists/*; \
    for m in curl gd gmp json mbstring sodium; do php -m | grep -qix "$m"; done

COPY . /var/www/html/
COPY docker/start.sh /usr/local/bin/tolltale-start
RUN sed -i 's/\r$//' /usr/local/bin/tolltale-start \
 && chmod +x /usr/local/bin/tolltale-start \
 && mkdir -p /var/www/html/data \
 && chown -R www-data:www-data /var/www/html/data

CMD ["tolltale-start"]
