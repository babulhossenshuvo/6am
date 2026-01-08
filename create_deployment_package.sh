#!/bin/bash

# Laravel cPanel Deployment Package Creator
# This script creates a deployment-ready ZIP file for cPanel upload

echo "🚀 Creating Laravel Deployment Package for cPanel..."
echo ""

# Get the project directory (current directory)
PROJECT_DIR=$(pwd)
PROJECT_NAME=$(basename "$PROJECT_DIR")
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
ZIP_NAME="${PROJECT_NAME}_deployment_${TIMESTAMP}.zip"

echo "📁 Project: $PROJECT_NAME"
echo "📦 Package: $ZIP_NAME"
echo ""

# Create temporary directory for deployment files
TEMP_DIR="/tmp/laravel_deploy_${TIMESTAMP}"
mkdir -p "$TEMP_DIR"

echo "📋 Copying files..."

# Copy all files except excluded ones
rsync -av \
    --exclude='node_modules' \
    --exclude='vendor' \
    --exclude='.git' \
    --exclude='.env' \
    --exclude='.DS_Store' \
    --exclude='*.log' \
    --exclude='storage/logs/*' \
    --exclude='storage/framework/cache/*' \
    --exclude='storage/framework/sessions/*' \
    --exclude='storage/framework/views/*' \
    --exclude='.idea' \
    --exclude='.vscode' \
    --exclude='.ddev' \
    --exclude='composer.phar' \
    "$PROJECT_DIR/" "$TEMP_DIR/"

echo "✅ Files copied"
echo ""

# Ensure critical files exist
echo "🔍 Checking critical files..."

# Check for public/.htaccess
if [ ! -f "$TEMP_DIR/public/.htaccess" ]; then
    echo "⚠️  Warning: public/.htaccess not found! Creating it..."
    cat > "$TEMP_DIR/public/.htaccess" << 'EOF'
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

Options -Indexes

<Files .env>
    Order allow,deny
    Deny from all
</Files>
EOF
    echo "✅ Created public/.htaccess"
fi

# Check for root .htaccess
if [ ! -f "$TEMP_DIR/.htaccess" ]; then
    echo "⚠️  Warning: Root .htaccess not found!"
fi

# Check for .env.example
if [ ! -f "$TEMP_DIR/.env.example" ]; then
    echo "⚠️  Warning: .env.example not found!"
fi

echo ""
echo "📦 Creating ZIP file..."

# Create ZIP file
cd "$TEMP_DIR"
zip -r "$PROJECT_DIR/$ZIP_NAME" . -q

echo "✅ ZIP file created: $ZIP_NAME"
echo ""

# Cleanup
rm -rf "$TEMP_DIR"

# Get file size
FILE_SIZE=$(du -h "$PROJECT_DIR/$ZIP_NAME" | cut -f1)

echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"
echo "✨ Deployment package ready!"
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"
echo "📦 File: $ZIP_NAME"
echo "💾 Size: $FILE_SIZE"
echo "📍 Location: $PROJECT_DIR"
echo ""
echo "📋 Next Steps:"
echo "1. Upload $ZIP_NAME to your cPanel File Manager"
echo "2. Extract the ZIP file"
echo "3. Move files to appropriate directories"
echo "4. Create .env file from .env.example"
echo "5. Run: composer install --optimize-autoloader --no-dev"
echo "6. Run: php artisan key:generate"
echo "7. Import database and update .env"
echo "8. Set permissions: chmod -R 755 storage bootstrap/cache"
echo ""
echo "📖 For detailed instructions, see CPANEL_DEPLOYMENT_GUIDE.md"
echo "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━"
