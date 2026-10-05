FROM composer/composer:2-bin AS composer

FROM dunglas/frankenphp:1-php8.4 AS base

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
    pgsql

ENV LC_ALL=C.UTF-8

# Хранилища файлов: вложения и шаблоны документов — томами в docker-compose.
RUN mkdir -p /data/attachments /data/document-templates

COPY docker/php/99-finik.ini /usr/local/etc/php/conf.d/99-finik.ini

#
# Development
#

FROM base AS dev
ARG USER_ID=10001
ARG GROUP_ID=10001
ARG USER_NAME=appuser
ARG GROUP_NAME=appuser
# Xdebug ставится по умолчанию, но сборка не падает, если PECL-зеркало недоступно
# (`does not have REST info xml available`): `--build-arg INSTALL_XDEBUG=0`.
ARG INSTALL_XDEBUG=1

RUN if [ "$INSTALL_XDEBUG" = "1" ]; then \
        install-php-extensions xdebug; \
    fi

COPY --from=composer /composer /usr/bin/composer

# Based on https://frankenphp.dev/docs/docker/#running-as-a-non-root-user
RUN \
	groupadd --gid ${GROUP_ID} ${GROUP_NAME}; \
    useradd --gid ${GROUP_ID} --uid ${USER_ID} ${GROUP_NAME}; \
	# Add additional capability to bind to port 80 and 443
	setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp; \
	# Give write access to /data/caddy, /data/attachments and /config/caddy
	chown -R ${USER_NAME}:${GROUP_NAME} /data/caddy /data/attachments /data/document-templates && chown -R ${USER_NAME}:${GROUP_NAME} /config/caddy
USER ${USER_NAME}

COPY docker/dev/Caddyfile /etc/frankenphp/Caddyfile

#
# Production
#

FROM base AS prod-builder
COPY --from=composer /composer /usr/bin/composer
COPY .. /app
RUN --mount=type=cache,target=/tmp/cache \
    composer install --no-dev --no-progress --no-interaction --classmap-authoritative && \
    rm composer.lock composer.json

FROM base AS prod
ARG USER_ID=1000
ARG GROUP_ID=1000
ARG USER_NAME=appuser
ARG GROUP_NAME=appuser
ENV APP_ENV=prod
RUN \
	groupadd --gid ${GROUP_ID} ${GROUP_NAME}; \
    useradd --gid ${GROUP_ID} --uid ${USER_ID} ${GROUP_NAME}; \
	setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp; \
	chown -R ${USER_NAME}:${GROUP_NAME} /data/caddy /data/attachments /data/document-templates && chown -R ${USER_NAME}:${GROUP_NAME} /config/caddy
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY --from=prod-builder --chown=${USER_NAME}:${GROUP_NAME} /app /app
USER ${USER_NAME}
