ARG PHP_VERSION

###############################

FROM composer:2.8.9 AS composer

###############################

FROM php:${PHP_VERSION}-cli-bookworm

# PHP 8.6+ images ship neither pecl nor mbstring: PIE replaces pecl.
COPY --from=ghcr.io/php/pie:bin /pie /usr/bin/pie

RUN apt-get update \
    && apt-get install --yes \
        $PHPIZE_DEPS \
        chromium \
        fonts-liberation \
        ghostscript \
        git \
        libmagickcore-dev \
        libmagickwand-dev \
        libonig-dev \
        unzip \
        wkhtmltopdf \
    && pie install imagick/imagick \
    && (php -m | grep -q '^sockets$' || docker-php-ext-install sockets) \
    && (php -m | grep -q '^mbstring$' || docker-php-ext-install mbstring) \
    && php -m | grep -E '^(imagick|mbstring|sockets)$'

RUN if [ -f /etc/ImageMagick-*/policy.xml ] ; \
        then sed -i 's/<policy domain="coder" rights="none" pattern="PDF" \/>/<policy domain="coder" rights="read|write" pattern="PDF" \/>/g' /etc/ImageMagick-*/policy.xml ; \
        else echo did not see file /etc/ImageMagick-*/policy.xml ; \
    fi

RUN echo "zend.assertions=1" >> ${PHP_INI_DIR}/conf.d/php.ini 
RUN echo "memory_limit=-1" >> ${PHP_INI_DIR}/conf.d/php.ini 

COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY                 ./                /app

WORKDIR /app
