#!/bin/bash
set -e

echo "Deploying application..."

# 1. Pull the latest code from your git repository
echo "Pulling latest code..."
git pull origin main

# 2. Install PHP dependencies
echo "Installing composer dependencies..."
composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev --no-scripts

# 3. Install Node dependencies and build assets (optional but recommended if using Vite/Mix)
# Uncomment these if you are building assets on the server instead of committing them
# echo "Building Node assets..."
# npm install
# npm run build

# 4. Clear and cache Laravel configurations (never route:cache — dynamic role slugs & closures in routes/web.php)
echo "Clearing stale route cache and caching config & views..."
php artisan route:clear
php artisan view:clear
php artisan cache:clear
php artisan config:cache
php artisan view:cache

# 5. Run database migrations (will not prompt for confirmation because of --force)
echo "Running migrations..."
php artisan migrate --force

# 6. Set correct permissions for storage and cache directories (adjust www-data if needed)
# echo "Setting permissions..."
# chown -R www-data:www-data storage bootstrap/cache
# chmod -R 775 storage bootstrap/cache

# 7. Preserve and sync uploaded LR images, Cashbook Bills, and Company Vault across ALL roots before/after asset sync
echo "Preserving and syncing LR images, Cashbook Bills & Company Vault (ZERO DATA LOSS)..."
mkdir -p storage/app/public/lr_images storage/app/lr_vault public/lr_images
mkdir -p storage/app/public/bills storage/app/bills_vault
mkdir -p storage/app/private/company_vault
mkdir -p ../_fleet_vault/lr_images_backup ../_fleet_vault/bills_backup ../_fleet_vault/company_vault_backup 2>/dev/null || true

WEB_ROOTS=("../public_html" "../domains/pentapureadmin.in/public_html")

for WROOT in "${WEB_ROOTS[@]}"; do
    if [ -d "$WROOT" ]; then
        # Rescue LR images from web root first
        if [ -d "$WROOT/lr_images" ]; then
            rsync -au "$WROOT/lr_images/" storage/app/public/lr_images/ 2>/dev/null || true
        fi
        # Rescue bills if web root has a storage/bills directory (real dir or symlink)
        if [ -d "$WROOT/storage/bills" ]; then
            rsync -au "$WROOT/storage/bills/" storage/app/public/bills/ 2>/dev/null || true
        fi
        if [ -d "$WROOT/bills" ]; then
            rsync -au "$WROOT/bills/" storage/app/public/bills/ 2>/dev/null || true
        fi
    fi
done

# Bidirectional LR image mirror (never deletes any existing file!)
rsync -au public/lr_images/ storage/app/public/lr_images/ 2>/dev/null || true
rsync -au storage/app/lr_vault/ storage/app/public/lr_images/ 2>/dev/null || true
rsync -au ../_fleet_vault/lr_images_backup/ storage/app/public/lr_images/ 2>/dev/null || true
rsync -au storage/app/public/lr_images/ storage/app/lr_vault/ 2>/dev/null || true
rsync -au storage/app/public/lr_images/ public/lr_images/ 2>/dev/null || true
rsync -au storage/app/public/lr_images/ ../_fleet_vault/lr_images_backup/ 2>/dev/null || true

# Bidirectional Cashbook Bills mirror (never deletes any existing file!)
rsync -au storage/app/bills_vault/ storage/app/public/bills/ 2>/dev/null || true
rsync -au ../_fleet_vault/bills_backup/bills/ storage/app/public/bills/ 2>/dev/null || true
rsync -au ../_fleet_vault/bills_backup/ storage/app/public/bills/ 2>/dev/null || true
rsync -au storage/app/public/bills/ storage/app/bills_vault/ 2>/dev/null || true
rsync -au storage/app/public/bills/ ../_fleet_vault/bills_backup/bills/ 2>/dev/null || true

# Mirror Company Vault private files to off-repo fleet vault
rsync -au storage/app/private/company_vault/ ../_fleet_vault/company_vault_backup/ 2>/dev/null || true

# 8. Sync public assets to live web roots WITHOUT touching index.php, .htaccess, or storage symlink
echo "Syncing public assets to live web directories..."
APP_STORAGE_PUBLIC="$(pwd)/storage/app/public"
for WROOT in "${WEB_ROOTS[@]}"; do
    if [ -d "$WROOT" ]; then
        rsync -av --exclude='index.php' --exclude='.htaccess' --exclude='storage' public/ "$WROOT/"
        mkdir -p "$WROOT/lr_images"
        rsync -au storage/app/public/lr_images/ "$WROOT/lr_images/" 2>/dev/null || true

        # Safely ensure storage symlink exists without deleting a real directory
        if [ -d "$WROOT/storage" ] && [ ! -L "$WROOT/storage" ]; then
            rsync -au "$WROOT/storage/" "$APP_STORAGE_PUBLIC/" 2>/dev/null || true
        elif [ ! -e "$WROOT/storage" ] && [ ! -L "$WROOT/storage" ]; then
            ln -s "$APP_STORAGE_PUBLIC" "$WROOT/storage" 2>/dev/null || true
        fi
    fi
done

# 9. Recover & sync ALL LR images and Cashbook bills bidirectionally with MySQL backup tables
echo "Recovering & syncing LR & Cashbook bill backups in MySQL..."
php artisan media:recover-all || true
php artisan lr:sync-backups || true
php artisan bills:sync-backups || true

echo "Application deployed successfully!"
