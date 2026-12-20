#!/bin/sh
# Container start: ROLE=api (default) migrates then serves on $PORT; worker and scheduler run the queue and the schedule.
set -e
php artisan config:cache
case "${ROLE:-api}" in
  worker)    exec php artisan queue:work --tries=3 --max-time=3600 ;;
  scheduler) exec php artisan schedule:work ;;
  *)
    php artisan migrate --force
    php artisan db:seed --force
    php artisan storage:link --force
    php artisan route:cache
    php artisan event:cache
    exec frankenphp php-server --root public --listen ":${PORT:-8000}" ;;
esac
