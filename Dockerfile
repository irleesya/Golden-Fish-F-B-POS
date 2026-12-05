FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql mysqli

WORKDIR /var/www/html
COPY . /var/www/html
RUN chown -R www-data:www-data /var/www/html

# Railway routes public traffic to port 8080
RUN sed -i 's/Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
 && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:8080>/' /etc/apache2/sites-available/000-default.conf
EXPOSE 8080

RUN chmod +x /var/www/html/docker/entrypoint.sh
CMD ["/var/www/html/docker/entrypoint.sh"]
