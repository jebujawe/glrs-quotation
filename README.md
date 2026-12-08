# Gloria's Embroidery and Printing Services

**Quotation Management System**

A complete, database-connected quotation system for a printing and embroidery
business — built with HTML5, CSS3, JavaScript, PHP and MySQL.

Navarro St., Barangay Taft, Surigao City, Surigao del Norte, 8400, Philippines

---

## 1. Requirements

| Component | Minimum |
|-----------|---------|
| Web server | Apache (XAMPP / WAMP / LAMP) |
| PHP | 8.0 or newer (PDO MySQL enabled) |
| Database | MySQL 5.7+ / MariaDB 10.4+ |
| Browser | Any modern browser (Chrome, Edge, Firefox) |

---

## 2. Installation (XAMPP)

### Step 1 — Copy the project

Place the project folder inside your web root so the final path is:

```
C:\xampp\htdocs\glrs-quotation
```

The folder name `glrs-quotation` is detected automatically and used to build
the base URL (`http://localhost/glrs-quotation`).

### Step 2 — Start Apache and MySQL

Open the **XAMPP Control Panel** and start **Apache** and **MySQL**.

### Step 3 — Import the database

1. Open <http://localhost/phpmyadmin>
2. Click **Import** (top menu).
3. Choose the file `database/glrs_quotation.sql`.
4. Click **Import**.

This creates the database `glrs_quotation` with all tables, business settings,
the service catalog and a default administrator account.

### Step 4 — Configure the database connection (if needed)

The defaults work with a standard XAMPP install (user `root`, empty password).
If your setup differs, edit `config/config.php`:

```php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'glrs_quotation');
define('DB_USER', 'root');
define('DB_PASS', '');
```

You may also set the environment variables `GLRS_DB_HOST`, `GLRS_DB_PORT`,
`GLRS_DB_NAME`, `GLRS_DB_USER`, `GLRS_DB_PASS`.

### Step 5 — Run the setup check

Open <http://localhost/glrs-quotation/install.php> once to verify the
environment (PHP version, database connection, writable folders) and to reset
the administrator password if required.

> **Delete `install.php` after setup is complete** for security.

### Step 6 — Sign in

Open <http://localhost/glrs-quotation/>

```
Username: admin
Password: admin123
```

**Change this password immediately** from *Settings → Change Password*.

---

## 3. Business Logo

The system automatically locates and uses the shop's logo:

1. `assets/img/logo.{png,jpg,jpeg,webp,gif,svg}` — preferred
2. Any `*logo*.{png,jpg,...}` file placed in the project root
   (e.g. `glrs-logo.png`)
3. The built-in default (`assets/img/logo-default.svg`)

The original logo is never modified. You can also upload/replace the logo from
*Settings → Business Logo*. The logo appears on the login page, the sidebar,
the dashboard and every printed quotation.

---

## 4. Project Structure

```
glrs-quotation/
├── api/                 AJAX/JSON endpoints (services, customers, quotations, settings)
├── assets/
│   ├── css/             style.css, quotation-doc.css
│   ├── js/              app.js, dashboard.js, quotation-form.js, reports.js
│   └── img/             logo files
├── config/              config.php (database + app constants)
├── database/            glrs_quotation.sql (import into phpMyAdmin)
├── includes/            db.php, functions.php, auth.php, icons.php, header.php, footer.php
├── storage/sessions/    project-local session storage (auto-created fallback)
├── index.php            entry point (dashboard or login)
├── login.php / logout.php
├── dashboard.php        analytics dashboard
├── quotations.php       quotation list
├── quotation-form.php   quotation builder (create / edit)
├── quotation-view.php   quotation detail + status history
├── quotation-print.php  official A4 document (print / save as PDF)
├── services.php         service catalog
├── customers.php        customer management
├── reports.php          reports & analytics (CSV / Excel export)
├── settings.php         business settings, logo, backup, users
└── install.php          setup helper (delete after use)
```

---

## 5. Key Features

- **Dashboard** — totals for pending/approved/rejected/completed quotations,
  estimated value, monthly statistics, performance and status charts, recent
  activity and top services.
- **Quotations** — auto-generated numbers (`GLRS-YYYY-0001`), dynamic
  multi-item builder, live subtotals and grand total, discounts (₱ or %),
  additional charges, remarks and terms.
- **Calculations** — `Subtotal = Quantity × Unit Price` and
  `Grand Total = Σ Subtotal − Discount + Additional Charges`, recomputed
  in real time and again on the server.
- **Status tracking** — Draft, Pending, Sent, Approved, Rejected, Completed,
  Cancelled with colour-coded badges and a full status history timeline.
- **Service catalog** — all business services (sublimation, embroidery,
  uniforms, souvenirs, DTF, tarpaulin, mugs, ref magnets, PVC ID, vinyl
  stickers, acrylic medals/plaques, foldable fans) with editable default
  prices, descriptions and categories.
- **Customers** — searchable directory with contact details, linked
  quotations and total transaction value.
- **Reports** — daily / weekly / monthly / yearly grouping, top services and
  customers, with **CSV** and **Excel** export.
- **PDF / Print** — a polished A4 official quotation document (logo,
  letterhead, itemised table, totals, terms, signatures) via the browser's
  print engine (**Print** or **Save as PDF**).
- **Security** — hashed passwords (bcrypt), session management, CSRF tokens,
  prepared statements (SQL-injection safe), role-based access and protected
  pages.

Currency is **Philippine Peso (₱)** by default and can be changed in Settings.

---

## 6. Backups

- *Settings → Database Backup* streams a full SQL dump of the database.
- phpMyAdmin → **Export** can also produce a `.sql` backup at any time.

Restore by importing the backup `.sql` file through phpMyAdmin.

---

## 7. Production Notes

Before going live:

1. Change the administrator password.
2. Set `APP_DEBUG` to `false` in `config/config.php`.
3. Delete `install.php`.
4. Serve the site over HTTPS so session cookies are encrypted in transit.
