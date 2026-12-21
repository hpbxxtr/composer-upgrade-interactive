# syntax=docker/dockerfile:1

# Development and test image: the official PHP CLI image plus what Composer, the test suite
# and the coverage run need. compose.yaml and compose.test.yaml build it with these arguments.
ARG PHP_VERSION=8.3
ARG COMPOSER_VERSION=2.11

FROM composer:${COMPOSER_VERSION} AS composer

FROM php:${PHP_VERSION}-cli

# Owner of the files the container writes into the bind mount; match the host user.
ARG UID=1000
ARG GID=1000

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer /usr/bin/composer /usr/local/bin/composer

# git and unzip let Composer fetch sources and archives; xdebug serves `make pest-coverage`.
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions xdebug zip

# GID 20 (macOS "staff") already exists in Debian, so only create the group when it is missing.
# COMPOSER_HOME exists up front: the cache volume is mounted inside it, and Docker would
# otherwise create it owned by root.
RUN (getent group "${GID}" >/dev/null || groupadd --gid "${GID}" app) \
    && useradd --uid "${UID}" --gid "${GID}" --create-home --shell /bin/bash app \
    && install -d -o "${UID}" -g "${GID}" /home/app/.composer /home/app/.composer/cache

# Xdebug stays off unless a command asks for it, e.g. `-e XDEBUG_MODE=coverage`.
ENV XDEBUG_MODE=off \
    COMPOSER_HOME=/home/app/.composer \
    COMPOSER_CACHE_DIR=/home/app/.composer/cache

USER app
WORKDIR /var/www/html

CMD ["sleep", "infinity"]
