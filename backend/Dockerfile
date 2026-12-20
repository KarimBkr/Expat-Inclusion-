# Laravel API image: one image for the api, the queue worker and the scheduler (ROLE env, see docker/start.sh).
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative

FROM dunglas/frankenphp:1-php8.4
RUN install-php-extensions pdo_mysql intl zip bcmath opcache pcntl \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
WORKDIR /app
COPY --from=vendor /app /app
RUN php artisan package:discover --ansi \
 && mkdir -p storage/app/public storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache
ENV APP_ENV=production APP_DEBUG=false LOG_CHANNEL=stderr PORT=8000
EXPOSE 8000
CMD ["/app/docker/start.sh"]
