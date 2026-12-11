#!/bin/sh
# Container health check: asks php-fpm directly (FastCGI, no web server needed) for Laravel's /up route.
# Healthy only when php-fpm answers and the response has no error status.
set -eu

response=$(SCRIPT_NAME=/index.php \
  SCRIPT_FILENAME=/var/www/html/public/index.php \
  REQUEST_URI=/up \
  REQUEST_METHOD=GET \
  SERVER_NAME=localhost \
  cgi-fcgi -bind -connect 127.0.0.1:9000 2>/dev/null | head -n 20) || exit 1

echo "$response" | grep -qi '^content-type:' || exit 1
if echo "$response" | grep -qi '^status:'; then
  echo "$response" | grep -qi '^status: 200' || exit 1
fi
exit 0
