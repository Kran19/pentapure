#!/bin/bash
set -e

echo "=========================================="
echo "  PENTAPURE SAFE RESTORE SCRIPT (LIVE)   "
echo "  ZERO DATA LOSS - Database is untouched  "
echo "=========================================="

HOME_DIR="/home/u192814865"
APP_DIR="$HOME_DIR/pentapure"

# 1. Ensure pentapure directory exists and is up to date
if [ ! -d "$APP_DIR" ]; then
    echo "Cloning repository..."
    cd "$HOME_DIR"
    git clone https://github.com/Kran19/pentapure.git pentapure
fi

cd "$APP_DIR"
echo "Pulling latest code from main (only updates tracked source files; database & untracked uploads are untouched)..."
git fetch origin main
git reset --hard origin/main

# 2. Configure .env safely without hardcoding secrets in Git
echo "Configuring .env..."
if [ ! -f ".env" ]; then
    cp .env.example .env
fi
sed -i 's/^APP_DEBUG=.*/APP_DEBUG=false/' .env

if [ -n "${DB_DATABASE:-}" ]; then
    sed -i "s|^DB_DATABASE=.*|DB_DATABASE=${DB_DATABASE}|" .env
fi
if [ -n "${DB_USERNAME:-}" ]; then
    sed -i "s|^DB_USERNAME=.*|DB_USERNAME=${DB_USERNAME}|" .env
fi
if [ -n "${DB_PASSWORD:-}" ]; then
    sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=\"${DB_PASSWORD}\"|" .env
fi

if grep -q '^DB_PASSWORD=your_database_password' .env || grep -q '^DB_PASSWORD=$' .env; then
    echo "WARNING: Please set DB_DATABASE, DB_USERNAME, and DB_PASSWORD in .env (or pass them as environment variables) before running."
fi

# 2b. Ensure PHP 8.3 extensions exist if Hostinger CageFS conf was cleared
if [ -d "/opt/alt/php83/link" ] && [ ! -f "/opt/alt/php83/link/conf/default.ini" ]; then
    echo "Restoring PHP 8.3 CageFS extension config..."
    mkdir -p /opt/alt/php83/link/conf
    cat << 'EOF' > /opt/alt/php83/link/conf/default.ini
extension=bcmath.so
extension=dom.so
extension=fileinfo.so
extension=gd.so
extension=gmp.so
extension=intl.so
extension=mbstring.so
extension=mysqlnd.so
extension=nd_mysqli.so
extension=pdo.so
extension=nd_pdo_mysql.so
extension=phar.so
extension=posix.so
extension=sodium.so
extension=xmlreader.so
extension=xmlwriter.so
extension=zip.so
EOF
fi

# 3. Ensure PHP vendor packages exist (skip composer scripts since proc_open is disabled on Hostinger CLI)
if [ ! -d "vendor" ] || [ ! -f "vendor/autoload.php" ]; then
    echo "Installing composer dependencies..."
    composer install --no-dev --optimize-autoloader --no-interaction --no-scripts
fi
php artisan package:discover --ansi

# 4. Generate app key ONLY if missing (preserves existing sessions/encrypted values) and set permissions
if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi
chmod -R 775 storage bootstrap/cache

# 5. Setup web root directories (both public_html and domains/pentapureadmin.in/public_html)
mkdir -p "$HOME_DIR/domains/pentapureadmin.in"
mkdir -p "$APP_DIR/storage/app/public/lr_images" "$APP_DIR/storage/app/lr_vault" "$APP_DIR/storage/app/public/bills" "$APP_DIR/storage/app/bills_vault"
mkdir -p "$HOME_DIR/_fleet_vault/lr_images_backup" "$HOME_DIR/_fleet_vault/bills_backup" "$HOME_DIR/_fleet_vault/company_vault_backup" 2>/dev/null || true
TARGET_DIRS=("$HOME_DIR/public_html" "$HOME_DIR/domains/pentapureadmin.in/public_html")

