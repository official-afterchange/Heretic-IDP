# --- Dependencies
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
        --no-scripts --no-autoloader --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

# --- Runtime
FROM php:8.5-apache

RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-heretic.ini"
COPY docker/entrypoint.sh /usr/local/bin/heretic-entrypoint

WORKDIR /var/www/html
COPY --from=vendor /app ./

RUN chmod +x /usr/local/bin/heretic-entrypoint \
    && mkdir -p storage/keys storage/textures \
    && chown -R www-data:www-data storage

VOLUME ["/var/www/html/storage/keys", "/var/www/html/storage/textures"]
EXPOSE 80

ENTRYPOINT ["heretic-entrypoint"]
CMD ["apache2-foreground"]
