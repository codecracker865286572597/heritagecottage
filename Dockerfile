FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql mysqli \
 && a2dismod mpm_event mpm_worker || true; a2enmod mpm_prefork rewrite
COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html
# Railway provides $PORT; default 8080
CMD ["sh","-c","sed -i \"s/Listen .*/Listen ${PORT:-8080}/\" /etc/apache2/ports.conf && sed -i \"s/<VirtualHost \\*:.*>/<VirtualHost *:${PORT:-8080}>/\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]
