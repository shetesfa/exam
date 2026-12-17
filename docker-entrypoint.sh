#!/bin/sh
# Render injects $PORT; Apache must listen on it.
# Ignore any CMD arguments (a stray Docker Command override must not break startup).
set -e
PORT="${PORT:-80}"
sed -i "s/^Listen 80/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
exec apache2-foreground
