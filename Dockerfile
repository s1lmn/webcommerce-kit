FROM php:8.4.27-cli-trixie@sha256:d63e8b80cd4c6cfd01cfa7c910522e299cdc7ca1a2b6d6563db48df3c17e6c55
RUN apt-get update && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
    mariadb-client ca-certificates curl unzip libzip-dev libjpeg62-turbo-dev libpng-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j2 gd mysqli zip opcache \
    && php -r 'foreach(["gd","curl","mbstring","mysqli","SimpleXML","xmlwriter","zip"] as $e) if (!extension_loaded($e)) exit(1);' \
    && printf "memory_limit=512M\nupload_max_filesize=10M\npost_max_size=12M\nmax_execution_time=180\nsendmail_path=/bin/true\n" > /usr/local/etc/php/conf.d/wck.ini
ENV ARTIFACTS=/opt/wck-downloads TEMPLATE=/opt/wp-source WP=/var/www/site WCK_ROOT=/opt/wck BACKUP=/var/www/backups WP_CLI_CACHE_DIR=/tmp/wp-cache
WORKDIR /opt/wck
COPY scripts/fetch.sh scripts/fetch.sh
RUN bash scripts/fetch.sh \
    && ln -s /opt/wck-downloads/wp-cli.phar /usr/local/bin/wp \
    && mkdir -p /var/www/site /var/www/backups \
    && chown www-data:www-data /var/www/site /var/www/backups
COPY scripts/ scripts/
COPY dist/ dist/
COPY demo/ demo/
COPY tests/integration/ tests/integration/
RUN sha256sum --check dist/webcommerce-kit.zip.sha256
USER www-data
EXPOSE 8080
ENTRYPOINT ["bash", "/opt/wck/scripts/container.sh"]
