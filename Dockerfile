FROM php:8.2-apache

# Enable Apache rewrite and install MySQL extension for PHP.
RUN a2enmod rewrite \
    && docker-php-ext-install mysqli

WORKDIR /var/www/html
COPY . /var/www/html

RUN chown -R www-data:www-data /var/www/html

EXPOSE 80
