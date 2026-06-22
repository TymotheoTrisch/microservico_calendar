FROM php:8.4-fpm-bookworm AS php_extensions

RUN apt-get update \
    && apt-get install -y --no-install-recommends $PHPIZE_DEPS libpq-dev \
    && docker-php-ext-install pdo_pgsql opcache \
    && pecl install redis \
    && docker-php-ext-enable redis opcache \
    && rm -rf /var/lib/apt/lists/*

FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock artisan ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY public ./public
COPY routes ./routes

RUN mkdir -p bootstrap/cache storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader --classmap-authoritative \
    && php artisan package:discover --ansi

FROM php:8.4-fpm-bookworm AS development

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libpq5 \
    && rm -rf /var/lib/apt/lists/*

COPY --from=php_extensions /usr/local/lib/php/extensions /usr/local/lib/php/extensions
COPY --from=php_extensions /usr/local/etc/php/conf.d /usr/local/etc/php/conf.d
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY .docker/php/conf.d/zz-runtime.ini /usr/local/etc/php/conf.d/zz-runtime.ini
COPY .docker/php/php-fpm.d/zz-www.conf /usr/local/etc/php-fpm.d/zz-www.conf

WORKDIR /var/www/html

CMD ["sh", "-lc", "if [ ! -f vendor/autoload.php ]; then composer install; fi && php-fpm"]

FROM php:8.4-fpm-bookworm AS production

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq5 \
    && rm -rf /var/lib/apt/lists/*

COPY --from=php_extensions /usr/local/lib/php/extensions /usr/local/lib/php/extensions
COPY --from=php_extensions /usr/local/etc/php/conf.d /usr/local/etc/php/conf.d
COPY .docker/php/conf.d/zz-runtime.ini /usr/local/etc/php/conf.d/zz-runtime.ini
COPY .docker/php/conf.d/zz-production.ini /usr/local/etc/php/conf.d/zz-production.ini
COPY .docker/php/php-fpm.d/zz-www.conf /usr/local/etc/php-fpm.d/zz-www.conf
COPY .docker/php/entrypoint.sh /usr/local/bin/calendar-entrypoint

WORKDIR /var/www/html

COPY --chown=www-data:www-data --from=vendor /app /var/www/html

RUN chmod +x /usr/local/bin/calendar-entrypoint \
    && mkdir -p bootstrap/cache storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data /var/www/html

USER www-data

ENTRYPOINT ["calendar-entrypoint"]
CMD ["php-fpm", "-F"]
