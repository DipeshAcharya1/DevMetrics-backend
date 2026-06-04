web: php artisan serve --host=0.0.0.0 --port=$PORT
release: php artisan key:generate && php artisan config:cache && php artisan route:cache && php artisan migrate --force