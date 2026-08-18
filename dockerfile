FROM php:8.1-apache-bookworm
LABEL maintainer="Ibrahima sy"
# Installer mysqli
RUN docker-php-ext-install mysqli
# Copier le code source
COPY . /var/www/html/
# Activer mod_rewrite
RUN a2enmod rewrite
# Permissions
RUN chown -R www-data:www-data /var/www/html/
EXPOSE 80


