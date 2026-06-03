FROM php:8.2-apache

# Install required PHP extensions.
RUN apt-get update && apt-get install -y \
        libpng-dev \
        libjpeg-dev \
        libfreetype6-dev \
        zip \
        unzip \
    && docker-php-ext-install pdo pdo_mysql mysqli \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Enable Apache modules used by .htaccess and security headers.
RUN a2enmod rewrite headers

# PHP configuration.
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" 2>/dev/null || true

COPY docker/php.ini "$PHP_INI_DIR/conf.d/custom.ini"

# Working directory.
WORKDIR /var/www/html

# Permissions.
RUN chown -R www-data:www-data /var/www/html

EXPOSE 80
