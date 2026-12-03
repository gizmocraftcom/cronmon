### PHP version we are targetting
ARG PHP_VERSION=8.5

### Shared base: official PHP+Apache image plus what Cronmon needs
FROM php:${PHP_VERSION}-apache as base

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
ENV COMPOSER_HOME=/tmp/composer

#- system libs and tools (git/unzip for composer, curl/netcat for app-start and app-healthcheck)
RUN apt-get update && \
    apt-get install -y --no-install-recommends \
        git unzip curl netcat-openbsd ldap-utils \
        libldap2-dev libzip-dev libicu-dev libonig-dev && \
    rm -rf /var/lib/apt/lists/*

#- php extensions (opcache is built into PHP core since 8.5, so it is not installed separately.
#  mbstring is installed only when missing, because php:8.6 images no longer compile it in.
#  php:8.6 images no longer ship pecl, so phpredis is built from its PECL source tarball.
#  phpredis 6.3.0 does not compile on PHP 8.6, so 8.6 builds use 6.4.0RC2 until 6.4.0 is stable)
RUN docker-php-source extract && \
    REDIS_VERSION=$(php -r "echo PHP_VERSION_ID >= 80600 ? \"6.4.0RC2\" : \"6.3.0\";") && \
    mkdir -p /usr/src/php/ext/redis && \
    curl -fsSL "https://pecl.php.net/get/redis-${REDIS_VERSION}.tgz" | tar -xz -C /usr/src/php/ext/redis --strip-components=1 && \
    docker-php-ext-configure ldap --with-libdir=lib/$(dpkg-architecture -q DEB_BUILD_MULTIARCH) && \
    docker-php-ext-install -j$(nproc) pdo_mysql ldap zip bcmath intl pcntl redis && \
    (php -m | grep -qix mbstring || docker-php-ext-install mbstring) && \
    docker-php-source delete

#- apache: mod_rewrite and the laravel public dir as document root
RUN a2enmod rewrite && \
    sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf && \
    sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf && \
    sed -ri -e 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer


### Placeholder for basic dev stage for use with docker-compose
FROM base as dev

COPY docker/app-start docker/app-healthcheck /usr/local/bin/
RUN chmod u+x /usr/local/bin/app-start /usr/local/bin/app-healthcheck
CMD ["/usr/local/bin/app-start"]


### Build JS/css assets (Vite + Tailwind; views are copied because Tailwind scans them for classes)
FROM node:26-slim as frontend

WORKDIR /app

COPY package*.json vite.config.js ./
RUN npm ci

COPY resources/js ./resources/js
COPY resources/css ./resources/css
COPY resources/views ./resources/views

RUN npm run build && \
    npm cache clean --force


### Prod php dependencies
FROM base as prod-composer
ENV APP_ENV=production
ENV APP_DEBUG=0

WORKDIR /var/www/html
RUN chown nobody /var/www/html && mkdir -p /tmp/composer && chown nobody /tmp/composer

USER nobody

#- make paths that the laravel composer.json expects to exist
RUN mkdir -p database/seeders database/factories

COPY composer.* ./


RUN composer install \
    --no-interaction \
    --no-plugins \
    --no-scripts \
    --no-dev \
    --prefer-dist


### QA php dependencies
FROM prod-composer as qa-composer
ENV APP_ENV=local
ENV APP_DEBUG=1

RUN composer install \
    --no-interaction \
    --no-plugins \
    --no-scripts \
    --prefer-dist


### And build the prod app
FROM dev as prod

WORKDIR /var/www/html

ENV APP_ENV=production
ENV APP_DEBUG=0

#- Copy our start scripts and php/ldap configs in
COPY docker/ldap.conf /etc/ldap/ldap.conf
COPY docker/custom_php.ini /usr/local/etc/php/conf.d/custom_php.ini

#- Copy in our prod php dep's
COPY --from=prod-composer /var/www/html/vendor /var/www/html/vendor

#- Copy in our front-end assets
COPY --from=frontend /app/public/build /var/www/html/public/build

#- Copy in our code
COPY . /var/www/html

#- Clear any cached composer stuff
RUN rm -fr /var/www/html/bootstrap/cache/*.php

#- If horizon is installed force it to rebuild it's public assets
RUN if grep -q horizon composer.json; then php /var/www/html/artisan horizon:publish; fi

#- Symlink the docker secret to the local .env so Laravel can see it
RUN ln -sf /run/secrets/.env /var/www/html/.env

#- Clean up and production-cache our apps settings/views (routes are cached in
#- app-start: Livewire 4 derives its endpoint prefix from APP_KEY, which only
#- exists at runtime)
RUN php /var/www/html/artisan storage:link && \
    php /var/www/html/artisan view:cache && \
    chown -R www-data:www-data storage bootstrap/cache

#- Set up the default healthcheck
HEALTHCHECK --start-period=30s CMD /usr/local/bin/app-healthcheck

#- And off we go...
CMD ["/usr/local/bin/app-start"]


### Build the ci version of the app (prod+dev packages)
FROM prod as ci

ENV APP_ENV=local
ENV APP_DEBUG=1

#- Copy in our QA php dep's
COPY --from=qa-composer /var/www/html/vendor /var/www/html/vendor

#- Install sensiolabs security scanner and clear the caches
RUN composer global require enlightn/security-checker && \
    curl -OL -o /usr/local/bin/phpcs https://squizlabs.github.io/PHP_CodeSniffer/phpcs.phar && \
    php /var/www/html/artisan view:clear && \
    php /var/www/html/artisan cache:clear && \
    rm -f bootstrap/cache/routes*.php

