# 🚀 Quick cPanel Upload Guide - Fix 500 Error

## ✅ Your Deployment Package is Ready!

**File:** `Admin panel new install V3.5_deployment_20260109_041314.zip` (81MB)
**Location:** `/Users/babulhossenshuvo/Desktop/b/Admin panel new install V3.5/`

---

## 🎯 The 500 Error - Root Cause

Your 500 Internal Server Error is most likely caused by:
1. ❌ Missing `.htaccess` file in public directory → **FIXED** ✅
2. ❌ Wrong file structure on server
3. ❌ Missing vendor dependencies

---

## 📦 What's Included in the ZIP

✅ All application files (app, config, routes, resources, etc.)
✅ **public/.htaccess** (CRITICAL - now included!)
✅ Root .htaccess
✅ composer.json & composer.lock
✅ .env.example
✅ All Modules
✅ Storage directories (empty)

❌ Excluded (to reduce size):
- vendor/ (will install on server)
- node_modules/
- .env (create manually)
- .git/

---

## 🔧 Upload Steps (Choose Your Method)

### Method A: Subdomain/Addon Domain (Recommended)

1. **Login to cPanel** → File Manager
2. **Navigate** to your domain folder (e.g., `/home/username/subdomain.com/`)
3. **Upload** the ZIP file
4. **Extract** the ZIP file
5. **Move** all extracted files to the root of your domain folder
6. **Delete** the ZIP file

### Method B: Main Domain (public_html)

1. **Login to cPanel** → File Manager
2. **Upload ZIP** to `/home/username/` (NOT public_html)
3. **Extract** the ZIP file
4. **Move** contents of `public/` folder → `public_html/`
5. **Move** all other folders → `/home/username/` (one level above public_html)
6. **Edit** `public_html/index.php`:
   ```php
   // Change line 34-35 from:
   require __DIR__.'/../vendor/autoload.php';
   $app = require_once __DIR__.'/../bootstrap/app.php';
   
   // To:
   require __DIR__.'/../../vendor/autoload.php';
   $app = require_once __DIR__.'/../../bootstrap/app.php';
   ```

---

## ⚙️ Post-Upload Configuration

### Step 1: Set PHP Version
- cPanel → **Select PHP Version**
- Choose: **PHP 8.0** or higher
- Enable extensions: `mysqli`, `pdo_mysql`, `mbstring`, `xml`, `json`, `bcmath`, `fileinfo`

### Step 2: Create .env File
1. Copy `.env.example` → `.env`
2. Edit `.env`:
```env
APP_NAME="Your App"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://yourdomain.com

DB_CONNECTION=mysql
DB_HOST=localhost
DB_DATABASE=your_db_name
DB_USERNAME=your_db_user
DB_PASSWORD=your_db_password
```

### Step 3: Install Dependencies (SSH Required)
```bash
cd /home/username/your-domain
composer install --optimize-autoloader --no-dev
php artisan key:generate
php artisan config:cache
php artisan route:cache
php artisan storage:link
```

**No SSH?** Upload the `vendor` folder separately (but it's 100MB+)

### Step 4: Set Permissions
Using File Manager:
- `storage/` → 755
- `bootstrap/cache/` → 755
- `.env` → 644

### Step 5: Import Database
1. cPanel → **phpMyAdmin**
2. Create new database
3. Import your SQL file
4. Update `.env` with database credentials

---

## 🔍 Verify .htaccess Files

### Check 1: public/.htaccess
**Location:** `public_html/.htaccess` (or `yourdomain/public/.htaccess`)

Should contain:
```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^ index.php [L]
</IfModule>
```

### Check 2: Root .htaccess (if using Method B)
**Location:** `/home/username/.htaccess`

Should redirect to public folder.

---

## 🐛 Still Getting 500 Error?

### Check Error Logs
1. cPanel → **Errors**
2. Or view: `/home/username/public_html/error_log`

### Common Fixes:

**Error: "No application encryption key"**
```bash
php artisan key:generate
```

**Error: "Permission denied"**
```bash
chmod -R 755 storage
chmod -R 755 bootstrap/cache
```

**Error: "Class not found"**
```bash
composer dump-autoload
```

**Error: "Database connection failed"**
- Check `.env` database credentials
- Verify database exists in phpMyAdmin

---

## 📞 Need Help?

Check these files in your project:
- `CPANEL_DEPLOYMENT_GUIDE.md` - Full detailed guide
- `HOW_TO_RUN_PROJECT.md` - Local setup guide

---

## ✨ Success Checklist

- [ ] ZIP file uploaded to cPanel
- [ ] Files extracted and moved to correct location
- [ ] `.htaccess` exists in public directory
- [ ] PHP version set to 8.0+
- [ ] `.env` file created and configured
- [ ] Composer dependencies installed
- [ ] Database imported
- [ ] File permissions set (755 for storage)
- [ ] `php artisan key:generate` executed
- [ ] Website loads without 500 error!

---

**Your deployment package is ready to upload! The missing .htaccess file has been added, which should fix the 500 error.** 🎉
