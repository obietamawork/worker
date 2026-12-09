#!/bin/sh
set -e
[ -f /var/www/data/database.sqlite ] || touch /var/www/data/database.sqlite
exec "$@"
