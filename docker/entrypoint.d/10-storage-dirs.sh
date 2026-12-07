#!/bin/sh
# Laravel necesita estas carpetas dentro del volumen "storage". Se crean al arrancar
# (así también funciona con volúmenes que ya existían sin ellas).
mkdir -p /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/framework/cache/data \
         /var/www/html/storage/app/public \
         /var/www/html/storage/logs
