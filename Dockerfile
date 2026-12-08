FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libcurl4-openssl-dev \
    && docker-php-ext-install curl pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

COPY legacy-php/ /var/www/html/
COPY legacy-php/docker/apache-protect.conf /etc/apache2/conf-available/apache-protect.conf

RUN a2enconf apache-protect \
    && chown -R www-data:www-data /var/www/html/assets/uploads \
    && chmod 775 /var/www/html/assets/uploads

EXPOSE 10000

CMD ["sh", "-c", "sed -i \"s/Listen 80/Listen ${PORT:-10000}/\" /etc/apache2/ports.conf && sed -i \"s/:80>/:${PORT:-10000}>/\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]
