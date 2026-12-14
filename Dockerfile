FROM node:24-bookworm-slim AS frontend
WORKDIR /src
COPY package.json package-lock.json ./
RUN npm ci --include=dev
COPY resources/ resources/
COPY vite.config.js ./
RUN mkdir -p public
RUN npm run build

FROM php:8.5-apache AS runtime
WORKDIR /var/www/html
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && a2enmod rewrite \
    && php -r 'exit(extension_loaded("pdo_sqlite") ? 0 : 1);'
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

FROM runtime AS backend
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN apt-get update && apt-get install -y --no-install-recommends unzip
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-autoloader --no-scripts --prefer-dist --no-interaction
COPY . .
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs storage/app/private storage/app/public \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && composer check-platform-reqs --no-dev

FROM runtime
COPY --from=backend /var/www/html/ ./
COPY --from=frontend /src/public/build/ public/build/
COPY --from=frontend /src/public/python/ public/python/
COPY --from=frontend /src/public/intro.gif public/intro.gif
RUN chown -R www-data:www-data storage bootstrap/cache
ENTRYPOINT ["sh", "/var/www/html/docker/entrypoint.sh"]
CMD ["apache2-foreground"]
