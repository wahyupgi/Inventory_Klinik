#!/bin/sh
set -eu

export PORT="${PORT:-8080}"

envsubst '$PORT' < /etc/nginx/http.d/default.conf.template > /etc/nginx/http.d/default.conf

mkdir -p \
    /run/nginx \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

php artisan storage:link || true

attempt=1
max_attempts=3
until php artisan migrate --force; do
    if [ "$attempt" -ge "$max_attempts" ]; then
        echo "Database migration failed after ${max_attempts} attempts." >&2
        exit 1
    fi
    echo "Migration attempt ${attempt} failed (waiting for DB wakeup). Retrying in 3s..."
    attempt=$((attempt + 1))
    sleep 3
done

php artisan db:seed --force

if [ -n "${INITIAL_ADMIN_USERNAME:-}" ] && [ -n "${INITIAL_ADMIN_PASSWORD:-}" ]; then
    user_count="$(php -r "require '/var/www/html/vendor/autoload.php'; \$app = require '/var/www/html/bootstrap/app.php'; \$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo App\Models\User::count();")"
    if [ "$user_count" = "0" ]; then
        php artisan clinic:create-user \
            --name="${INITIAL_ADMIN_NAME:-Perawat Klinik}" \
            --username="${INITIAL_ADMIN_USERNAME}" \
            --password="${INITIAL_ADMIN_PASSWORD}" \
            --role="${INITIAL_ADMIN_ROLE:-perawat}" \
            --job-title="${INITIAL_ADMIN_JOB_TITLE:-Perawat Klinik}" || true
    fi
fi

php artisan optimize

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

php-fpm -D
exec nginx -g 'daemon off;'
