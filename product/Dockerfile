FROM mirror.gcr.io/library/composer:2 AS build
WORKDIR /app
COPY . .
RUN composer install --no-dev --no-scripts --no-plugins --prefer-dist --no-interaction --optimize-autoloader --no-progress
FROM mirror.gcr.io/library/php:8.5-cli
RUN docker-php-ext-install pdo_mysql
WORKDIR /app
COPY --from=build /app .
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs && chown -R www-data:www-data storage bootstrap/cache
USER www-data
CMD ["sh","-c","php artisan migrate --force && exec php -S 0.0.0.0:8080 -t public"]
