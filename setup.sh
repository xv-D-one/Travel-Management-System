#!/bin/bash
# NSG TMS Phase 1 — Quick Setup Script
# Run this from the tms-booking/ directory after installing PHP 8.2+ and Composer

set -e

echo "=== NSG TMS Phase 1 Setup ==="

# 1. Install PHP dependencies
composer install --no-interaction --prefer-dist

# 2. Create .env from example
cp .env.example .env
php artisan key:generate

echo ""
echo ">>> Edit .env now to set your DB credentials and GOOGLE_MAPS_API_KEY <<<"
echo "    DB_DATABASE=tms_booking"
echo "    DB_USERNAME=root"
echo "    DB_PASSWORD=<your password>"
echo ""
read -p "Press ENTER once .env is configured..."

# 3. Create database (MySQL must be running)
mysql -u "$DB_USERNAME" -p"$DB_PASSWORD" -e "CREATE DATABASE IF NOT EXISTS tms_booking CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>/dev/null || true

# 4. Run migrations
php artisan migrate --seed

# 5. Create queue tables (for SMS job)
php artisan queue:table
php artisan migrate

# 6. Create storage symlink (for future file uploads)
php artisan storage:link

# 7. Publish static assets (CSS/JS served directly from resources/ for Phase 1)
mkdir -p public/css public/js
cp resources/css/tms.css  public/css/tms.css
cp resources/css/login.css public/css/login.css
cp resources/js/tms-booking.js  public/js/tms-booking.js
cp resources/js/tms-clusters.js public/js/tms-clusters.js

echo ""
echo "=== Setup complete! ==="
echo "Run: php artisan serve"
echo "Browse: http://localhost:8000/login"
echo "Demo credentials: admin@nsg-tms.local / password"
