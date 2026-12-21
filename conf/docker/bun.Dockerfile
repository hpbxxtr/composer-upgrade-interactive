# syntax=docker/dockerfile:1

# Documentation image: the official Bun image plus git, which VitePress reads for `lastUpdated`.
# compose.yaml builds it with these arguments; conf/Makefile.docs.mk takes BUN_VERSION from
# `packageManager` in docs/package.json, the same field CI's setup-bun reads.
ARG BUN_VERSION=1.5.0

FROM oven/bun:${BUN_VERSION}

# Owner of the files the container writes into the bind mount; match the host user.
ARG UID=1000
ARG GID=1000

RUN apt-get update \
    && apt-get install -y --no-install-recommends git \
    && rm -rf /var/lib/apt/lists/*

# The image already has a `bun` user with UID/GID 1000, and GID 20 (macOS "staff") exists in
# Debian: reuse what is there and only create the group or user that is missing.
RUN (getent group "${GID}" >/dev/null || groupadd --gid "${GID}" app) \
    && (getent passwd "${UID}" >/dev/null || useradd --uid "${UID}" --gid "${GID}" --create-home --shell /bin/sh app)

USER ${UID}:${GID}
WORKDIR /var/www/html/docs
