# syntax=docker/dockerfile:1

# Imagen de DESARROLLO. Imita producción (HostGator): Apache + PHP 8.5 con
# mod_rewrite y .htaccess, para que lo que funciona aquí funcione allá.
# Producción no usa Docker: el código se sube por SFTP.
FROM php:8.5-apache

COPY --from=mlocati/php-extension-installer:2.9 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions bcmath exif gd intl pdo_mysql zip

COPY --from=composer:2.11 /usr/bin/composer /usr/local/bin/composer

# Raíz pública = public/ (igual que el subdominio en cPanel).
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && a2enmod rewrite headers

COPY docker/php/apache.conf /etc/apache2/conf-available/app.conf
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
RUN a2enconf app

WORKDIR /var/www/html