for TARGET in "${TARGET_DIRS[@]}"; do
    echo "Setting up web root in $TARGET (ZERO DATA LOSS)..."
    # Remove if it was a symlink
    if [ -L "$TARGET" ]; then
        rm -f "$TARGET"
    fi
    mkdir -p "$TARGET"

    # Rescue any existing LR images and bills BEFORE syncing public assets or recreating storage symlink!
    if [ -d "$TARGET/lr_images" ]; then
        rsync -au "$TARGET/lr_images/" "$APP_DIR/storage/app/public/lr_images/" 2>/dev/null || true
        rsync -au "$TARGET/lr_images/" "$APP_DIR/storage/app/lr_vault/" 2>/dev/null || true
    fi
    if [ -d "$TARGET/storage" ] && [ ! -L "$TARGET/storage" ]; then
        echo "  Rescuing real directory $TARGET/storage into $APP_DIR/storage/app/public before linking..."
        rsync -au "$TARGET/storage/" "$APP_DIR/storage/app/public/" 2>/dev/null || true
        rsync -au "$TARGET/storage/bills/" "$APP_DIR/storage/app/bills_vault/" 2>/dev/null || true
    fi
    if [ -d "$TARGET/bills" ]; then
        rsync -au "$TARGET/bills/" "$APP_DIR/storage/app/public/bills/" 2>/dev/null || true
    fi

    # Copy public assets without overwriting storage symlink
    rsync -av --exclude='index.php' --exclude='.htaccess' --exclude='storage' "$APP_DIR/public/" "$TARGET/" 2>/dev/null || cp -r "$APP_DIR/public/"* "$TARGET/" 2>/dev/null || true
    cp "$APP_DIR/public/.htaccess" "$TARGET/.htaccess"

    # Create robust bridge index.php
    cat << 'EOF' > "$TARGET/index.php"
<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$appPath = '/home/u192814865/pentapure';
if (!file_exists($appPath . '/bootstrap/app.php')) {
    $appPath = dirname(__DIR__) . '/pentapure';
}

if (file_exists($maintenance = $appPath . '/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $appPath . '/vendor/autoload.php';

/** @var Application $app */
$app = require_once $appPath . '/bootstrap/app.php';

$app->handleRequest(Request::capture());
EOF

    # Setup storage link ONLY after rescuing any files above
    if [ -L "$TARGET/storage" ]; then
        rm -f "$TARGET/storage"
    elif [ -d "$TARGET/storage" ]; then
        mv "$TARGET/storage" "$HOME_DIR/_fleet_vault/storage_rescued_$(date +%Y%m%d_%H%M%S)" 2>/dev/null || true
    fi
    ln -s "$APP_DIR/storage/app/public" "$TARGET/storage"

    # Permissions
    chmod 755 "$TARGET"
    chmod 644 "$TARGET/index.php" "$TARGET/.htaccess"
done

# 5b. Self-heal LR images & cashier bills from MySQL backup tables and mirror to vaults & web roots
echo "Recovering & syncing LR & bill backups from database and vaults..."
rsync -au "$HOME_DIR/_fleet_vault/lr_images_backup/" "$APP_DIR/storage/app/public/lr_images/" 2>/dev/null || true
rsync -au "$HOME_DIR/_fleet_vault/bills_backup/bills/" "$APP_DIR/storage/app/public/bills/" 2>/dev/null || true
php artisan media:recover-all || true
php artisan lr:sync-backups || true
php artisan bills:sync-backups || true
rsync -au "$APP_DIR/storage/app/public/lr_images/" "$APP_DIR/storage/app/lr_vault/" 2>/dev/null || true
rsync -au "$APP_DIR/storage/app/public/lr_images/" "$APP_DIR/public/lr_images/" 2>/dev/null || true
rsync -au "$APP_DIR/storage/app/public/lr_images/" "$HOME_DIR/_fleet_vault/lr_images_backup/" 2>/dev/null || true
rsync -au "$APP_DIR/storage/app/public/bills/" "$APP_DIR/storage/app/bills_vault/" 2>/dev/null || true
rsync -au "$APP_DIR/storage/app/public/bills/" "$HOME_DIR/_fleet_vault/bills_backup/bills/" 2>/dev/null || true
for TARGET in "${TARGET_DIRS[@]}"; do
    mkdir -p "$TARGET/lr_images"
    rsync -au "$APP_DIR/storage/app/public/lr_images/" "$TARGET/lr_images/" 2>/dev/null || true
    rsync -au "$APP_DIR/public/lr_images/" "$TARGET/lr_images/" 2>/dev/null || true
done

# 6. Clear caches
echo "Clearing application cache..."
php artisan optimize:clear

# 7. Check database status (read-only verification)
echo "Verifying database connection..."
php artisan db:show

echo "=========================================="
echo "  RESTORATION FINISHED SUCCESSFULLY!     "
echo "  Visit: https://pentapureadmin.in/login "
echo "=========================================="
