FROM php:8.2-apache

# Keep a single Apache MPM to avoid AH00534 (more than one MPM loaded).
RUN set -eux; \
    a2dismod mpm_event || true; \
    a2dismod mpm_worker || true; \
    a2enmod mpm_prefork; \
    a2enmod rewrite; \
    docker-php-ext-install mysqli

WORKDIR /var/www/html
COPY . /var/www/html

RUN chown -R www-data:www-data /var/www/html

EXPOSE 80
