# Slast Cakes and More

A small PHP website for a custom cake business. The public page showcases cakes, and the password-protected admin page lets administrators manage cake listings, photos, and contact details. Listings, settings, and admin accounts are stored in a MySQL/MariaDB database.

## Run locally

Install PHP 8.1 or later and MySQL/MariaDB, then create the tables from `database/schema.sql`. For an existing Slast database, run `scripts/migrate_cake_products.php` to add availability and size-pricing fields, `scripts/migrate_admin_users.php` to enable multiple admin accounts, and `scripts/migrate_recipe_costs.php` to enable recipe costing. These scripts are safe to rerun; existing admins should sign in again after the update. Run `scripts/migrate_json_to_mysql.php` only if you need to import the old JSON data. Then run this from the repository root:

```powershell
php -S 127.0.0.1:8000 -t public
```

Open [http://127.0.0.1:8000](http://127.0.0.1:8000). Visit [http://127.0.0.1:8000/admin.php](http://127.0.0.1:8000/admin.php) to create the first admin account. Use a unique password of at least 12 characters. After signing in, add or remove other admin accounts in the dashboard; each admin has the same full privileges and their own login. The private **Recipes & Costs** page lets admins save ingredient package sizes and prices, enter recipe amounts, and estimate ingredient costs. Update the contact details and replace or remove the example cakes before sharing the site. Cake categories are suggested from existing listings; choose one or type a new category, which will then appear in the homepage filters.

Recipe costing supports g, kg, oz, lb, ml, L, tsp, tbsp, US cups, US fl oz, and each; recipe amounts can use fractions such as `1/4`. There is no universal lb-to-ml conversion, so weight-to-volume estimates need an ingredient-specific grams-per-ml value. Estimates use current package prices and exclude labor, packaging, and other overhead.

Uploaded cake photos are kept in `public/uploads/`. Back up the `slast` database and uploaded photos to preserve site data.

Each cake has a detail page with 6-inch and 8-inch options. Set each size's price and toggle availability in the studio admin. Choose the homepage hero and story photos independently from your cake listings; they can use the same cake or different cakes. Visitors can build an order request and send it by email; online payment is not enabled, and an order is not confirmed until the bakery replies. Configure SMTP and inquiry recipients before accepting order requests.

## Contact form email

The contact form and cake request form send a styled HTML email with a plain-text alternative to the private recipient list in the studio dashboard, using an SMTP account. The app first looks for `smtpConfig.php` one directory above the repository, alongside `slast_database.php`; it accepts `smtp_secure` as the encryption setting and uses the SMTP username as the sender address if `from_email` is omitted. If that file is absent, copy `app/mail-config.example.php` to the Git-ignored `app/mail-config.local.php`. Keep credentials out of the repository. Gmail users need a Google app password (not their normal account password); other email providers supply SMTP settings in their account documentation. The forms will show a clear setup message until recipient addresses and SMTP settings are configured.

## Run with XAMPP

Clone the repository into `C:\xampp\htdocs\slast`, then start **Apache** and **MySQL** in the XAMPP Control Panel. Create the database tables and migrate existing JSON data with these commands in PowerShell:

```powershell
cd C:\xampp\htdocs\slast
Get-Content -Raw database\schema.sql | & C:\xampp\mysql\bin\mysql.exe -u root
& C:\xampp\php\php.exe scripts\migrate_cake_products.php
& C:\xampp\php\php.exe scripts\migrate_admin_users.php
& C:\xampp\php\php.exe scripts\migrate_recipe_costs.php
& C:\xampp\php\php.exe scripts\migrate_json_to_mysql.php
composer install
Copy-Item app\mail-config.example.php app\mail-config.local.php
```

On XAMPP, database settings are read from `C:\xampp\htdocs\slast_database.php`, outside the project repository; direct web requests to that file return 404. Copy the supplied local file there after cloning if it is missing, and keep it out of version control. For another environment, set `SLAST_DB_HOST`, `SLAST_DB_PORT`, `SLAST_DB_NAME`, `SLAST_DB_USER`, and `SLAST_DB_PASSWORD` in PHP's environment. The root `.htaccess` routes requests through `public/`, keeping app code out of the web-accessible paths. This requires Apache's `mod_rewrite` and `AllowOverride All`; both are enabled in a standard XAMPP installation. If your Apache configuration does not allow `.htaccess`, configure a virtual host whose document root is `C:/xampp/htdocs/slast/public` instead.

## Styling

The layout uses Bootstrap 5.3 for responsive structure, Google Fonts' Cormorant Garamond and Kalam typefaces for its luxe handwritten-print accents, and a small custom stylesheet for the Slast look. An internet connection is needed to load these hosted fonts and Bootstrap.

## Production

Use PHP 8.1+, MySQL/MariaDB, serve only the `public/` directory as the document root, and enable HTTPS. Use a dedicated database user rather than the XAMPP root account. The initial admin setup page becomes unavailable once the first admin account is created.
