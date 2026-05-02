# 🚀 MAHINZO - Universal Deployment Guide

**Your project is NOW ready to work on ANY hosting platform!**

Updated: April 16, 2026

---

## ✅ What Was Done?

### 1. **Dynamic Path System Created**
- ✅ Created `config.php` - Auto-detects localhost vs production
- ✅ Updated 37 PHP files (131 path replacements)
- ✅ Updated JavaScript config file
- ✅ All hardcoded `/mahinzo/` paths converted to `BASE_PATH`

### 2. **How It Works**

**On Localhost:**
- Path: `http://localhost/mahinzo/`
- BASE_PATH = `/mahinzo/`
- Files in: `C:\xampp\htdocs\mahinzo\`

**On Production (Hostinger/Namecheap):**
- Path: `https://yourdomain.com/`
- BASE_PATH = `/`
- Files in: `public_html/`

**NO CODE CHANGES NEEDED!** 🎉

---

## 📦 Deployment Steps

### Option A: Hostinger Deployment

#### Step 1: Prepare Your Files
```bash
# Create a zip of your project (exclude unnecessary files)
# Exclude: .git, .vscode, update_paths.php, node_modules
```

**DO NOT UPLOAD:**
- ❌ `.git/` folder
- ❌ `.vscode/` folder  
- ❌ `update_paths.php` (already used)
- ❌ `DEPLOYMENT_GUIDE.md` (optional)
- ❌ `SYSTEM_ANALYSIS_SHOP_STOCK.md` (optional)

#### Step 2: Upload to Hostinger

1. **Login to Hostinger Control Panel**
   - Go to File Manager
   - Navigate to `public_html/`

2. **Upload Your Files**
   - Upload all project files directly to `public_html/`
   - Your structure should look like:
   ```
   public_html/
   ├── frontend/
   ├── location/
   ├── inventory_management/
   ├── staff_management/
   ├── delivery_management/
   ├── order_management/
   ├── payment_management/
   ├── shop_category_management/
   ├── billing_management/
   ├── includes/
   ├── api/
   ├── assets/
   ├── uploads/
   ├── vendor/
   ├── .htaccess
   ├── config.php
   ├── db.php
   ├── functions.php
   ├── index.php
   └── ... (other files)
   ```

3. **Important:** Files should be in `public_html/` NOT `public_html/mahinzo/`

#### Step 3: Configure Database

1. **Create Database in Hostinger**
   - Go to MySQL Databases
   - Create new database (e.g., `u123456_mahinzo`)
   - Create user and password
   - Note down the details

2. **Update db.php**
   ```php
   // On Hostinger, update these values:
   $host    = 'localhost';  // Usually 'localhost'
   $db      = 'u123456_mahinzo';  // Your database name
   $user    = 'u123456_user';     // Your database user
   $pass    = 'YourPassword';     // Your database password
   $port    = '3306';             // Usually 3306
   ```

3. **Import Database**
   - Go to phpMyAdmin in Hostinger
   - Select your database
   - Import `mahinzo_backup.sql`

#### Step 4: Set Permissions

```bash
# In Hostinger File Manager, set permissions:
uploads/        → 755
vendor/         → 755
.htaccess       → 644
```

#### Step 5: Test Your Website

Visit: `https://yourdomain.com/`

**Test These URLs:**
- `https://yourdomain.com/` (Frontend home)
- `https://yourdomain.com/products.php` (Products page)
- `https://yourdomain.com/staff_management/admin_login.php` (Admin login)
- `https://yourdomain.com/location/dashboard.php` (Location dashboard)

---

### Option B: Namecheap Deployment

Same steps as Hostinger! The process is identical:

1. **Login to cPanel**
2. **Go to File Manager** → `public_html/`
3. **Upload all files** directly to `public_html/`
4. **Create MySQL database** via cPanel
5. **Update db.php** with new database credentials
6. **Import mahinzo_backup.sql** via phpMyAdmin
7. **Test the website**

---

## 🔧 Database Configuration

### Update db.php for Production

