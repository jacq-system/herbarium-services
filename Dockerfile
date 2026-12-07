FROM ghcr.io/jacq-system/symfony-base:main@sha256:e016e6a844be42a1907454f5959095b5afab0bc3ed3d5f1d0dfa3f70e73af7ab
LABEL org.opencontainers.image.source=https://github.com/jacq-system/symfony
LABEL org.opencontainers.image.description="JACQ herbarium service Symfony"
ARG GIT_TAG
ENV GIT_TAG=$GIT_TAG

COPY  --chown=www:www htdocs /app
RUN chmod -R 777 /app/var
