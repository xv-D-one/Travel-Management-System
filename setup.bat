@echo off
REM NSG TMS Phase 1 — Windows Setup Script
REM Run from tms-booking\ after installing PHP 8.2+ and Composer

echo === NSG TMS Phase 1 — Windows Setup ===

REM Ensure Laravel storage and cache directories exist
if not exist bootstrap\cache mkdir bootstrap\cache
if not exist storage mkdir storage
if not exist storage\app mkdir storage\app
if not exist storage\app\public mkdir storage\app\public
if not exist storage\framework mkdir storage\framework
if not exist storage\framework\cache mkdir storage\framework\cache
if not exist storage\framework\cache\data mkdir storage\framework\cache\data
if not exist storage\framework\sessions mkdir storage\framework\sessions
if not exist storage\framework\testing mkdir storage\framework\testing
if not exist storage\framework\views mkdir storage\framework\views
if not exist storage\logs mkdir storage\logs

echo.
echo Installing Composer dependencies...
call composer install --no-interaction --prefer-dist

echo.
echo Setting up environment files...
copy /Y .env.example .env
php artisan key:generate

echo.
echo Edit .env to set DB credentials and GOOGLE_MAPS_API_KEY, then press any key...
pause >nul

echo.
echo Running migrations and seeders...
php artisan migrate --seed
php artisan queue:table
php artisan migrate --force

echo.
echo Copying static assets to public/
if not exist public\css mkdir public\css
if not exist public\js  mkdir public\js
copy /Y resources\css\tms.css          public\css\tms.css
copy /Y resources\css\login.css        public\css\login.css
copy /Y resources\js\tms-booking.js    public\js\tms-booking.js
copy /Y resources\js\tms-clusters.js   public\js\tms-clusters.js

echo.
echo === Setup complete! ===
echo Run: php artisan serve
echo Browse: http://localhost:8000/login
echo Demo: admin@nsg-tms.local / password
