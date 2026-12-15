FROM php:8.4-cli
RUN apt-get update && apt-get install -y libpq-dev unzip && docker-php-ext-install pdo_pgsql
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . .
RUN composer install --no-interaction
CMD ["php","artisan","serve","--host=0.0.0.0","--port=8000","--no-reload"]
