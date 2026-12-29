FROM php:8.3-fpm-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
    nginx \
    libzip-dev \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) mysqli pdo_mysql gd zip opcache \
    && pecl install redis apcu \
    && docker-php-ext-enable redis apcu \
    && rm -rf /var/lib/apt/lists/*

COPY nginx-default.conf /etc/nginx/sites-available/default
COPY docker-php.ini /usr/local/etc/php/conf.d/99-docker.ini

WORKDIR /var/www/html
EXPOSE 80

CMD php-fpm -D && nginx -g 'daemon off;'
