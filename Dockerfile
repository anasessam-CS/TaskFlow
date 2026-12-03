FROM php:8.4-apache

RUN --mount=type=bind,target=/src \
    mkdir -p /var/www/taskflow \
    && cp -r /src/public /src/views /src/config /var/www/taskflow/ \
    && php --ri curl >/dev/null \
    && sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/taskflow/public|' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' \
        'ServerName localhost' \
        'SetEnvIf X-Forwarded-Proto "^https$" HTTPS=on' \
        > /etc/apache2/conf-available/taskflow.conf \
    && a2enconf taskflow \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
