#!/bin/sh
set -e

echo "Checking environment configuration..."

if [ ! -f /var/www/html/.env ]; then
    echo "Creating .env from .env.docker or .env.example..."
    if [ -f /var/www/html/.env.docker ]; then
        cp /var/www/html/.env.docker /var/www/html/.env
    else
        cp /var/www/html/.env.example /var/www/html/.env
    fi
fi

if [ ! -f /var/www/html/vendor/autoload.php ]; then
    echo "Composer dependencies missing, running composer install..."
    composer install --no-interaction --prefer-dist --optimize-autoloader
fi

 # Make the mounted DB password secret readable to php-fpm (www-data)
 # without loosening host file permissions or exporting it into env vars.
 SECRET_SRC="${DB_PASSWORD_FILE:-/run/secrets/db_password}"
 if [ -r "$SECRET_SRC" ]; then
	 install -d -m 0750 -o root -g www-data /run/app-secrets
	 install -m 0440 -o root -g www-data "$SECRET_SRC" /run/app-secrets/db_password
 fi

APP_KEY=$(grep -E '^APP_KEY=' /var/www/html/.env | cut -d '=' -f2)
if [ -z "$APP_KEY" ]; then
    echo "Generating application key..."
    php artisan key:generate --force
fi

if [ -n "$DB_HOST" ]; then
    PORT=${DB_PORT:-5432}
    echo "Waiting for database on $DB_HOST:$PORT..."
    while ! nc -z "$DB_HOST" "$PORT"; do
        sleep 2
    done
    echo "Database is ready!"
fi

# Create storage symlink
php artisan storage:link || true

# Run migrations and default seeds automatically
echo "Running database migrations and seeders..."
php artisan migrate --force --seed || true

# Optimize cache
php artisan optimize:clear

# Fix permissions without breaking the bind-mounted host user (uid 1000):
# owner = laravel (uid 1000), group = www-data (php-fpm), setgid on directories.
mkdir -p /var/backups/postgres
chown -R laravel:www-data /var/www/html/storage /var/www/html/bootstrap/cache /var/backups/postgres
chmod -R u+rwX,g+rwX,o-w /var/www/html/storage /var/www/html/bootstrap/cache /var/backups/postgres
find /var/www/html/storage /var/www/html/bootstrap/cache /var/backups/postgres -type d -exec chmod g+s {} +

echo "===> Application setup complete. Starting services..."

exec "$@"
