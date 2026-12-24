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

# Wait for PostgreSQL when DB connection targets a remote/container database
DB_CONFIGURED=false
if [ -n "$DATABASE_URL" ] || [ -n "$DB_HOST" ] || [ -n "$DB_DATABASE" ] || [ -n "$DB_USERNAME" ]; then
    DB_CONFIGURED=true
fi

if [ "$DB_CONNECTION" = "pgsql" ] || [ "$DB_CONFIGURED" = "true" ]; then
    if [ "$DB_CONFIGURED" != "true" ]; then
        echo "ERROR: DB_CONNECTION=pgsql but DATABASE_URL/DB_HOST/DB_DATABASE/DB_USERNAME is not configured." >&2
        exit 1
    fi

    echo "Waiting for database connection..."
    ATTEMPTS=0
    MAX_ATTEMPTS=30
    LAST_DB_ERROR=""
    until php -r '
        $url = getenv("DATABASE_URL");
        if ($url) {
            $p = parse_url($url);
            $host = $p["host"] ?? "127.0.0.1";
            $port = $p["port"] ?? 5432;
            $db = ltrim($p["path"] ?? "/postgres", "/");
            $user = urldecode($p["user"] ?? "postgres");
            $pass = urldecode($p["pass"] ?? "");
        } else {
            $host = getenv("DB_HOST") ?: "127.0.0.1";
            $port = getenv("DB_PORT") ?: "5432";
            $db = getenv("DB_DATABASE") ?: "postgres";
            $user = getenv("DB_USERNAME") ?: "postgres";
            $pass = getenv("DB_PASSWORD") ?: "";
        }
        try {
            new PDO("pgsql:host={$host};port={$port};dbname={$db};sslmode=prefer", $user, $pass, [PDO::ATTR_TIMEOUT => 3]);
            exit(0);
        } catch (Throwable $e) {
            fwrite(STDERR, $e->getMessage());
            exit(1);
        }
    ' >/dev/null 2>/tmp/db-connect-error.log; do
        ATTEMPTS=$((ATTEMPTS + 1))
        if [ "$ATTEMPTS" -eq 1 ]; then
            echo "Database connection target could not be reached; checking Render/PostgreSQL settings:" >&2
            cat /tmp/db-connect-error.log >&2
        fi
        if [ "$ATTEMPTS" -ge "$MAX_ATTEMPTS" ]; then
            echo "ERROR: Database did not become ready after ${MAX_ATTEMPTS} attempts." >&2
            echo "Last connection error:" >&2
            cat /tmp/db-connect-error.log >&2
            exit 1
        fi
        sleep 2
    done
    echo "Database is ready."
fi

# Cache configuration, routes, and compiled views with live container environment
php /var/www/html/artisan optimize --no-interaction

# Run migrations and idempotent master seeders without blocking port binding on high-latency DBs
if [ "$AUTO_MIGRATE" = "true" ] || [ "$DB_CONFIGURED" = "true" ]; then
    echo "Running database migrations..."
    php /var/www/html/artisan migrate --force --no-interaction

    if [ "${AUTO_SEED:-true}" = "true" ]; then
        (
            echo "Checking seed state in background..."
            if php -r '
                require "/var/www/html/vendor/autoload.php";
                $app = require "/var/www/html/bootstrap/app.php";
                $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
                $hasRoles = Illuminate\Support\Facades\DB::table("app_roles")->exists();
                $hasUnits = Illuminate\Support\Facades\DB::table("organizational_units")->exists();
                exit(($hasRoles && $hasUnits) ? 0 : 1);
            ' 2>/dev/null; then
                echo "Master seed data already present; skipping seeders."
            else
                echo "Seeding roles, permissions, and reference tables in background..."
                php /var/www/html/artisan db:seed --class=SystemAuthSeeder --force --no-interaction
                php /var/www/html/artisan db:seed --class=PersonnelRecordsMasterSeeder --force --no-interaction
                echo "Background seeding completed."
            fi
        ) &
    fi
fi

exec /usr/bin/supervisord -c /etc/supervisord.conf
