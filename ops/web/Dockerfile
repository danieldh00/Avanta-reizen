# syntax=docker/dockerfile:1
# Web image: nginx with the Vue SPA build, in front of both stacks (strangler, docs/adr/0003). Build from the
# repository root:
#   docker build -f ops/web/Dockerfile -t avanta-web .
# Runs as the unprivileged nginx user and works with a read-only root filesystem: only /tmp has to be writable
# (rendered config, pid file, temp files).

FROM node:22-alpine@sha256:1314fb30ec37592d5845e5a160d522c0e680972aa534549940b8d73bde88481a AS spa
WORKDIR /build
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
RUN npm run build

FROM nginxinc/nginx-unprivileged:1.29-alpine@sha256:0c79d56aee561a1d81c63f00eee5fb5fe29279560cdc55e91425133104c7fbe6
USER root
# APK_REFRESH (week number, set by deploy/apps01/install.sh) rebuilds this layer; without it the build cache keeps the
# old Alpine packages.
ARG APK_REFRESH=""
RUN echo "Alpine updates ${APK_REFRESH:-undated}" && apk upgrade --no-cache && rm -f /etc/nginx/conf.d/default.conf
COPY ops/web/nginx.conf /etc/nginx/nginx.conf
COPY ops/web/default.conf.template /etc/nginx/templates/default.conf.template
COPY ops/web/snippets/ /etc/nginx/snippets/
COPY ops/web/spa-paths.conf /etc/nginx/spa-paths.conf
COPY --chmod=0755 ops/web/05-conf-dir.sh /docker-entrypoint.d/05-conf-dir.sh
COPY --chmod=0755 ops/web/06-keep-assets.sh /docker-entrypoint.d/06-keep-assets.sh
COPY --from=spa /build/dist/ /usr/share/nginx/html/
# Mount point of the volume with the SPA files of earlier releases; a new volume takes over this owner.
RUN mkdir -p /srv/spa-releases && chown nginx:nginx /srv/spa-releases
USER nginx
# The official entrypoint renders /etc/nginx/templates/*.template with envsubst into this directory.
ENV NGINX_ENVSUBST_OUTPUT_DIR=/tmp/conf.d \
    NGINX_ENTRYPOINT_LOCAL_RESOLVERS=1 \
    WEB_PORT=8080 \
    TRUSTED_PROXY=127.0.0.1/32 \
    SITE_APP_IP=172.30.80.20 \
    API_UPSTREAM=api:9000 \
    LEGACY_UPSTREAM=app:3400
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
  CMD wget -qO /dev/null "http://127.0.0.1:${WEB_PORT}/nginx-health" || exit 1
