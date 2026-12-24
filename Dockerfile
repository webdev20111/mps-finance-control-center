
FROM php:8.3-apache

RUN apt-get update && apt-get install -y \
    default-mysql-client \
    ca-certificates \
    libzip-dev \
    && docker-php-ext-install mysqli pdo pdo_mysql zip \
    && php -r "foreach (['zip','mbstring','dom','libxml','curl'] as \$ext) { if (!extension_loaded(\$ext)) { fwrite(STDERR, \"Missing extension: \$ext\n\"); exit(1); } }" \
    && a2enmod rewrite \
    && update-ca-certificates \
    && rm -rf /var/lib/apt/lists/*

RUN printf "upload_max_filesize=3M\npost_max_size=4M\n" > /usr/local/etc/php/conf.d/uploads.ini

COPY . /var/www/html/

RUN sed -i 's|fincontrol_enterprise/||g' /var/www/html/.htaccess \
    && chown -R www-data:www-data /var/www/html

EXPOSE 80
