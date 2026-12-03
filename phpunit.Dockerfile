### PHP version we are targetting
ARG PHP_VERSION=8.5
FROM php:${PHP_VERSION}-cli as prod
RUN apt-get update && \
    apt-get install -y --no-install-recommends libzip-dev libicu-dev libonig-dev && \
    rm -rf /var/lib/apt/lists/* && \
    docker-php-ext-install -j$(nproc) pdo_mysql zip bcmath intl pcntl && \
    (php -m | grep -qix mbstring || docker-php-ext-install mbstring)
WORKDIR /var/www/html
USER nobody
ENV APP_ENV=testing
ENV APP_DEBUG=1
CMD ["./vendor/bin/phpunit", "--testdox", "--stop-on-defect"]
