# =====================================================================
# Smart Home Resource & Safety Guardian
# Module 5: Cloud Containerization Config
# Description: Production Docker container for PHP 8.2 + Apache
#              with PDO MySQL extension and security configurations.
# =====================================================================

FROM php:8.2-apache

# Set maintainer metadata
LABEL maintainer="Smart Home Resource & Safety Guardian Team"
LABEL description="AI-driven IoT Telemetry and Safety Guardian Container"
LABEL version="1.0"

# Install system dependencies and PHP extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev \
    libzip-dev \
    zip \
    unzip \
    curl \
    && docker-php-ext-install \
        pdo \
        pdo_mysql \
        mysqli \
    && a2enmod rewrite headers \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Set Apache DocumentRoot and permissions
ENV APACHE_DOCUMENT_ROOT=/var/www/html
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
RUN sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Set working directory
WORKDIR /var/www/html

# Copy application source code
COPY . /var/www/html/

# Secure file permissions for web server execution
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

# Configure Default Cloud Environment Variables
ENV DB_HOST=db \
    DB_PORT=3306 \
    DB_NAME=smart_home_guardian \
    DB_USER=root \
    DB_PASS=secret123

# Expose HTTP port
EXPOSE 80

# Healthcheck
HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD curl -f http://localhost/ || exit 1

# Launch Apache in foreground
CMD ["apache2-foreground"]

