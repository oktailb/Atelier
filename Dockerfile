# Atelier by GallusTech — Production Multi-Stage Docker Image (Phase C)
# Includes PHP 8.3-FPM, Nginx, Supervisor (with background worker), GD/WebP, EXIF, Zip, SQLite, cURL & FFmpeg

FROM php:8.3-fpm-alpine AS runtime

# AUD-J-16 & Phase B.3: Separate runtime libs from temporary .build-deps; enable libsodium, ext-ftp & ext-ssh2
RUN apk add --no-cache \
      nginx \
      supervisor \
      ffmpeg \
      libpng \
      libjpeg-turbo \
      libwebp \
      freetype \
      libzip \
      sqlite-libs \
      libcurl \
      oniguruma \
      icu-libs \
      libsodium \
      libssh2 \
    && apk add --no-cache --virtual .build-deps \
      $PHPIZE_DEPS \
      libpng-dev \
      libjpeg-turbo-dev \
      libwebp-dev \
      freetype-dev \
      libzip-dev \
      sqlite-dev \
      curl-dev \
      oniguruma-dev \
      icu-dev \
      libsodium-dev \
      openssl-dev \
      libssh2-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) gd exif zip pdo_sqlite curl mbstring intl opcache sodium ftp \
    && pecl install ssh2-1.4.1 \
    && docker-php-ext-enable ssh2 \
    && apk del .build-deps \
    && rm -rf /var/cache/apk/* /tmp/pear

ARG ATELIER_BUILD_SHA=unknown
ARG ATELIER_BUILD_REF=main
ARG ATELIER_BUILD_DATE=unknown
ARG ATELIER_BUILD_IMAGE=ghcr.io/oktailb/atelier

WORKDIR /var/www/html

COPY . /var/www/html
COPY docker/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/99-atelier.ini
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

RUN php -r 'file_put_contents("/var/www/html/BUILD_INFO.json", json_encode(["sha"=>$argv[1],"ref"=>$argv[2],"built_at"=>$argv[3],"image"=>$argv[4]], JSON_UNESCAPED_SLASHES) . "\n");' \
      "$ATELIER_BUILD_SHA" "$ATELIER_BUILD_REF" "$ATELIER_BUILD_DATE" "$ATELIER_BUILD_IMAGE" \
    && mkdir -p /var/www/html/storage/media /var/www/html/storage/users /var/www/html/storage/backups /var/www/html/storage/session /var/www/html/storage/.thumbnails /run/nginx \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/config \
    && chmod 0640 /var/www/html/BUILD_INFO.json

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
  CMD wget -qO- http://127.0.0.1/api.php?action=get_locales > /dev/null || exit 1

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
