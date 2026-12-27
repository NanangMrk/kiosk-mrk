FROM php:8.4-fpm-alpine
RUN apk add --no-cache nginx ffmpeg android-tools \
    && rm /etc/nginx/http.d/default.conf /usr/local/etc/php-fpm.d/* \
    # Nginx perlu membaca unggahan milik www-data. Log akses dimatikan karena TV bertanya ke server tiap 5 detik.
    && sed -i -E 's/^user .*/user www-data;/; s/^(\s*)access_log .*/\1access_log off;/; s/^error_log .*/error_log stderr warn;/' /etc/nginx/nginx.conf \
    && chown -R www-data /var/lib/nginx \
    && mkdir /run/php \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
WORKDIR /var/www/kiosk-mrk
COPY . .
RUN cp scripts/php-fpm.conf /usr/local/etc/php-fpm.d/kiosk-mrk.conf
ENV PORT=8001
VOLUME /var/www/kiosk-mrk/data
HEALTHCHECK --start-period=20s CMD wget -q -O /dev/null "http://127.0.0.1:$PORT/health"
# Image PHP memakai SIGQUIT, sedangkan kontainer.sh menunggu SIGTERM.
STOPSIGNAL SIGTERM
CMD ["sh", "scripts/kontainer.sh"]