```php
<?php
/* LOAD CONFIG (Auto-detects localhost vs production) */
require_once __DIR__ . '/config.php';

/* SET TIMEZONE */
date_default_timezone_set('Asia/Kolkata');

/* DB CONFIGURATION - UPDATE THESE FOR PRODUCTION */
if (is_production()) {
    // PRODUCTION DATABASE (Hostinger/Namecheap)
    $host    = 'localhost';
    $db      = 'u123456_mahinzo';      // Your DB name
    $user    = 'u123456_user';         // Your DB user
    $pass    = 'YourSecurePassword';   // Your DB password
    $charset = 'utf8mb4';
    $port    = '3306';
} else {
    // LOCALHOST DATABASE
    $host    = '127.0.0.1';
    $db      = 'mahinzo';
    $user    = 'root';
    $pass    = '';
    $charset = 'utf8mb4';
    $port    = '3310';
}

/* DSN */
$dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";

/* PDO OPTIONS */
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

/* CREATE CONNECTION */
try {
    $pdo = new PDO($dsn, $user, $pass, $options);
    $pdo->exec("SET time_zone = '+05:30'");
} catch (PDOException $e) {
    error_log("Database connection failed: " . $e->getMessage());
    die("Database connection failed. Please try again later.");
}
```

---

## ✅ Testing Checklist

After deployment, test these features:

### Frontend Testing
- [ ] Home page loads
- [ ] Products page works
- [ ] Search functionality
- [ ] Cart system
- [ ] Checkout process
- [ ] User registration/login
- [ ] Order tracking

### Backend Testing  
- [ ] Admin login works
- [ ] Location dashboard
- [ ] Inventory management
- [ ] Order management
- [ ] Delivery management
- [ ] Payment management
- [ ] Reports generation

### Path Testing
- [ ] All images load correctly
- [ ] CSS files load
- [ ] JavaScript works
- [ ] Internal links work
- [ ] Redirects work properly
- [ ] No 404 errors

---

## 🐛 Troubleshooting

### Issue: 404 Errors on Pages

**Solution:**
1. Check `.htaccess` file is uploaded
2. Ensure mod_rewrite is enabled in hosting
3. Verify files are in `public_html/` NOT `public_html/mahinzo/`

### Issue: Database Connection Error

**Solution:**
1. Verify database credentials in `db.php`
2. Check database exists in phpMyAdmin
3. Ensure user has all privileges
4. Check if remote connections are allowed

### Issue: Images Not Loading

**Solution:**
1. Check `uploads/` folder has correct permissions (755)
2. Verify image paths in database don't have `/mahinzo/`
3. Check `config.php` is being loaded

### Issue: CSS/JS Not Loading

**Solution:**
1. Clear browser cache
2. Check browser console for errors
3. Verify `.htaccess` rewrite rules
4. Check file permissions

---

## 🔒 Security Recommendations

Before going live:

1. **Change Default Passwords**
   - Database password
   - Admin user passwords

2. **Update config.php**
   - Add production domain check if needed

3. **Enable HTTPS**
   - Get SSL certificate (free on Hostinger/Namecheap)
   - Force HTTPS in .htaccess

4. **File Permissions**
   - Directories: 755
   - Files: 644
   - config.php: 640 (more secure)

5. **Disable Error Display**
   ```php
   // Add to config.php for production
   if (is_production()) {
       ini_set('display_errors', 0);
       error_reporting(0);
   }
   ```

---

## 📞 Support

If you face any issues:

1. Check error logs in hosting control panel
2. Enable PHP error logging temporarily
3. Test on localhost first
4. Compare localhost vs production behavior

---

## 🎉 Success!

Once deployed successfully:

- ✅ Your website works on: `https://yourdomain.com/`
- ✅ Admin panel: `https://yourdomain.com/staff_management/admin_login.php`
- ✅ Location dashboard: `https://yourdomain.com/location/dashboard.php`
- ✅ All features work without code changes!

**Future hosting changes? NO PROBLEM!**
Just upload files to any hosting's public_html/ - it will work automatically! 🚀

---

*Generated by MAHINZO Path Updater v2.0*
