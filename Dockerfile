FROM ghcr.io/jacq-system/symfony-base:main@sha256:4d75ff63ac9801ecd7a734997d545d9e7373cb547c6742799e95cbd1d80dd447
LABEL org.opencontainers.image.source=https://github.com/jacq-system/symfony
LABEL org.opencontainers.image.description="JACQ herbarium service Symfony"
ARG GIT_TAG
ENV GIT_TAG=$GIT_TAG

COPY  --chown=www:www htdocs /app
RUN chmod -R 777 /app/var
