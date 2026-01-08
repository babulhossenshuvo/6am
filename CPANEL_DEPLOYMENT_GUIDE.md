# cPanel Deployment Guide for Laravel Application

## 🚨 Common 500 Error Causes
The "500 Internal Server Error" typically occurs due to:
1. Missing `.htaccess` file in the public directory
2. Incorrect file permissions
3. Missing or incorrect `.env` file
4. PHP version mismatch
5. Missing vendor dependencies

## 📦 Files to Upload

### Method 1: Upload Complete Project (Recommended)

#### Step 1: Create Deployment Package
Create a ZIP file containing ALL files EXCEPT:
- `/node_modules` (can be regenerated)
- `/vendor` (will be regenerated on server)
- `.env` (will be created manually on server)
- `.git` directory
- `.DS_Store` files

#### Step 2: Required Files Structure
```
your-project.zip
├── app/
├── bootstrap/
├── config/
├── database/
├── public/
│   ├── .htaccess  ← CRITICAL FILE
│   ├── index.php
│   ├── assets/
│   └── ...
├── resources/
├── routes/
├── storage/
├── Modules/
├── .htaccess  ← ROOT .htaccess
├── artisan
├── composer.json
├── composer.lock
├── .env.example
└── ...
```

## 🔧 Step-by-Step Deployment Process

### Step 1: Prepare Your cPanel
1. Login to cPanel
2. Go to **File Manager**
3. Navigate to your domain's root (usually `public_html` or `www`)

### Step 2: Upload Files

#### Option A: Upload to Root (Subdomain/Addon Domain)
1. Upload the ZIP file to your domain root
2. Extract the ZIP file
3. Move ALL files from extracted folder to root

#### Option B: Upload to public_html (Main Domain)
1. Upload ZIP to a temporary folder (e.g., `/home/username/temp`)
2. Extract the ZIP
3. Move the `public` folder contents to `public_html`
4. Move ALL other folders to `/home/username/` (one level above public_html)

### Step 3: Create .htaccess in Public Directory
If missing, create `/public_html/.htaccess` with this content:

```apache
<IfModule mod_rewrite.c>
    <IfModule mod_negotiation.c>
        Options -MultiViews -Indexes
    </IfModule>

    RewriteEngine On

    # Handle Authorization Header
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

    # Redirect Trailing Slashes If Not A Folder...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_URI} (.+)/$
    RewriteRule ^ %1 [L,R=301]

    # Send Requests To Front Controller...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>

# Disable directory browsing
Options -Indexes

# Hide a specific file
<Files .env>
    Order allow,deny
    Deny from all
</Files>
```

### Step 4: Update index.php (if needed)
Edit `/public_html/index.php` and update paths:

```php
// Change from:
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';

// To (if files are one level above):
require __DIR__.'/../../vendor/autoload.php';
$app = require_once __DIR__.'/../../bootstrap/app.php';
```

### Step 5: Set File Permissions
Using File Manager or SSH:
```bash
chmod -R 755 storage
chmod -R 755 bootstrap/cache
chmod 644 .env
```

### Step 6: Create .env File
1. Copy `.env.example` to `.env`
2. Edit `.env` with your production settings:

```env
APP_NAME="Your App Name"
APP_ENV=production
APP_KEY=  # Will generate in next step
APP_DEBUG=false
APP_URL=https://yourdomain.com

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=your_database_name
DB_USERNAME=your_database_user
DB_PASSWORD=your_database_password

# Add other configurations...
```

### Step 7: Install Dependencies via SSH (Recommended)
If you have SSH access:
```bash
cd /home/username/your-project
composer install --optimize-autoloader --no-dev
php artisan key:generate
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan storage:link
```

### Step 8: Import Database
1. Go to **phpMyAdmin** in cPanel
2. Create a new database
3. Import your SQL file
4. Update `.env` with database credentials

### Step 9: Set PHP Version
1. In cPanel, go to **Select PHP Version**
2. Select PHP 8.0 or higher (check your composer.json requirements)
3. Enable required extensions:
   - mysqli
   - pdo_mysql
   - mbstring
   - xml
   - ctype
   - json
   - bcmath
   - fileinfo
   - tokenizer

## 🔍 Troubleshooting 500 Errors

### Check Error Logs
1. cPanel → **Errors** → View error logs
2. Or check `/home/username/public_html/error_log`

### Common Fixes:

#### Fix 1: Missing .htaccess
- Ensure `.htaccess` exists in public directory
- Check file permissions (should be 644)

#### Fix 2: Wrong PHP Version
- Change to PHP 8.0+ in cPanel

#### Fix 3: Missing APP_KEY
```bash
php artisan key:generate
```

#### Fix 4: Storage Permissions
```bash
chmod -R 775 storage
chmod -R 775 bootstrap/cache
```

#### Fix 5: Clear Cache
```bash
php artisan cache:clear
php artisan config:clear
php artisan route:clear
php artisan view:clear
```

## 📋 Pre-Upload Checklist

- [ ] Create ZIP file with all necessary files
- [ ] Exclude `/vendor`, `/node_modules`, `.env`
- [ ] Include `.htaccess` in public directory
- [ ] Include `composer.json` and `composer.lock`
- [ ] Prepare `.env` configuration
- [ ] Backup existing database
- [ ] Export database SQL file
- [ ] Note PHP version requirements

## 🎯 Quick Fix for Your Current Error

Since you're getting a 500 error, the most likely issue is:

1. **Missing `.htaccess` in public directory** - I'll create this file for you
2. **Wrong file structure** - Ensure public folder contents are in `public_html`
3. **Missing vendor folder** - Need to run `composer install` on server

## 📦 What to Upload as ZIP

Upload these folders/files:
```
✅ app/
✅ bootstrap/
✅ config/
✅ database/
✅ public/
✅ resources/
✅ routes/
✅ storage/
✅ Modules/
✅ .htaccess (root)
✅ artisan
✅ composer.json
✅ composer.lock
✅ .env.example
✅ index.php (root)
✅ server.php
✅ webpack.mix.js
✅ package.json

❌ vendor/ (regenerate on server)
❌ node_modules/ (regenerate if needed)
❌ .env (create manually on server)
❌ .git/
❌ .DS_Store
```
