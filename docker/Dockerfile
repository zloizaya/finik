FROM composer/composer:2-bin AS composer

# Закреплено по digest (воспроизводимость патчей, REPORT #15). Обновлять
# осознанно: docker buildx imagetools inspect dunglas/frankenphp:1-php8.4.
FROM dunglas/frankenphp:1-php8.4@sha256:7027c395e4a3b9f0624fd2091989eeaa1a5b7f7bd74677992df31a07a6655312 AS base

RUN apt update && apt -y install \
    unzip

RUN install-php-extensions \
    opcache \
    zip \
    mbstring \
    intl \
    dom \
    ctype \
    curl \
    phar \
    openssl \
    xml \
    xmlwriter \
    simplexml \
    pdo \
    pdo_pgsql \
    pgsql \
    gd

ENV LC_ALL=C.UTF-8

# Хранилища файлов: вложения, шаблоны документов и стейджинг импорта — томами в docker-compose.
RUN mkdir -p /data/attachments /data/document-templates /data/imports

COPY docker/php/99-finik.ini /usr/local/etc/php/conf.d/99-finik.ini

# Корневой сертификат Russian Trusted Root CA: API российских банков (Модульбанк)
# выдаёт цепочку с этим самоподписанным корнем, которого нет в стандартном
# trust-store Debian — без него TLS-верификация падает
# с "SSL certificate problem: self-signed certificate in certificate chain".
COPY docker/ca/*.crt /usr/local/share/ca-certificates/
RUN update-ca-certificates

#
# Development
#

FROM base AS dev
ARG USER_ID=10001
ARG GROUP_ID=10001
ARG USER_NAME=appuser
ARG GROUP_NAME=appuser
# Xdebug собирается из исходников на GitHub: PECL-зеркало (pecl.php.net) из этой
# среды недоступно (`does not have REST info xml available` — DNS/TCP нестабилен),
# а `install-php-extensions xdebug` падает на этом. Отключить: `--build-arg INSTALL_XDEBUG=0`.
ARG INSTALL_XDEBUG=1
ARG XDEBUG_VERSION=3.5.3

RUN if [ "$INSTALL_XDEBUG" = "1" ]; then \
        set -eux; \
        apt-get update; \
        apt-get install -y --no-install-recommends $PHPIZE_DEPS; \
        curl -fsSL "https://github.com/xdebug/xdebug/archive/refs/tags/${XDEBUG_VERSION}.tar.gz" \
            -o /tmp/xdebug.tar.gz; \
        mkdir -p /tmp/xdebug-src; \
        tar -xzf /tmp/xdebug.tar.gz -C /tmp/xdebug-src --strip-components=1; \
        cd /tmp/xdebug-src; \
        phpize; \
        ./configure --enable-xdebug; \
        make -j"$(nproc)"; \
        make install; \
        printf 'zend_extension=xdebug\n; Включается только явно: XDEBUG_MODE=coverage (make coverage).\nxdebug.mode=off\n' \
            > /usr/local/etc/php/conf.d/zz-xdebug.ini; \
        rm -rf /tmp/xdebug.tar.gz /tmp/xdebug-src /var/lib/apt/lists/*; \
    fi

COPY --from=composer /composer /usr/bin/composer

# Based on https://frankenphp.dev/docs/docker/#running-as-a-non-root-user
RUN \
	groupadd --gid ${GROUP_ID} ${GROUP_NAME}; \
    useradd --gid ${GROUP_ID} --uid ${USER_ID} ${GROUP_NAME}; \
	# Add additional capability to bind to port 80 and 443
	setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp; \
	# Give write access to /data/caddy, /data/attachments, /data/document-templates, /data/imports and /config/caddy
	chown -R ${USER_NAME}:${GROUP_NAME} /data/caddy /data/attachments /data/document-templates /data/imports && chown -R ${USER_NAME}:${GROUP_NAME} /config/caddy
USER ${USER_NAME}

COPY docker/dev/Caddyfile /etc/frankenphp/Caddyfile

#
# Production
#
# Отдельная Alpine-база: у Debian-образа слой PHPIZE_DEPS после сжатия
# превышает лимит QRATOR на размер запроса при push в GitVerse Registry.
# Alpine-слои заметно меньше, а набор расширений тот же.
#

FROM dunglas/frankenphp:1-php8.4-alpine@sha256:bacc982b5c926a5adee882cd245fc96fb79c316fe9ea8d845e2e3f3863113adb AS alpine-base

RUN apk add --no-cache unzip

RUN install-php-extensions \
    opcache \
    zip \
    mbstring \
    intl \
    dom \
    ctype \
    curl \
    phar \
    openssl \
    xml \
    xmlwriter \
    simplexml \
    pdo \
    pdo_pgsql \
    pgsql \
    gd

ENV LC_ALL=C.UTF-8

RUN mkdir -p /data/attachments /data/document-templates /data/imports

COPY docker/php/99-finik.ini /usr/local/etc/php/conf.d/99-finik.ini

# Корневой сертификат Russian Trusted Root CA (см. комментарий выше).
COPY docker/ca/*.crt /usr/local/share/ca-certificates/
RUN update-ca-certificates

FROM alpine-base AS prod-builder
COPY --from=composer /composer /usr/bin/composer
COPY . /app
RUN php /usr/bin/composer install --no-dev --no-progress --no-interaction --classmap-authoritative && \
    rm composer.lock composer.json

FROM alpine-base AS prod
ARG USER_ID=1000
ARG GROUP_ID=1000
ARG USER_NAME=appuser
ARG GROUP_NAME=appuser
ENV APP_ENV=prod
RUN \
	addgroup -g ${GROUP_ID} ${GROUP_NAME}; \
    adduser -D -u ${USER_ID} -G ${GROUP_NAME} ${USER_NAME}; \
	setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp; \
	chown -R ${USER_NAME}:${GROUP_NAME} /data/caddy /data/attachments /data/document-templates /data/imports && chown -R ${USER_NAME}:${GROUP_NAME} /config/caddy
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY --from=prod-builder --chown=${USER_NAME}:${GROUP_NAME} /app /app
RUN mkdir -p /app/runtime \
    && chown -R ${USER_NAME}:${GROUP_NAME} /app/runtime
USER ${USER_NAME}
