
FROM php:8.3-apache

RUN apt-get update && apt-get install -y \
    default-mysql-client \
    ca-certificates \
    && docker-php-ext-install mysqli pdo pdo_mysql \
    && a2enmod rewrite \
    && update-ca-certificates \
    && rm -rf /var/lib/apt/lists/*

COPY . /var/www/html/

RUN chown -R www-data:www-data /var/www/html

EXPOSE 80
