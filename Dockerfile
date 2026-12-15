# Atelier by GallusTech — Production Multi-Stage Docker Image (Phase C)
# Includes PHP 8.3-FPM, Nginx, Supervisor (with background worker), GD/WebP, EXIF, Zip, SQLite, cURL & FFmpeg

# SEC-2026-M15: Pin official multi-arch php:8.3-fpm-alpine manifest list digest
FROM php:8.3-fpm-alpine@sha256:549babadcc4a570e04a84c3741723277968ee5430a38b9e8bf09616aea09e6da AS runtime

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

COPY --chown=root:root . /var/www/html
COPY docker/nginx-main.conf /etc/nginx/nginx.conf
COPY docker/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/99-atelier.ini
COPY docker/php-fpm-pool.conf /usr/local/etc/php-fpm.d/zzz-atelier-security.conf
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

# SEC-2026-H12: Disable TCP 0.0.0.0:9000 FastCGI listener, keep config/ strictly read-only root:root, and run non-root (www-data)
RUN php -r 'file_put_contents("/var/www/html/BUILD_INFO.json", json_encode(["sha"=>$argv[1],"ref"=>$argv[2],"built_at"=>$argv[3],"image"=>$argv[4]], JSON_UNESCAPED_SLASHES) . "\n");' \
      "$ATELIER_BUILD_SHA" "$ATELIER_BUILD_REF" "$ATELIER_BUILD_DATE" "$ATELIER_BUILD_IMAGE" \
    && sed -i '/^listen[[:space:]]*=/d' /usr/local/etc/php-fpm.d/zz-docker.conf /usr/local/etc/php-fpm.d/www.conf \
    && mkdir -p /var/www/html/storage/media /var/www/html/storage/users /var/www/html/storage/backups /var/www/html/storage/session /var/www/html/storage/.thumbnails /var/www/html/apps/external /run \
    && chown -R root:root /var/www/html \
    && chmod -R a-w /var/www/html/config \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/apps/external /run \
    && chown root:www-data /var/www/html/BUILD_INFO.json \
    && chmod 0640 /var/www/html/BUILD_INFO.json \
    && php-fpm -t \
    && nginx -t

USER www-data

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
  CMD wget -qO- http://127.0.0.1:8080/api.php?action=get_locales > /dev/null || exit 1

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
