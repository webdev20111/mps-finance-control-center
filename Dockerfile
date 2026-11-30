FROM php:8.3-apache

# Install required dependencies and PHP extensions
RUN apt-get update && apt-get install -y \
    default-mysql-client \
    && docker-php-ext-install mysqli pdo pdo_mysql \
    && a2enmod rewrite \
    && sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && rm -rf /var/lib/apt/lists/*

# Copy project files to Apache root
COPY . /var/www/html/

# Set correct ownership for Apache
RUN chown -R www-data:www-data /var/www/html

EXPOSE 80
