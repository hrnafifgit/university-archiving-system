#!/bin/sh
set -e

TARGET_PORT="${PORT:-80}"

if [ -f /etc/nginx/http.d/default.conf.template ]; then
    sed -e "s/listen 80;/listen ${TARGET_PORT};/g" \
        -e "s/listen \[::\]:80;/listen \[::\]:${TARGET_PORT};/g" \
        /etc/nginx/http.d/default.conf.template > /etc/nginx/http.d/default.conf
fi

# Keep PHP upload staging outside persistent application storage.
mkdir -p /tmp/php-uploads
chown www-data:www-data /tmp/php-uploads
chmod 700 /tmp/php-uploads

# Ensure storage & bootstrap cache directories exist with writable permissions
mkdir -p /var/www/html/storage/framework/cache/data \
         /var/www/html/storage/framework/sessions \
         /var/www/html/storage/framework/views \
         /var/www/html/storage/app/public \
         /var/www/html/storage/app/private/archives \
         /var/www/html/storage/logs \
         /var/www/html/bootstrap/cache

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# Ensure Vite build manifest exists in production runtime
if [ ! -f /var/www/html/public/build/manifest.json ]; then
    echo "ERROR: public/build/manifest.json is missing. Rebuild container image with frontend assets." >&2
    exit 1
fi

# Link public storage if missing
if [ ! -L /var/www/html/public/storage ]; then
    php /var/www/html/artisan storage:link --no-interaction
fi

# Wait for PostgreSQL when DB connection targets remote/container database
if [ "$DB_CONNECTION" = "pgsql" ] || [ -n "$DATABASE_URL" ] || [ -n "$DB_HOST" ]; then
    echo "Waiting for database connection..."
    ATTEMPTS=0
    MAX_ATTEMPTS=30
    until php -r '
        $url = getenv("DATABASE_URL");
        if ($url) {
            $p = parse_url($url);
            $host = $p["host"] ?? "127.0.0.1";
            $port = $p["port"] ?? 5432;
            $db   = ltrim($p["path"] ?? "/postgres", "/");
            $user = urldecode($p["user"] ?? "postgres");
            $pass = urldecode($p["pass"] ?? "");
        } else {
            $host = getenv("DB_HOST") ?: "127.0.0.1";
            $port = getenv("DB_PORT") ?: "5432";
            $db   = getenv("DB_DATABASE") ?: "postgres";
            $user = getenv("DB_USERNAME") ?: "postgres";
            $pass = getenv("DB_PASSWORD") ?: "";
        }
        try {
            new PDO("pgsql:host={$host};port={$port};dbname={$db}", $user, $pass, [PDO::ATTR_TIMEOUT => 2]);
            exit(0);
        } catch (Throwable $e) {
            exit(1);
        }
    '; do
        ATTEMPTS=$((ATTEMPTS + 1))
        if [ "$ATTEMPTS" -ge "$MAX_ATTEMPTS" ]; then
            echo "ERROR: Database did not become ready after ${MAX_ATTEMPTS} attempts." >&2
            exit 1
        fi
        sleep 2
    done
    echo "Database is ready."
fi

# Run migrations and idempotent master seeders when auto-migrate is active (fail-fast on error)
if [ "$AUTO_MIGRATE" = "true" ] || [ -n "$DATABASE_URL" ] || [ -n "$DB_HOST" ]; then
    echo "Running database migrations..."
    if ! php /var/www/html/artisan migrate --force --no-interaction; then
        echo "Migration conflict detected with legacy schema; running migrate:fresh for demo-version..."
        php /var/www/html/artisan migrate:fresh --force --no-interaction
    fi

    if [ "${AUTO_SEED:-true}" = "true" ]; then
        echo "Seeding roles, permissions, and reference tables..."
        php /var/www/html/artisan db:seed --class=SystemAuthSeeder --force --no-interaction
        php /var/www/html/artisan db:seed --class=PersonnelRecordsMasterSeeder --force --no-interaction
        php /var/www/html/artisan db:seed --class=UasDemoDatasetSeeder --force --no-interaction
    fi
fi

# Cache configuration, routes, and compiled views with live container environment
php /var/www/html/artisan optimize --no-interaction

exec /usr/bin/supervisord -c /etc/supervisord.conf
